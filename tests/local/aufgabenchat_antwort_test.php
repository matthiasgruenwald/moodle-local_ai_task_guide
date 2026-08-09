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
 * Tests for the aufgabenchat_antwort domain operation (Issue #176).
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
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;

/**
 * Tests for {@see aufgabenchat_antwort}.
 *
 * @covers \local_ai_task_guide\local\aufgabenchat_antwort
 */
final class aufgabenchat_antwort_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course + page activity; return [cm_info, context_module, student].
     *
     * @return array{0: \cm_info, 1: \context_module, 2: \stdClass}
     */
    private function create_activity_with_student(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $cm = get_fast_modinfo($course)->get_cm($cmid);
        $context = \context_module::instance($cmid);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        // execute() checks the local_ai_manager capability against $USER, not the userid
        // parameter (production callers always pass $USER->id) — the test must match.
        $this->setUser($student);

        return [$cm, $context, $student];
    }

    /**
     * Create and activate an Aufgabenprofil for the given cmid.
     *
     * @param int   $cmid
     * @param array $overrides Profile field overrides.
     * @return aufgabenprofil
     */
    private function create_active_profile(int $cmid, array $overrides = []): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) array_merge([
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES,
        ], $overrides));
        $profile->create();
        $profile->activate();

        return $profile;
    }

    /**
     * Minimal valid PNG data URI.
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * Wire a successful AI response (both chat and itt purposes use the same mock path).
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
     * @param int    $code
     * @param string $errormessage
     */
    private function mock_ai_failure(int $code, string $errormessage): void {
        $this->mock_ai_manager(request_response::create_from_error($code, $errormessage, ''), null);
    }

    /**
     * Set up the local_ai_manager mock stack (after image_check_test's mock_ai_manager).
     *
     * @param request_response|null $requestresponse
     * @param prompt_response|null  $promptresponse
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
                return $purpose === 'itt' ? new \aipurpose_itt\purpose() : new \aipurpose_chat\purpose();
            }
        );

        \core\di::set(connector_factory::class, $factorymock);
    }

    // --- Textweg ---

    /**
     * Successful text-path reply: both messages are stored and returned.
     */
    public function test_execute_text_path_stores_and_returns_both_messages(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->mock_ai_success('Das ist die KI-Antwort.');

        $result = aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Meine Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $this->assertArrayHasKey('studentmessage', $result);
        $this->assertArrayHasKey('botmessage', $result);
        $this->assertSame('student', $result['studentmessage']->get('sender'));
        $this->assertSame('bot', $result['botmessage']->get('sender'));
        // local_ai_manager formats the connector's raw content to HTML before returning it.
        $this->assertSame("<p>Das ist die KI-Antwort.</p>\n", $result['botmessage']->get('message'));

        // Persistence: both messages exist in the DB.
        $conv = conversation::get_for_cmid_and_user($cm->id, (int) $student->id);
        $this->assertNotNull($conv);
        $this->assertSame(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv->get('id')]));
    }

    // --- Bildweg ---

    /**
     * Image-attachment triggers the image-aware (itt) path; bot reply is stored.
     */
    public function test_execute_image_path_with_attachment_stores_bot_reply(): void {
        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES]);

        $this->mock_ai_success('Bildantwort.');

        $result = aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Schau dir das an',
            $this->image_data_uri(),
            message::ATTACHMENTTYPE_IMAGE,
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        // local_ai_manager formats the connector's raw content to HTML before returning it.
        $this->assertSame("<p>Bildantwort.</p>\n", $result['botmessage']->get('message'));
    }

    // --- Persistenz der Bot-Nachricht ---

    /**
     * The bot message is persisted with SENDER_BOT after a successful AI response.
     */
    public function test_bot_message_is_persisted_with_sender_bot(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->mock_ai_success('KI-Antwort gespeichert.');

        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $conv = conversation::get_for_cmid_and_user($cm->id, (int) $student->id);
        $botmessages = $DB->get_records('local_ai_task_guide_msg', [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_BOT,
        ]);
        $this->assertCount(1, $botmessages);
        $this->assertSame("<p>KI-Antwort gespeichert.</p>\n", reset($botmessages)->message);
    }

    // --- Verlauf im Folge-Aufruf ---

    /**
     * A second call includes the first exchange in the conversation history.
     */
    public function test_second_call_includes_history_from_first_exchange(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->mock_ai_success('Erste Antwort.');
        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Erste Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $this->mock_ai_success('Zweite Antwort.');
        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Zweite Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $conv = conversation::get_for_cmid_and_user($cm->id, (int) $student->id);
        $this->assertSame(4, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv->get('id')]));
    }
}
