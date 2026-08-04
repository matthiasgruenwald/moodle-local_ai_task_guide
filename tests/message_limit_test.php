<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Unit tests for the canonical Aufgabenchat message-limit model (issue #143, spec #138 Slice D).
 *
 * Exactly one place counts today's student messages (user dimension, midnight
 * boundary in the user's timezone) and knows the daily limit default including
 * its fallback constant. The start-state webservice and the daily-usage
 * webservice consume this single model; the previously identical COUNT joins
 * and the repeatedly read fallback default are gone. The widget renders the
 * counter chrome only and reads the values from the start state (issue #151).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use context_module;
use local_ai_task_guide\external\get_daily_usage;
use local_ai_task_guide\external\get_initial_state;

/**
 * Tests for the single message-limit model {@see message_limit} and its webservice consumers.
 *
 * @covers \local_ai_task_guide\message_limit
 */
final class message_limit_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity, returning the cmid.
     *
     * @return int The course module id.
     */
    private function create_activity(): int {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return (int) $page->cmid;
    }

    /**
     * Enrol a fresh student into the course of the given activity and make it the current user.
     *
     * @param int $cmid The course module id (used to resolve the course).
     * @return \stdClass The student user.
     */
    private function enrol_and_login_student(int $cmid): \stdClass {
        global $DB;

        $courseid = $DB->get_field('course_modules', 'course', ['id' => $cmid], MUST_EXIST);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid, 'student');
        $this->setUser($student);

        return $student;
    }

    /**
     * Insert one message into the user's conversation for the activity, backdated to a timestamp.
     *
     * @param int $cmid The course module id.
     * @param int $userid The owning user id.
     * @param string $sender The message sender.
     * @param int $timecreated The timestamp to backdate the message to.
     */
    private function insert_message(int $cmid, int $userid, string $sender, int $timecreated): void {
        global $DB;

        $conversation = conversation::get_for_cmid_and_user($cmid, $userid);
        if ($conversation === null) {
            $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $userid]);
            $conversation->create();
        }
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => $sender,
            'message' => 'test',
            'attachment' => '',
            'attachmenttype' => '',
        ]);
        $message->create();
        // Backdate to the desired timestamp.
        $DB->set_field('local_ai_task_guide_msg', 'timecreated', $timecreated, ['id' => $message->get('id')]);
    }

    /**
     * The limit default lives as a named constant on the model — its value mirrors
     * the admin setting default, no magic number (issue #143).
     */
    public function test_fallback_limit_is_a_named_constant_with_the_admin_default_value(): void {
        $this->assertSame(10, message_limit::FALLBACK_LIMIT);
    }

    /**
     * The model counts only today's student messages of the given user: yesterday's
     * messages (midnight boundary in the user's timezone) and bot messages are excluded.
     * The boundary is computed deterministically from the injected clock (issue #147).
     */
    public function test_counts_only_todays_student_messages_of_the_given_user(): void {
        $clock = $this->mock_clock_with_frozen();
        $cmid = $this->create_activity();
        $student = $this->enrol_and_login_student($cmid);

        $midnight = usergetmidnight($clock->time());
        // Two messages today.
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight + 10);
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight + 20);
        // One from yesterday — outside the user's timezone day.
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight - 60);
        // One bot message today — must not count.
        $this->insert_message($cmid, (int) $student->id, message::SENDER_BOT, $midnight + 30);

        $usage = message_limit::get_usage((int) $student->id);

        $this->assertSame(2, $usage['used']);
        $this->assertSame(10, $usage['limit']);
    }

    /**
     * Messages of another user never count towards the given user's usage.
     */
    public function test_counts_only_the_given_users_messages(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen();
        $cmid = $this->create_activity();
        $student = $this->enrol_and_login_student($cmid);

        $other = $this->getDataGenerator()->create_user();
        $courseid = $DB->get_field('course_modules', 'course', ['id' => $cmid], MUST_EXIST);
        $this->getDataGenerator()->enrol_user($other->id, $courseid, 'student');

        $midnight = usergetmidnight($clock->time());
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight + 10);
        $this->insert_message($cmid, (int) $other->id, message::SENDER_STUDENT, $midnight + 10);
        $this->insert_message($cmid, (int) $other->id, message::SENDER_STUDENT, $midnight + 20);

        $usage = message_limit::get_usage((int) $student->id);

        $this->assertSame(1, $usage['used']);
    }

    /**
     * Counting reads the injected clock, not the wall clock (issue #147): with the
     * clock frozen on a fixed day far from the actual run date, a message backdated
     * to the injected clock's day counts, while a message stamped with the real
     * wall-clock "now" (before the injected clock's midnight) does not.
     */
    public function test_counting_reads_the_injected_clock_not_the_wall_clock(): void {
        // Frozen on a fixed future day that can never coincide with this suite's wall clock.
        $clock = $this->mock_clock_with_frozen(mktime(12, 0, 0, 1, 15, 2027));
        $cmid = $this->create_activity();
        $student = $this->enrol_and_login_student($cmid);

        $midnight = usergetmidnight($clock->time());
        // A message on the injected clock's day counts...
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight + 10);
        // ...while a message stamped with the actual wall-clock "now" (an earlier day) does not.
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, time());

        $this->assertSame(1, message_limit::get_usage((int) $student->id)['used']);
    }

    /**
     * A configured admin setting takes precedence over the fallback constant.
     */
    public function test_limit_prefers_admin_setting_over_fallback_constant(): void {
        $cmid = $this->create_activity();
        $student = $this->enrol_and_login_student($cmid);
        set_config('daily_limit', 25, 'local_ai_task_guide');

        $usage = message_limit::get_usage((int) $student->id);

        $this->assertSame(25, $usage['limit']);
    }

    /**
     * An empty or zero setting falls back to the named constant — exactly the
     * behaviour the three consumers showed before the model existed (behaviour
     * preserved, issue #143).
     */
    public function test_limit_falls_back_to_constant_for_empty_setting(): void {
        $cmid = $this->create_activity();
        $student = $this->enrol_and_login_student($cmid);

        set_config('daily_limit', '', 'local_ai_task_guide');
        $this->assertSame(10, message_limit::get_usage((int) $student->id)['limit']);

        set_config('daily_limit', 0, 'local_ai_task_guide');
        $this->assertSame(10, message_limit::get_usage((int) $student->id)['limit']);
    }

    /**
     * Counting and the limit default are implemented exactly once: across all
     * plugin classes, the midnight boundary, the COUNT join and the daily_limit
     * setting lookup appear only in the message-limit model (issue #143).
     */
    public function test_count_and_limit_default_are_implemented_exactly_once(): void {
        global $CFG;

        $root = $CFG->dirroot . '/local/ai_task_guide/classes';
        $midnightfiles = [];
        $configfiles = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $root,
            \FilesystemIterator::SKIP_DOTS
        ));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            if (strpos($content, 'usergetmidnight(') !== false) {
                $midnightfiles[] = $file->getFilename();
            }
            if (strpos($content, "get_config('local_ai_task_guide', 'daily_limit')") !== false) {
                $configfiles[] = $file->getFilename();
            }
        }

        $this->assertSame(['message_limit.php'], $midnightfiles);
        $this->assertSame(['message_limit.php'], $configfiles);
    }

    /**
     * Start-state webservice and daily-usage webservice consume the single model
     * and carry no own counting query or limit fallback anymore (issue #143). The
     * widget reads the daily limit exclusively via the start state and carries no
     * message-limit consumption of its own (issue #151).
     */
    public function test_the_webservices_consume_the_single_model_and_the_widget_does_not(): void {
        global $CFG;

        $root = $CFG->dirroot . '/local/ai_task_guide/classes';
        foreach (['external/get_initial_state.php', 'external/get_daily_usage.php'] as $path) {
            $content = file_get_contents($root . '/' . $path);

            $this->assertStringContainsString('message_limit::get_usage', $content, "{$path} does not consume the model");
            $this->assertStringNotContainsString('count_records_sql(', $content, "{$path} carries its own counting query");
            $this->assertStringNotContainsString('usergetmidnight(', $content, "{$path} computes its own midnight boundary");
            $this->assertStringNotContainsString('?: 10', $content, "{$path} carries its own magic fallback default");
        }

        $widgetcontent = file_get_contents($root . '/output/aufgabenbot_widget.php');
        $this->assertStringNotContainsString('message_limit', $widgetcontent, 'widget consumes the message-limit model');
    }

    /**
     * Both consumers report identical values for the same user at the same time:
     * the daily-usage webservice and the start-state webservice agree with the
     * model itself on used and limit (issue #143). The widget shows these
     * start-state values, so no third consumer remains (issue #151).
     */
    public function test_all_consumers_report_identical_usage_for_the_same_user(): void {
        $clock = $this->mock_clock_with_frozen();
        $cmid = $this->create_activity();
        $student = $this->enrol_and_login_student($cmid);
        set_config('daily_limit', 25, 'local_ai_task_guide');

        $midnight = usergetmidnight($clock->time());
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight + 10);
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight + 20);
        $this->insert_message($cmid, (int) $student->id, message::SENDER_STUDENT, $midnight - 60);
        $this->insert_message($cmid, (int) $student->id, message::SENDER_BOT, $midnight + 30);

        $model = message_limit::get_usage((int) $student->id);
        $this->assertSame(2, $model['used']);
        $this->assertSame(25, $model['limit']);

        $usage = get_daily_usage::execute();
        $this->assertSame($model['used'], $usage['used']);
        $this->assertSame($model['limit'], $usage['limit']);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $profile->create();
        $profile->activate();

        $initialstate = get_initial_state::execute($cmid);
        $this->assertSame($model['used'], $initialstate['dailyused']);
        $this->assertSame($model['limit'], $initialstate['dailylimit']);
    }

    /**
     * The midnight boundary reads the injected Moodle clock (issue #147): the
     * model carries the clock DI seam and no bare wall-clock time() call remains.
     */
    public function test_midnight_boundary_reads_the_injected_moodle_clock(): void {
        global $CFG;

        $content = file_get_contents($CFG->dirroot . '/local/ai_task_guide/classes/message_limit.php');

        $this->assertStringContainsString('\core\di::get(\core\clock::class)', $content);
        $this->assertDoesNotMatchRegularExpression(
            '/(?<![->\w])time\(\)/',
            $content,
            'message_limit.php must not call the wall-clock time() directly'
        );
    }
}
