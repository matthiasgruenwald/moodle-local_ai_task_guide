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
 * Unit tests for the get_daily_usage external function (issue #96).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use local_ai_task_guide\conversation;
use local_ai_task_guide\message;

/**
 * Tests for {@see get_daily_usage}.
 *
 * @covers \local_ai_task_guide\external\get_daily_usage
 */
final class get_daily_usage_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a page activity.
     *
     * @return array [course, cmid]
     */
    private function create_course_with_activity(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        return [$course, (int) $page->cmid];
    }

    /**
     * Enrol a new student into the course and make it the current user.
     *
     * @param \stdClass $course The course to enrol into.
     * @return \stdClass The student user.
     */
    private function enrol_and_login_student(\stdClass $course): \stdClass {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);
        return $student;
    }

    /**
     * Insert one message for the user's conversation, backdated to the given timestamp.
     *
     * @param int $cmid The course module id.
     * @param int $userid The owning user id.
     * @param string $sender The message sender.
     * @param int $timecreated The timestamp to backdate the message to.
     */
    private function insert_message(int $cmid, int $userid, string $sender, int $timecreated): void {
        global $DB;
        $conv = conversation::get_for_cmid_and_user($cmid, $userid);
        if ($conv === null) {
            $conv = new conversation(0, (object)['cmid' => $cmid, 'userid' => $userid]);
            $conv->create();
        }
        $msg = new message(0, (object)[
            'conversationid' => $conv->get('id'),
            'sender' => $sender,
            'message' => 'test',
            'attachment' => '',
            'attachmenttype' => '',
        ]);
        $msg->create();
        // Backdate to the desired timestamp.
        $DB->set_field('local_ai_task_guide_msg', 'timecreated', $timecreated, ['id' => $msg->get('id')]);
    }

    /**
     * A fresh student with no messages returns used=0 and limit=10 (default).
     */
    public function test_returns_zero_used_for_new_student(): void {
        [$course] = $this->create_course_with_activity();
        $this->enrol_and_login_student($course);

        $result = get_daily_usage::execute();

        $this->assertSame(0, $result['used']);
        $this->assertSame(10, $result['limit']);
    }

    /**
     * Student messages sent today are counted; yesterday's are excluded.
     */
    public function test_counts_only_todays_student_messages(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->enrol_and_login_student($course);

        $midnight = usergetmidnight(time());
        // Two messages today.
        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, $midnight + 10);
        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, $midnight + 20);
        // One from yesterday — should be excluded.
        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, $midnight - 60);
        // One bot message today — should not count.
        $this->insert_message($cmid, $student->id, message::SENDER_BOT, $midnight + 30);

        $result = get_daily_usage::execute();

        $this->assertSame(2, $result['used']);
    }

    /**
     * Admin setting local_ai_task_guide/daily_limit is reflected in the limit field.
     */
    public function test_limit_comes_from_admin_setting(): void {
        [$course] = $this->create_course_with_activity();
        $this->enrol_and_login_student($course);
        set_config('daily_limit', 25, 'local_ai_task_guide');

        $result = get_daily_usage::execute();

        $this->assertSame(25, $result['limit']);
    }

    /**
     * Only the current user's messages are counted, not another student's.
     */
    public function test_counts_only_current_user_messages(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student1 = $this->enrol_and_login_student($course);

        $student2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');

        $midnight = usergetmidnight(time());
        // Student1 has one message today.
        $this->insert_message($cmid, $student1->id, message::SENDER_STUDENT, $midnight + 10);
        // Student2 has two — must not be counted for student1.
        $this->insert_message($cmid, $student2->id, message::SENDER_STUDENT, $midnight + 10);
        $this->insert_message($cmid, $student2->id, message::SENDER_STUDENT, $midnight + 20);

        $result = get_daily_usage::execute();

        $this->assertSame(1, $result['used']);
    }
}
