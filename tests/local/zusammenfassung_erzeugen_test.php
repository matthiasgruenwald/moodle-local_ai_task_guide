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
 * Tests for the zusammenfassung_erzeugen domain operation (Issue #175).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\fixtures\ki_anfrage_fake;
use local_ai_task_guide\message;
use local_ai_task_guide\summary;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/ki_anfrage_fake.php');

/**
 * Tests for {@see zusammenfassung_erzeugen}.
 *
 * @covers \local_ai_task_guide\local\zusammenfassung_erzeugen
 */
final class zusammenfassung_erzeugen_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity.
     *
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);

        return [$course, (int) $page->cmid];
    }

    /**
     * Add a student message to the activity so the operation has something to summarize.
     *
     * @param int $cmid
     * @param int $userid
     */
    private function add_student_message(int $cmid, int $userid): void {
        $conv = conversation::get_or_create_for_cmid_and_user($cmid, $userid);
        $msg = new message(0, (object) [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie rechne ich Brüche?',
        ]);
        $msg->create();
    }

    /**
     * Register ki_anfrage_fake for the given responses.
     *
     * @param string[] $responses Responses to return in order.
     * @param bool     $shouldfail When true, every operation throws.
     */
    private function set_fake(array $responses = [], bool $shouldfail = false): void {
        \core\di::set(ki_anfrage::class, new ki_anfrage_fake($responses, $shouldfail));
    }

    // KI-Mock-Tests.

    /**
     * Successful AI round trip: summary is stored and returned.
     */
    public function test_execute_stores_and_returns_summary_on_success(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_student_message($cmid, (int) $student->id);
        $context = \context_module::instance($cmid);
        // The manager::perform_request() call checks local_ai_manager:use against $USER.
        $this->setUser($student);

        $this->set_fake(['Dies ist die Zusammenfassung.']);

        $result = zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context);

        $this->assertInstanceOf(summary::class, $result);
        $this->assertSame('Dies ist die Zusammenfassung.', $result->get('content'));
        $this->assertNotNull(summary::get_for_cmid($cmid), 'Summary must be persisted.');
    }

    /**
     * Schwerpunkt is passed to the prompt and stored with the summary.
     */
    public function test_execute_stores_effective_summaryfocus_with_summary(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_student_message($cmid, (int) $student->id);
        $context = \context_module::instance($cmid);
        // The manager::perform_request() call checks local_ai_manager:use against $USER.
        $this->setUser($student);

        $this->set_fake(['Zusammenfassung mit Schwerpunkt.']);

        $result = zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context, 'Verständnisfehler');

        $this->assertSame('Verständnisfehler', $result->get('focus'));
    }

    /**
     * No Schülerchats → moodle_exception with 'dashboard_summary_error_nochats'.
     */
    public function test_execute_throws_when_no_chats(): void {
        [, $cmid] = $this->create_course_with_activity();
        $context = \context_module::instance($cmid);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('dashboard_summary_error_nochats', 'local_ai_task_guide'), '/') . '/'
        );
        zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context);
    }

    /**
     * AI error → moodle_exception with 'dashboard_summary_error_generic'.
     */
    public function test_execute_throws_on_ai_failure(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_student_message($cmid, (int) $student->id);
        $context = \context_module::instance($cmid);
        // The manager::perform_request() call checks local_ai_manager:use against $USER.
        $this->setUser($student);

        $this->set_fake(shouldfail: true);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('dashboard_summary_error_generic', 'local_ai_task_guide'), '/') . '/'
        );
        zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context);
    }

    // Schwerpunkt-Auflösung (moved from generate_summary_test, Issue #175).

    /**
     * resolve_summaryfocus reads the default from the Aufgabenprofil.
     */
    public function test_resolves_summaryfocus_from_profile_default(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Schüleräußerungen stärker gewichten',
        ]);
        $profile->save();

        $this->assertSame(
            'Schüleräußerungen stärker gewichten',
            zusammenfassung_erzeugen::resolve_summaryfocus($cmid)
        );
    }

    /**
     * No Aufgabenprofil → empty Schwerpunkt.
     */
    public function test_resolves_empty_summaryfocus_when_no_profile_exists(): void {
        [, $cmid] = $this->create_course_with_activity();

        $this->assertSame('', zusammenfassung_erzeugen::resolve_summaryfocus($cmid));
    }

    /**
     * A non-null override is used verbatim, regardless of the profile default (Issue #63).
     */
    public function test_effective_summaryfocus_uses_override_verbatim_when_provided(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'p', 'summaryfocus' => 'Default']);
        $profile->save();

        $this->assertSame(
            'Abweichender Override',
            zusammenfassung_erzeugen::resolve_effective_summaryfocus($cmid, 'Abweichender Override')
        );
    }

    /**
     * Empty override means explicitly no Schwerpunkt — no silent fallback to profile default.
     */
    public function test_effective_summaryfocus_empty_override_means_explicitly_none(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'p', 'summaryfocus' => 'Default']);
        $profile->save();

        $this->assertSame('', zusammenfassung_erzeugen::resolve_effective_summaryfocus($cmid, ''));
    }

    /**
     * Null override falls back to profile default.
     */
    public function test_effective_summaryfocus_falls_back_to_profile_default_when_null(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'p', 'summaryfocus' => 'Default']);
        $profile->save();

        $this->assertSame('Default', zusammenfassung_erzeugen::resolve_effective_summaryfocus($cmid, null));
    }
}
