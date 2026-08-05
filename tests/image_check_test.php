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
 * Unit tests for the image_check module (Issue #11, V1.x; deepened per Issue #154,
 * generation domain operation per Issue #167).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use aitool_chatgpt\connector;
use aitool_chatgpt\instance;
use GuzzleHttp\Psr7\Stream;
use local_ai_manager\local\config_manager;
use local_ai_manager\local\connector_factory;
use local_ai_manager\local\prompt_response;
use local_ai_manager\local\request_response;
use local_ai_manager\local\usage;
use local_ai_task_guide\fixtures\multimodal_spike_image;
use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\activity_context_extractor;
use local_ai_task_guide\local\activity_context_image;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/multimodal_spike_image.php');

/**
 * Tests for {@see image_check}: persistence and hash mechanics (prior art),
 * the Issue #154 interface — diagnosis prompt assembly, response parsing,
 * staleness synchronization against the current activity context (text and
 * image changes detected separately) and revalidation — and the Issue #167
 * generation domain operation (hashes → AI request → guard → parse → store)
 * with a mocked AI round trip.
 *
 * @covers \local_ai_task_guide\image_check
 */
final class image_check_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build an activity context from a description and readable image data URIs.
     *
     * @param string $description The activity description text.
     * @param string[] $imagedatauris Data URIs of readable embedded images.
     * @param int $unreadablecount Additional unreadable images to include.
     * @return activity_context
     */
    private function make_context(string $description, array $imagedatauris = [], int $unreadablecount = 0): activity_context {
        $images = array_map(
            static fn(string $datauri) => activity_context_image::readable($datauri),
            $imagedatauris
        );
        for ($i = 0; $i < $unreadablecount; $i++) {
            $images[] = activity_context_image::unreadable('imagecheck_error_generic');
        }
        return new activity_context('Aktivität', $description, $images);
    }

    /**
     * Store a check whose hashes match the given context.
     *
     * @param int $cmid The course module id.
     * @param activity_context $context The context the check was created from.
     * @return image_check
     */
    private function store_check_for_context(int $cmid, activity_context $context): image_check {
        $texthash = image_check::compute_texthash($context);
        $imghashes = image_check::compute_imghashes($context);
        return image_check::store_for_cmid(
            $cmid,
            7,
            $texthash,
            $imghashes,
            image_check::compute_contexthash($texthash, $imghashes),
            'Diagnose-Text',
            '["Vorschlag 1"]'
        );
    }

    /**
     * Create a course with a page activity and enrol a teacher who both may manage
     * the profile and use the AI manager; returns activity cm_info, module context
     * and the logged-in teacher (Issue #167 generation domain operation tests).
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
     * Attach a readable PNG to the page body filearea so the extractor reports one
     * readable embedded image (same fixture approach as activity_context_extractor_test).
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
     * Replace the AI manager's connector stack by mocks so the round trip returns the
     * prepared responses without any real AI call — prior art is
     * generate_prompt_improvement_test's mock (itself after local_ai_manager's
     * manager_test). The factory resolves whichever purpose the code under test selects;
     * the `itt` purpose additionally resolves its image option against the connector, so
     * supported purposes and allowed mimetypes are stubbed too.
     *
     * @param request_response|null $requestresponse What the mocked connector's make_request returns.
     * @param prompt_response|null $promptresponse What the mocked connector's execute_prompt_completion returns.
     */
    private function mock_ai_manager(?request_response $requestresponse, ?prompt_response $promptresponse): void {
        set_config('restricttenants', false, 'local_ai_manager');
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');

        // Only is_enabled is stubbed (its real implementation probes the enabled-tool
        // plugin list); the constructor runs harmlessly (no instance record for id 0).
        // The final supported_purposes() resolves the connector name and model from the
        // instance's own state, so those are seeded via the regular setters.
        $instancemock = $this->getMockBuilder(instance::class)
            ->onlyMethods(['is_enabled'])
            ->getMock();
        $instancemock->method('is_enabled')->willReturn(true);
        $instancemock->set_connector('chatgpt');
        $instancemock->set_model('gpt-4o');

        $connectormock = $this->getMockBuilder(connector::class)
            ->disableOriginalConstructor()
            ->getMock();
        $connectormock->method('get_prompt_data')->willReturn([]);
        $connectormock->method('get_instance')->willReturn($instancemock);
        $connectormock->method('get_models_by_purpose')->willReturn([
            'singleprompt' => ['gpt-4o'],
            'itt' => ['gpt-4o'],
        ]);
        $connectormock->method('allowed_mimetypes')->willReturn(['image/png', 'image/jpeg', 'image/webp', 'image/gif']);
        if ($requestresponse !== null) {
            $connectormock->method('make_request')->willReturn($requestresponse);
        }
        if ($promptresponse !== null) {
            $connectormock->method('execute_prompt_completion')->willReturn($promptresponse);
        }

        $factorymock = $this->getMockBuilder(connector_factory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factorymock->method('get_connector_by_purpose')->willReturn($connectormock);
        $factorymock->method('get_connector_by_connectorname')->willReturn($connectormock);
        $factorymock->method('get_connector_instance_by_purpose')->willReturn($instancemock);
        // Resolve whichever purpose the code under test requests, so the mock stays
        // faithful to the purpose the domain operation actually selects.
        $factorymock->method('get_purpose_by_purpose_string')->willReturnCallback(
            static function (string $purpose): \local_ai_manager\base_purpose {
                return $purpose === 'itt' ? new \aipurpose_itt\purpose() : new \aipurpose_singleprompt\purpose();
            }
        );

        \core\di::set(connector_factory::class, $factorymock);
    }

    /**
     * Prepare a successful AI round trip returning the given content.
     *
     * @param string $content The raw AI response content.
     */
    private function mock_ai_success(string $content): void {
        $promptresponse = prompt_response::create_from_result('gpt-4o', new usage(50.0, 30.0, 20.0), $content);

        $this->mock_ai_manager(
            request_response::create_from_result(new Stream(fopen('php://temp', 'r+'))),
            $promptresponse
        );
    }

    /**
     * Prepare a failing AI round trip on the transport level.
     *
     * @param int $code The HTTP status code of the failure.
     * @param string $errormessage The error message of the failure.
     */
    private function mock_ai_failure(int $code, string $errormessage): void {
        $this->mock_ai_manager(request_response::create_from_error($code, $errormessage, ''), null);
    }

    public function test_get_for_cmid_returns_null_when_no_record(): void {
        $this->assertNull(image_check::get_for_cmid(999));
    }

    public function test_store_for_cmid_creates_record(): void {
        $check = image_check::store_for_cmid(
            42,
            7,
            'texthash1',
            '["imghash1"]',
            'contexthash1',
            'Diagnose-Text',
            '["Vorschlag 1"]'
        );

        $this->assertNotEquals(0, $check->get('id'));
        $this->assertSame(42, (int) $check->get('cmid'));
        $this->assertSame(7, (int) $check->get('userid'));
        $this->assertSame('Diagnose-Text', $check->get('diagnosis'));
        $this->assertSame(image_check::STATUS_CURRENT, $check->get('status'));
    }

    public function test_store_for_cmid_overwrites_existing_record(): void {
        $first = image_check::store_for_cmid(42, 7, 'h1', '[]', 'c1', 'Alt', '[]');
        $second = image_check::store_for_cmid(42, 8, 'h2', '[]', 'c2', 'Neu', '["V"]');

        $this->assertSame((int) $first->get('id'), (int) $second->get('id'));
        $this->assertSame('Neu', $second->get('diagnosis'));
        $this->assertSame(8, (int) $second->get('userid'));
    }

    public function test_get_for_cmid_returns_stored_record(): void {
        image_check::store_for_cmid(42, 7, 'h1', '[]', 'c1', 'Diagnose', '[]');

        $found = image_check::get_for_cmid(42);
        $this->assertNotNull($found);
        $this->assertSame('Diagnose', $found->get('diagnosis'));
    }

    public function test_compute_contexthash_is_deterministic(): void {
        $hash1 = image_check::compute_contexthash('texthash', '["img1","img2"]');
        $hash2 = image_check::compute_contexthash('texthash', '["img1","img2"]');
        $this->assertSame($hash1, $hash2);
    }

    public function test_compute_contexthash_differs_on_text_change(): void {
        $hash1 = image_check::compute_contexthash('textA', '["img1"]');
        $hash2 = image_check::compute_contexthash('textB', '["img1"]');
        $this->assertNotSame($hash1, $hash2);
    }

    public function test_compute_contexthash_differs_on_image_change(): void {
        $hash1 = image_check::compute_contexthash('textA', '["img1"]');
        $hash2 = image_check::compute_contexthash('textA', '["img2"]');
        $this->assertNotSame($hash1, $hash2);
    }

    public function test_compute_texthash_hashes_the_description(): void {
        $context = $this->make_context('Aufgabenbeschreibung');
        $this->assertSame(sha1('Aufgabenbeschreibung'), image_check::compute_texthash($context));
    }

    public function test_compute_imghashes_lists_readable_images_only(): void {
        $context = $this->make_context('Text', ['data:image/png;base64,AAA', 'data:image/png;base64,BBB'], 1);

        $expected = json_encode([sha1('data:image/png;base64,AAA'), sha1('data:image/png;base64,BBB')]);
        $this->assertSame($expected, image_check::compute_imghashes($context));
    }

    public function test_compute_imghashes_is_empty_json_without_readable_images(): void {
        $this->assertSame('[]', image_check::compute_imghashes($this->make_context('Text')));
        $this->assertSame('[]', image_check::compute_imghashes($this->make_context('Text', [], 2)));
    }

    public function test_build_diagnosis_prompt_without_images(): void {
        $prompt = image_check::build_diagnosis_prompt($this->make_context('Beschreibung der Aufgabe'));

        $this->assertStringContainsString('Du bist ein didaktischer Assistent für Moodle-Aktivitäten.', $prompt);
        $this->assertStringContainsString("\"\"\"\nBeschreibung der Aufgabe\n\"\"\"", $prompt);
        $this->assertStringContainsString('Die Aktivität enthält keine eingebetteten Bilder.', $prompt);
        $this->assertStringContainsString('Beschreibe, wie du die Aufgabenstellung interpretierst.', $prompt);
        $this->assertStringContainsString('DIAGNOSE', $prompt);
        $this->assertStringContainsString('VORSCHLAEGE', $prompt);
        $this->assertStringNotContainsString('Das erste Bild ist dieser Anfrage beigefügt.', $prompt);
    }

    public function test_build_diagnosis_prompt_counts_readable_images_only(): void {
        $prompt = image_check::build_diagnosis_prompt(
            $this->make_context('Beschreibung', ['data:image/png;base64,AAA', 'data:image/png;base64,BBB'], 1)
        );

        $this->assertStringContainsString('Die Aktivität enthält 2 eingebettete(s) Bild(er).', $prompt);
        $this->assertStringContainsString('Das erste Bild ist dieser Anfrage beigefügt.', $prompt);
        $this->assertStringContainsString(
            'Beschreibe, wie du das Bild im Verhältnis zur Aufgabenstellung interpretierst.',
            $prompt
        );
    }

    public function test_parse_response_extracts_diagnosis_and_suggestions(): void {
        $content = "DIAGNOSE: Das Bild zeigt ein Diagramm.\n\nVORSCHLAEGE:\n1. Achsen beschriften\n2. Legende ergänzen";

        [$diagnosis, $suggestions] = image_check::parse_response($content);

        $this->assertSame('Das Bild zeigt ein Diagramm.', $diagnosis);
        $this->assertSame(['Achsen beschriften', 'Legende ergänzen'], $suggestions);
    }

    public function test_parse_response_strips_markdown_decorations_from_sections(): void {
        // Regression (Bug-Jagd #92, Runde 4): Modelle dekorieren die Sektions-
        // labels mit Markdown-Bold; die Marker duerfen weder in der Diagnose
        // noch in den Vorschlaegen landen.
        $content = "**DIAGNOSE:** Das Bild zeigt ein Diagramm.\n\n2. **VORSCHLAEGE:**\n"
            . "1. **Achsen beschriften**\n2. Legende ergänzen";

        [$diagnosis, $suggestions] = image_check::parse_response($content);

        $this->assertSame('Das Bild zeigt ein Diagramm.', $diagnosis);
        $this->assertSame(['Achsen beschriften', 'Legende ergänzen'], $suggestions);
    }

    public function test_parse_response_without_sections_keeps_content_as_diagnosis(): void {
        [$diagnosis, $suggestions] = image_check::parse_response('Freitext-Antwort ohne Abschnitte.');

        $this->assertSame('Freitext-Antwort ohne Abschnitte.', $diagnosis);
        $this->assertSame([], $suggestions);
    }

    public function test_parse_response_without_vorschlaege_yields_no_suggestions(): void {
        [$diagnosis, $suggestions] = image_check::parse_response('DIAGNOSE: Nur ein Diagnose-Abschnitt.');

        $this->assertSame('Nur ein Diagnose-Abschnitt.', $diagnosis);
        $this->assertSame([], $suggestions);
    }

    public function test_parse_response_strips_numbering_and_skips_empty_lines(): void {
        $content = "DIAGNOSE: Diagnose.\nVORSCHLAEGE:\n1. Erster Punkt\n\n2) Zweiter Punkt\n   \n- Unnummerierter Punkt";

        [, $suggestions] = image_check::parse_response($content);

        $this->assertSame(['Erster Punkt', 'Zweiter Punkt', '- Unnummerierter Punkt'], $suggestions);
    }

    public function test_sync_status_keeps_current_when_context_unchanged(): void {
        $context = $this->make_context('Beschreibung', ['data:image/png;base64,AAA']);
        $check = $this->store_check_for_context(42, $context);

        $check->sync_status($context);

        $this->assertSame(image_check::STATUS_CURRENT, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_marks_stale_on_text_change(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Alter Text', ['data:image/png;base64,AAA']));

        $check->sync_status($this->make_context('Neuer Text', ['data:image/png;base64,AAA']));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_marks_stale_on_image_change(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Text', ['data:image/png;base64,AAA']));

        $check->sync_status($this->make_context('Text', ['data:image/png;base64,BBB']));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_marks_stale_when_images_disappear(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Text', ['data:image/png;base64,AAA']));

        $check->sync_status($this->make_context('Text'));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_returns_to_current_when_context_matches_again(): void {
        $context = $this->make_context('Text', ['data:image/png;base64,AAA']);
        $check = $this->store_check_for_context(42, $context);
        $check->sync_status($this->make_context('Geänderter Text'));
        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));

        $check->sync_status($context);

        $this->assertSame(image_check::STATUS_CURRENT, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_keeps_revalidated_while_context_matches(): void {
        $context = $this->make_context('Text', ['data:image/png;base64,AAA']);
        $check = $this->store_check_for_context(42, $context);
        $check->mark_revalidated($context, 99);

        $check->sync_status($context);

        $this->assertSame(image_check::STATUS_REVALIDATED, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_mark_revalidated_updates_status_metadata_and_reference_hashes(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Alter Text'));
        $check->sync_status($this->make_context('Neuer Text'));

        $newcontext = $this->make_context('Neuer Text', ['data:image/png;base64,AAA']);
        $check->mark_revalidated($newcontext, 99, 'Kontext geändert aber weiterhin gültig');

        $reloaded = image_check::get_for_cmid(42);
        $this->assertSame(image_check::STATUS_REVALIDATED, $reloaded->get('status'));
        $this->assertSame(99, (int) $reloaded->get('revalidatedby'));
        $this->assertNotNull($reloaded->get('revalidatedtime'));
        $this->assertSame('Kontext geändert aber weiterhin gültig', $reloaded->get('revalidatenote'));
        $this->assertSame(image_check::compute_texthash($newcontext), $reloaded->get('texthash'));
        $this->assertSame(image_check::compute_imghashes($newcontext), $reloaded->get('imghashes'));
    }

    public function test_revalidated_check_becomes_stale_on_further_context_change(): void {
        $context = $this->make_context('Text');
        $check = $this->store_check_for_context(42, $context);
        $check->sync_status($this->make_context('Geänderter Text'));
        $changedcontext = $this->make_context('Geänderter Text');
        $check->mark_revalidated($changedcontext, 99);
        $this->assertSame(image_check::STATUS_REVALIDATED, image_check::get_for_cmid(42)->get('status'));

        $check->sync_status($this->make_context('Nochmals geändert'));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_new_check_resets_revalidation_fields(): void {
        $context = $this->make_context('Text');
        $check = $this->store_check_for_context(42, $context);
        $check->mark_revalidated($context, 99, 'Note');

        $new = image_check::store_for_cmid(42, 7, 'h2', '[]', 'c2', 'Neu', '[]');

        $this->assertSame(image_check::STATUS_CURRENT, $new->get('status'));
        $this->assertNull($new->get('revalidatedby'));
        $this->assertNull($new->get('revalidatedtime'));
        $this->assertNull($new->get('revalidatenote'));
    }

    /**
     * The generation domain operation (Issue #167, Spec #157 Slice S5) runs the whole
     * pipeline in one call — hashes → AI request → guard → parse → store — and stores
     * the parsed diagnosis and suggestions together with the activity context hashes.
     * The activity carries a readable embedded image, so the operation takes the `itt`
     * purpose path, whose output formatting is identity and thus passes the mocked
     * DIAGNOSE/VORSCHLAEGE response through to the parser unchanged.
     */
    public function test_generate_for_cmid_stores_diagnosis_suggestions_and_hashes(): void {
        [$cm, $context, $teacher] = $this->create_activity_and_login(
            '<p>Beschreibe das Diagramm.</p><img src="@@PLUGINFILE@@/aufgabe.png" alt="Aufgabe">'
        );
        $this->attach_readable_image($cm);
        $this->mock_ai_success(
            "DIAGNOSE: Das Bild zeigt ein Diagramm.\n\nVORSCHLAEGE:\n1. Achsen beschriften\n2. Legende ergänzen"
        );

        $check = image_check::generate_for_cmid($cm, $context, (int) $teacher->id);

        $expectedcontext = activity_context_extractor::extract($cm);
        // Guard the premise: a readable image must be present, otherwise the operation
        // would silently take the `singleprompt` fallback instead of the `itt` path.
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
     * An unsuccessful AI response is mapped by the guard inside the domain operation
     * itself — the localized Fehlerkennzeichen surfaces as API exception with the AI
     * error message as debuginfo, and nothing is stored (Spec #157 Slice S5).
     */
    public function test_generate_for_cmid_propagates_ai_error_and_stores_nothing(): void {
        [$cm, $context, $teacher] = $this->create_activity_and_login('<p>Nur eine Textaufgabe ohne Bilder.</p>');
        $this->mock_ai_failure(500, 'AI backend unavailable');

        try {
            image_check::generate_for_cmid($cm, $context, (int) $teacher->id);
            $this->fail('Expected the AI error to propagate as an API error.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('imagecheck_error_generic', 'local_ai_task_guide'),
                $e->getMessage()
            );
            $this->assertSame('AI backend unavailable', $e->debuginfo);
        }

        $this->assertNull(image_check::get_for_cmid((int) $cm->id));
    }

    /**
     * suggestions reads the stored column without a decode fallback (Issue #167):
     * the write invariant guarantees a valid JSON array of strings.
     */
    public function test_suggestions_returns_the_stored_json_array(): void {
        $check = image_check::store_for_cmid(42, 7, 'h', '[]', 'c', 'Diagnose', '["Vorschlag 1","Vorschlag 2"]');

        $this->assertSame(['Vorschlag 1', 'Vorschlag 2'], $check->suggestions());
    }
}
