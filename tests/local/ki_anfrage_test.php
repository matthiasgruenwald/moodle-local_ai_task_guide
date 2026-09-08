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
 * Contract test for the ki_anfrage AI seam (Issue #189, Spec #188).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use aitool_chatgpt\connector;
use aitool_chatgpt\instance;
use GuzzleHttp\Psr7\Stream;
use local_ai_manager\local\config_manager;
use local_ai_manager\local\connector_factory;
use local_ai_manager\local\prompt_response;
use local_ai_manager\local\request_response;
use local_ai_manager\local\usage;
use local_ai_task_guide\fixtures\ki_anfrage_fake;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/ki_anfrage_fake.php');

/**
 * Tests for {@see ki_anfrage}, with the real connector_factory/config_manager/aitool_chatgpt
 * stack (Spec #188: "ein Vertragstest mit dem echten Stack" — this is that one test file).
 *
 * @covers \local_ai_task_guide\local\ki_anfrage
 */
final class ki_anfrage_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Wire a successful AI response.
     *
     * @param string $content The AI content to return.
     */
    private function mock_ai_success(string $content): void {
        $promptresponse = prompt_response::create_from_result('gpt-4o', new usage(50.0, 30.0, 20.0), $content);
        $this->mock_ai_manager(
            request_response::create_from_result(new Stream(fopen('php://temp', 'r+'))),
            $promptresponse
        );
    }

    /**
     * Wire a failing AI response.
     *
     * @param int $code
     * @param string $errormessage
     */
    private function mock_ai_failure(int $code, string $errormessage): void {
        $this->mock_ai_manager(request_response::create_from_error($code, $errormessage, ''), null);
    }

    /**
     * Set up the local_ai_manager mock stack (prior art: aufgabenchat_antwort_test,
     * image_check_test — this is the one place it will remain once #190-#192 move
     * the five callers onto {@see ki_anfrage_fake}, per Spec #188).
     *
     * @param request_response|null $requestresponse
     * @param prompt_response|null $promptresponse
     */
    private function mock_ai_manager(?request_response $requestresponse, ?prompt_response $promptresponse): void {
        global $DB;
        set_config('restricttenants', false, 'local_ai_manager');
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('local/ai_manager:use', CAP_ALLOW, $roleid, \context_system::instance()->id, true);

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
            'chat' => ['gpt-4o'],
            'itt' => ['gpt-4o'],
            'singleprompt' => ['gpt-4o'],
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
        $factorymock->method('get_purpose_by_purpose_string')->willReturnCallback(
            static function (string $purpose): \local_ai_manager\base_purpose {
                return match ($purpose) {
                    'itt' => new \aipurpose_itt\purpose(),
                    'singleprompt' => new \aipurpose_singleprompt\purpose(),
                    default => new \aipurpose_chat\purpose(),
                };
            }
        );

        \core\di::set(connector_factory::class, $factorymock);
    }

    /**
     * The most recently written local_ai_manager request log entry.
     *
     * @return \stdClass
     */
    private function latest_log_entry(): \stdClass {
        global $DB;
        $records = $DB->get_records('local_ai_manager_request_log', [], 'id DESC', '*', 0, 1);

        return reset($records);
    }

    // Antwort im laufenden Gespräch.

    /**
     * Selects the `chat` purpose and translates the given conversation context
     * into the `chat` purpose's options format; returns the AI's finished text.
     */
    public function test_antwort_im_gespraech_selects_chat_purpose_and_translates_context(): void {
        $this->setAdminUser();
        $this->mock_ai_success('Antwort im Gespräch.');
        $contextid = \context_system::instance()->id;
        $conversationcontext = [
            ['sender' => 'user', 'message' => 'Vorherige Frage'],
            ['sender' => 'ai', 'message' => 'Vorherige Antwort'],
        ];

        $ki = new ki_anfrage();
        $result = $ki->antwort_im_gespraech('Neue Frage', $conversationcontext, $contextid, 'aufgabenbot_error_generic');

        // The `chat` purpose formats the connector's raw content to HTML (local_ai_manager\manager::perform_request()).
        $this->assertSame("<p>Antwort im Gespräch.</p>\n", $result);
        $logentry = $this->latest_log_entry();
        $this->assertSame('chat', $logentry->purpose);
        $requestoptions = json_decode($logentry->requestoptions, true);
        // The `chat` purpose prepends its own markdown-formatting system message — assert only
        // that our conversationcontext survives untouched as the tail of the translated array.
        $this->assertSame($conversationcontext, array_slice($requestoptions['conversationcontext'], -2));
    }

    // Antwort zu einem Bild.

    /**
     * Selects the `itt` purpose and passes the image through the `image` option.
     */
    public function test_antwort_zu_bild_selects_itt_purpose_and_passes_image(): void {
        $this->setAdminUser();
        $this->mock_ai_success('Antwort zum Bild.');
        $contextid = \context_system::instance()->id;
        $imagedatauri = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUA' .
            'Aen63NgAAAAASUVORK5CYII=';

        $ki = new ki_anfrage();
        $result = $ki->antwort_zu_bild('Was zeigt das Bild?', $imagedatauri, $contextid, 'aufgabenbot_error_generic');

        $this->assertSame('Antwort zum Bild.', $result);
        $logentry = $this->latest_log_entry();
        $this->assertSame('itt', $logentry->purpose);
        $requestoptions = json_decode($logentry->requestoptions, true);
        $this->assertSame($imagedatauri, $requestoptions['image']);
    }

    // Einzelantwort ohne Verlauf.

    /**
     * Selects the `singleprompt` purpose for a one-off reply without history.
     */
    public function test_einzelantwort_selects_singleprompt_purpose(): void {
        $this->setAdminUser();
        $this->mock_ai_success('Einzelantwort.');
        $contextid = \context_system::instance()->id;

        $ki = new ki_anfrage();
        $result = $ki->einzelantwort('Fasse zusammen.', $contextid, 'dashboard_summary_error_generic');

        // The `singleprompt` purpose formats the connector's raw content to HTML, same as `chat`.
        $this->assertSame("<p>Einzelantwort.</p>\n", $result);
        $logentry = $this->latest_log_entry();
        $this->assertSame('singleprompt', $logentry->purpose);
    }

    // Misserfolg.

    /**
     * A failing AI response aborts with the caller's own Fehlerkennzeichen — same
     * exception type and message as the previous per-endpoint guards.
     */
    public function test_failure_aborts_with_the_callers_erroridentifier(): void {
        $this->setAdminUser();
        $this->mock_ai_failure(500, 'AI backend unavailable');
        $contextid = \context_system::instance()->id;

        $ki = new ki_anfrage();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('imagecheck_error_generic', 'local_ai_task_guide'), '/') . '/'
        );
        $ki->einzelantwort('Fasse zusammen.', $contextid, 'imagecheck_error_generic');
    }

    // DI-Auflösbarkeit.

    /**
     * The seam is resolvable through the DI container.
     */
    public function test_is_resolvable_through_the_di_container(): void {
        $this->assertInstanceOf(ki_anfrage::class, \core\di::get(ki_anfrage::class));
    }

    /**
     * The seam is replaceable through the DI container with a one-line fake.
     */
    public function test_is_replaceable_through_the_di_container(): void {
        $fake = new ki_anfrage_fake(['Fake-Antwort.']);
        \core\di::set(ki_anfrage::class, $fake);

        $resolved = \core\di::get(ki_anfrage::class);

        $this->assertSame($fake, $resolved);
        $this->assertSame(
            'Fake-Antwort.',
            $resolved->einzelantwort('Prompt', \context_system::instance()->id, 'dashboard_summary_error_generic')
        );
    }

    // Test-Fake.

    /**
     * The fake returns queued responses in order across all three operations.
     */
    public function test_fake_returns_queued_responses_in_order(): void {
        $fake = new ki_anfrage_fake(['Erste.', 'Zweite.', 'Dritte.']);
        $contextid = \context_system::instance()->id;

        $this->assertSame('Erste.', $fake->antwort_im_gespraech('m', [], $contextid, 'aufgabenbot_error_generic'));
        $this->assertSame(
            'Zweite.',
            $fake->antwort_zu_bild('p', 'data:image/png;base64,', $contextid, 'aufgabenbot_error_generic')
        );
        $this->assertSame('Dritte.', $fake->einzelantwort('p', $contextid, 'dashboard_summary_error_generic'));
    }

    /**
     * The fake can simulate an AI failure, raising the caller's own Fehlerkennzeichen.
     */
    public function test_fake_can_simulate_an_ai_failure(): void {
        $fake = new ki_anfrage_fake([], true);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_generic', 'local_ai_task_guide'), '/') . '/'
        );
        $fake->einzelantwort('p', \context_system::instance()->id, 'aufgabenbot_error_generic');
    }
}
