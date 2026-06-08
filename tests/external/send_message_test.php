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
 * Unit tests for the send_message external function's access and input gating.
 *
 * Covers acceptance criteria "Capability local/ai_task_guide:use korrekt
 * durchgesetzt" and the visibility/validation gates from issue #3. The actual
 * AI round trip through local_ai_manager is intentionally not exercised here —
 * it is proven by the multimodal spike (#1) and the live system; mocking the
 * entire connector_factory stack here would test local_ai_manager internals
 * rather than this plugin's own gating responsibilities (PRD Testing Decisions:
 * "focus on observable behaviour, not implementation details").
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see send_message}.
 *
 * @covers \local_ai_task_guide\external\send_message
 */
final class send_message_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity, returning course and cmid.
     *
     * @param array $moduleoverrides Overrides for create_module().
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(array $moduleoverrides = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', array_merge(['course' => $course->id], $moduleoverrides));

        return [$course, (int) $page->cmid];
    }

    /**
     * Activate an Aufgabenprofil for the given activity with a non-empty prompt.
     *
     * @param int $cmid
     * @return aufgabenprofil
     */
    private function activate_profile_for(int $cmid): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->activate();

        return $profile;
    }

    /**
     * A user without the local/ai_task_guide:use capability is rejected before any AI request
     * is attempted (Acceptance criterion: "Capability local/ai_task_guide:use korrekt durchgesetzt").
     */
    public function test_user_without_capability_is_rejected(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        unassign_capability('local/ai_task_guide:use', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * A draft (not yet active) Aufgabenprofil keeps the bot unusable, even for a user who
     * otherwise has the capability — "verschwindet bei draft" applies to the chat too.
     */
    public function test_message_rejected_when_profile_is_draft(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'title' => 'Entwurf']);
        $profile->create();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/' . preg_quote(get_string('aufgabenbot_error_noaccess', 'local_ai_task_guide'), '/') . '/');
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * A hidden activity keeps the bot unusable, even with an active profile and capability —
     * no second access channel (PRD: "must use Moodle visibility and availability rules").
     */
    public function test_message_rejected_when_activity_is_hidden(): void {
        [$course, $cmid] = $this->create_course_with_activity(['visible' => 0]);
        $this->activate_profile_for($cmid);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/' . preg_quote(get_string('aufgabenbot_error_noaccess', 'local_ai_task_guide'), '/') . '/');
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * An empty message is rejected before any conversation is created or AI request attempted.
     */
    public function test_empty_message_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/' . preg_quote(get_string('aufgabenbot_emptymessage', 'local_ai_task_guide'), '/') . '/');
        send_message::execute($cmid, '   ');

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $student->id));
    }

    /**
     * An overlong message is rejected before any conversation is created or AI request attempted.
     */
    public function test_overlong_message_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        send_message::execute($cmid, str_repeat('a', message::MAX_MESSAGE_LENGTH + 1));

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $student->id));
    }
}
