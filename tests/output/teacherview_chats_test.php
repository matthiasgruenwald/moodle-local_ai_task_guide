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
 * Unit tests for the Lehreransicht's "Schülerchats" widget exported template data.
 *
 * Covers acceptance criterion "Lehrkraft mit viewstudentchats sieht Schuelerchats
 * gruppiert nach Schueler inkl. aller Nachrichtentypen" from issue #6 — the widget
 * must surface text, image and PDF-as-image messages alike, with the exact
 * attachment data URI a template can render directly.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\message;
use stdClass;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see teacherview_chats}.
 *
 * @covers \local_ai_task_guide\output\teacherview_chats
 */
final class teacherview_chats_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build a fake Schuelerchat group without DB access — mirrors
     * {@see \local_ai_task_guide\local\summary_builder_test::fake_group()}.
     *
     * @param string $fullname A fake student full name.
     * @param message[] $messages
     * @return stdClass `{user, conversation, messages}`
     */
    private function fake_group(string $fullname, array $messages): stdClass {
        $user = new stdClass();
        $user->id = 0;
        $user->firstname = explode(' ', $fullname)[0];
        $user->lastname = explode(' ', $fullname)[1] ?? '';
        $user->firstnamephonetic = '';
        $user->lastnamephonetic = '';
        $user->middlename = '';
        $user->alternatename = '';

        return (object) ['user' => $user, 'conversation' => null, 'messages' => $messages];
    }

    /**
     * Build a fake message without DB access.
     *
     * @param string $sender
     * @param string $text
     * @param string $attachment
     * @param string $attachmenttype
     * @return message
     */
    private function fake_message(string $sender, string $text, string $attachment = '', string $attachmenttype = ''): message {
        return new message(0, (object) [
            'conversationid' => 1,
            'sender' => $sender,
            'message' => $text,
            'attachment' => $attachment,
            'attachmenttype' => $attachmenttype,
        ]);
    }

    /**
     * Groups carry the student's full name, a localized message count and the
     * exported turns in order — what the "gruppiert nach Schueler" template needs.
     */
    public function test_exports_group_with_studentname_messagecount_and_turns(): void {
        global $PAGE;

        $group = $this->fake_group('Anna Beispiel', [
            $this->fake_message(message::SENDER_STUDENT, 'Wie löse ich Aufgabe 2?'),
            $this->fake_message(message::SENDER_BOT, 'Schau dir den ersten Rechenschritt an.'),
        ]);

        $widget = new teacherview_chats([$group]);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hasgroups);
        $this->assertCount(1, $data->groups);
        $this->assertSame('Anna Beispiel', $data->groups[0]->studentname);
        $this->assertSame(
            get_string('teacherview_chats_messagecount', 'local_ai_task_guide', 2),
            $data->groups[0]->messagecount
        );

        [$studentturn, $botturn] = $data->groups[0]->messages;
        $this->assertFalse($studentturn->isbot);
        $this->assertSame(get_string('aufgabenbot_turnlabel_student', 'local_ai_task_guide'), $studentturn->senderlabel);
        $this->assertSame('Wie löse ich Aufgabe 2?', $studentturn->text);
        $this->assertFalse($studentturn->hasattachment);

        $this->assertTrue($botturn->isbot);
        $this->assertSame(get_string('aufgabenbot_turnlabel_bot', 'local_ai_task_guide'), $botturn->senderlabel);
    }

    /**
     * Image and PDF-as-image attachments are exported with their full data URI
     * (for direct rendering) and a kind-specific label — "alle Nachrichtentypen".
     */
    public function test_exports_attachments_with_data_uri_and_type_specific_label(): void {
        global $PAGE;

        $imagemessage = $this->fake_message(
            message::SENDER_STUDENT, 'Hier mein Foto', 'data:image/png;base64,AAAA', message::ATTACHMENTTYPE_IMAGE
        );
        $pdfmessage = $this->fake_message(
            message::SENDER_STUDENT, 'Hier meine Datei', 'data:image/png;base64,BBBB', message::ATTACHMENTTYPE_PDF
        );
        $group = $this->fake_group('Lea Lehrer', [$imagemessage, $pdfmessage]);

        $widget = new teacherview_chats([$group]);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        [$exportedimage, $exportedpdf] = $data->groups[0]->messages;

        $this->assertTrue($exportedimage->hasattachment);
        $this->assertSame('data:image/png;base64,AAAA', $exportedimage->attachment);
        $this->assertSame(get_string('aufgabenbot_attachment_label_image', 'local_ai_task_guide'), $exportedimage->attachmentlabel);

        $this->assertTrue($exportedpdf->hasattachment);
        $this->assertSame('data:image/png;base64,BBBB', $exportedpdf->attachment);
        $this->assertSame(get_string('aufgabenbot_attachment_label_pdf', 'local_ai_task_guide'), $exportedpdf->attachmentlabel);
    }

    /**
     * Without any Schuelerchats, the widget exports the empty-state label rather
     * than an empty list — the template needs an explicit flag to show it.
     */
    public function test_exports_empty_state_when_no_groups_exist(): void {
        global $PAGE;

        $widget = new teacherview_chats([]);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasgroups);
        $this->assertSame([], $data->groups);
        $this->assertSame(get_string('teacherview_chats_empty', 'local_ai_task_guide'), $data->emptylabel);
    }
}
