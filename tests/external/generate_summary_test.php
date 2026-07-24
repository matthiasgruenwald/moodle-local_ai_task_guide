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
 * Unit tests for the generate_summary external function's access and input gating.
 *
 * Covers acceptance criterion "Lehrkraft mit generatesummary kann Zusammenfassung
 * manuell ausloesen" from issue #6. Mirrors send_message_test's deliberate scope
 * decision: the actual AI round trip through local_ai_manager is not exercised
 * here — mocking the entire connector_factory stack would test local_ai_manager
 * internals rather than this plugin's own gating/persistence responsibilities
 * (PRD Testing Decisions: "focus on observable behaviour, not implementation
 * details"). What *is* tested here is everything that must hold true *before*
 * any AI request is attempted: capability enforcement and the "nothing to
 * summarize yet" guard that protects against wasted AI cost.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;
use local_ai_task_guide\summary;


/**
 * Tests for {@see generate_summary}.
 *
 * @covers \local_ai_task_guide\external\generate_summary
 */
final class generate_summary_test extends \advanced_testcase {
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
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return [$course, (int) $page->cmid];
    }

    /**
     * Enrol a user with the given role and switch to them.
     *
     * @param \stdClass $course
     * @param string $role
     * @return \stdClass the enrolled user
     */
    private function enrol_and_login(\stdClass $course, string $role): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, $role);
        $this->setUser($user);

        return $user;
    }

    /**
     * Store a Schuelerchat message for the given activity and student, creating the
     * conversation on demand — gives the activity something to summarize.
     *
     * @param int $cmid
     * @param int $userid
     * @param string $text
     */
    private function add_chat_message(int $cmid, int $userid, string $text): void {
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, $userid);
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => $text,
        ]);
        $message->create();
    }

    /**
     * A user without the local/ai_task_guide:generatesummary capability is rejected
     * before any AI request is attempted (Acceptance criterion: "Lehrkraft mit
     * generatesummary kann Zusammenfassung manuell ausloesen" implies others cannot).
     */
    public function test_user_without_capability_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $student = $this->enrol_and_login($course, 'student');
        $this->add_chat_message($cmid, (int) $student->id, 'Wie geht das?');

        $this->expectException(\required_capability_exception::class);
        generate_summary::execute($cmid);

        $this->assertNull(summary::get_for_cmid($cmid));
    }

    /**
     * A teacher (without editing rights) holds generatesummary by default and is not
     * blocked by the capability gate (Acceptance criterion: "Lehrkraefte ohne
     * Bearbeitungsrechte koennen ... Zusammenfassungen generieren").
     */
    public function test_teacher_without_editing_rights_holds_capability(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $teacher = $this->enrol_and_login($course, 'teacher');
        $context = \context_module::instance($cmid);

        $this->assertTrue(has_capability('local/ai_task_guide:generatesummary', $context, $teacher));
        $this->assertFalse(has_capability('local/ai_task_guide:manageprofile', $context, $teacher));
    }

    /**
     * Generation is blocked with a clear error when there are no Schuelerchats yet —
     * protects against an AI request (and its cost) with nothing to summarize.
     */
    public function test_generation_rejected_when_no_chats_exist(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->enrol_and_login($course, 'editingteacher');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('dashboard_summary_error_nochats', 'local_ai_task_guide'), '/') . '/'
        );
        generate_summary::execute($cmid);

        $this->assertNull(summary::get_for_cmid($cmid));
    }

    /**
     * Manager-level access (e.g. course manager visiting a module without being enrolled
     * as a teacher) also holds the capability via the manager archetype.
     */
    public function test_manager_holds_capability_via_archetype(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $manager = $this->getDataGenerator()->create_user();
        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, \context_course::instance($course->id)->id);

        $this->assertTrue(has_capability('local/ai_task_guide:generatesummary', $context, $manager));
    }

    /**
     * generate_summary reads the Zusammenfassungs-Schwerpunkt persisted on the
     * Aufgabenprofil to pass along to the prompt builder — no UI element exists
     * on this external function for a per-run override (Issue #62 acceptance
     * criterion; the override itself follows in issue #63).
     */
    public function test_resolves_summaryfocus_from_profile_default(): void {
        [, $cmid] = $this->create_course_with_activity();

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Schüleräußerungen stärker gewichten',
        ]);
        $profile->save();

        $method = new \ReflectionMethod(generate_summary::class, 'resolve_summaryfocus');
        $method->setAccessible(true);

        $this->assertSame('Schüleräußerungen stärker gewichten', $method->invoke(null, $cmid));
    }

    /**
     * An activity without an Aufgabenprofil (or with an empty Schwerpunkt) resolves
     * to an empty Schwerpunkt, keeping the generated prompt unaffected.
     */
    public function test_resolves_empty_summaryfocus_when_no_profile_exists(): void {
        [, $cmid] = $this->create_course_with_activity();

        $method = new \ReflectionMethod(generate_summary::class, 'resolve_summaryfocus');
        $method->setAccessible(true);

        $this->assertSame('', $method->invoke(null, $cmid));
    }

    /**
     * A non-null override (even a differing one) is passed through verbatim,
     * regardless of the persisted profile default (Issue #63 acceptance criterion:
     * "der übergebene Wert ... wird unverändert an den Prompt-Builder weitergereicht").
     */
    public function test_effective_summaryfocus_uses_override_verbatim_when_provided(): void {
        [, $cmid] = $this->create_course_with_activity();

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Default-Schwerpunkt',
        ]);
        $profile->save();

        $method = new \ReflectionMethod(generate_summary::class, 'resolve_effective_summaryfocus');
        $method->setAccessible(true);

        $this->assertSame('Abweichender Override', $method->invoke(null, $cmid, 'Abweichender Override'));
    }

    /**
     * An explicitly empty override means "no Schwerpunkt for this run" — no silent
     * fallback to the profile default (Issue #63 acceptance criterion: "geleertes
     * Override-Feld führt zu einer Generierung ohne Schwerpunkt-Baustein im Prompt").
     */
    public function test_effective_summaryfocus_empty_override_means_explicitly_none_not_fallback(): void {
        [, $cmid] = $this->create_course_with_activity();

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Default-Schwerpunkt',
        ]);
        $profile->save();

        $method = new \ReflectionMethod(generate_summary::class, 'resolve_effective_summaryfocus');
        $method->setAccessible(true);

        $this->assertSame('', $method->invoke(null, $cmid, ''));
    }

    /**
     * No override provided (null) falls back to the persisted profile default —
     * covers callers other than the dashboard form, which always submits a value.
     */
    public function test_effective_summaryfocus_falls_back_to_profile_default_when_override_not_provided(): void {
        [, $cmid] = $this->create_course_with_activity();

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Default-Schwerpunkt',
        ]);
        $profile->save();

        $method = new \ReflectionMethod(generate_summary::class, 'resolve_effective_summaryfocus');
        $method->setAccessible(true);

        $this->assertSame('Default-Schwerpunkt', $method->invoke(null, $cmid, null));
    }

    /**
     * A teacher without editing rights (holds generatesummary, not manageprofile)
     * can generate with an override that differs from the profile default — no
     * additional capability error — and the stored profile default is left
     * untouched afterwards (Issue #63 acceptance criteria: "kann erfolgreich ...
     * generieren" and "gespeicherte Default-Schwerpunkt bleibt unveraendert").
     */
    public function test_teacher_without_editing_rights_can_use_differing_override_without_altering_default(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_chat_message($cmid, (int) $student->id, 'Wie geht das?');

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Default-Schwerpunkt',
        ]);
        $profile->save();

        $this->enrol_and_login($course, 'teacher');

        // Past the capability/chats gates, the request reaches the AI round trip and
        // fails there (local_ai_manager isn't configured in this test) — any
        // exception other than a capability rejection proves the gates let the
        // request through (the AI round trip itself is out of scope, see the class
        // doc comment).
        try {
            generate_summary::execute($cmid, 'Abweichender Override');
            $this->fail('Expected an exception from the (unconfigured) AI round trip.');
        } catch (\required_capability_exception $e) {
            $this->fail('Teacher without editing rights must not be blocked by a capability error.');
        } catch (\moodle_exception $e) {
            // Expected: the unconfigured AI round trip fails past the gates.
            $this->assertNotEmpty($e->getMessage());
        }

        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertSame('Default-Schwerpunkt', $reloaded->get('summaryfocus'));
    }
}
