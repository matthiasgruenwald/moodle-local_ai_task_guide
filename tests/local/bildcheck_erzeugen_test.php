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
 * Unit tests for the Bildverständnis-Check domain operation (Issue #196).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\fixtures\ki_anfrage_fake;
use local_ai_task_guide\fixtures\multimodal_spike_image;
use local_ai_task_guide\image_check;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/multimodal_spike_image.php');
require_once(__DIR__ . '/../fixtures/ki_anfrage_fake.php');

/**
 * Tests for {@see bildcheck_erzeugen}.
 *
 * @covers \local_ai_task_guide\local\bildcheck_erzeugen
 */
final class bildcheck_erzeugen_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a page activity and enrol a teacher; returns cm, context, teacher.
     *
     * @param string $content The page body HTML.
     * @return array{0: \cm_info, 1: \context_module, 2: \stdClass} cm, context, teacher
     */
    private function create_activity_and_login(string $content): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'content' => $content,
            'contentformat' => FORMAT_HTML,
        ]);

        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $cm = get_fast_modinfo($course)->get_cm((int) $page->cmid);
        return [$cm, \context_module::instance((int) $page->cmid), $teacher];
    }

    /**
     * Attach a readable PNG to the page body filearea.
     *
     * @param \cm_info $cm The activity to attach the image to.
     * @return string The data URI of the attached image.
     */
    private function attach_readable_image(\cm_info $cm): string {
        $pngdata = multimodal_spike_image::render_png('GEHEIMNIS');
        get_file_storage()->create_file_from_string([
            'contextid' => $cm->context->id,
            'component' => 'mod_' . $cm->modname,
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'aufgabe.png',
        ], $pngdata);

        return 'data:image/png;base64,' . base64_encode($pngdata);
    }

    /**
     * Swap the DI-bound ki_anfrage for a fake that returns canned responses.
     *
     * @param array $responses Queued fake responses, returned in order.
     * @param bool $shouldfail Whether the fake should simulate a failed AI call.
     */
    private function set_fake(array $responses = [], bool $shouldfail = false): void {
        \core\di::set(ki_anfrage::class, new ki_anfrage_fake($responses, $shouldfail));
    }

    /**
     * The generation domain operation (Issue #167 → moved in Issue #196) runs the whole
     * pipeline in one call — hashes → AI request → guard → parse → store — and stores
     * the parsed diagnosis and suggestions together with the activity context hashes.
     * The activity carries a readable embedded image, so the operation takes the `itt`
     * purpose path.
     */
    public function test_execute_stores_diagnosis_suggestions_and_hashes(): void {
        [$cm, $context, $teacher] = $this->create_activity_and_login(
            '<p>Beschreibe das Diagramm.</p><img src="@@PLUGINFILE@@/aufgabe.png" alt="Aufgabe">'
        );
        $this->attach_readable_image($cm);
        $this->set_fake(["DIAGNOSE: Das Bild zeigt ein Diagramm.\n\nVORSCHLAEGE:\n1. Achsen beschriften\n2. Legende ergänzen"]);

        $check = bildcheck_erzeugen::execute($cm, $context, (int) $teacher->id);

        $expectedcontext = activity_context_extractor::extract($cm);
        // Guard the premise: a readable image must be present.
        $this->assertNotEmpty($expectedcontext->readable_images());
        $expectedtexthash = image_check::compute_texthash($expectedcontext);
        $expectedimghashes = image_check::compute_imghashes($expectedcontext);

        $this->assertSame((int) $cm->id, (int) $check->get('cmid'));
        $this->assertSame((int) $teacher->id, (int) $check->get('userid'));
        $this->assertSame($expectedtexthash, $check->get('texthash'));
        $this->assertSame($expectedimghashes, $check->get('imghashes'));
        $this->assertSame(
            image_check::compute_contexthash($expectedtexthash, $expectedimghashes),
            $check->get('contexthash')
        );
        $this->assertSame('Das Bild zeigt ein Diagramm.', $check->get('diagnosis'));
        $this->assertSame(['Achsen beschriften', 'Legende ergänzen'], $check->suggestions());
        $this->assertSame(image_check::STATUS_CURRENT, $check->get('status'));
        $this->assertSame((int) $check->get('id'), (int) image_check::get_for_cmid((int) $cm->id)->get('id'));
    }

    /**
     * An unsuccessful AI response propagates as a moodle_exception and stores nothing.
     */
    public function test_execute_propagates_ai_error_and_stores_nothing(): void {
        [$cm, $context, $teacher] = $this->create_activity_and_login('<p>Nur eine Textaufgabe ohne Bilder.</p>');
        $this->set_fake(shouldfail: true);

        try {
            bildcheck_erzeugen::execute($cm, $context, (int) $teacher->id);
            $this->fail('Expected the AI error to propagate.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('imagecheck_error_generic', 'local_ai_task_guide'),
                $e->getMessage()
            );
        }

        $this->assertNull(image_check::get_for_cmid((int) $cm->id));
    }
}
