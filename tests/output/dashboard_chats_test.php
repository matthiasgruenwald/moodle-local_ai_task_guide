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
 * Unit tests for the Aufgabenchatbot-Dashboard's "Schülerchats" widget exported template data.
 *
 * Issue #6 covered "Schuelerchats gruppiert nach Schueler inkl. aller
 * Nachrichtentypen" rendered all-at-once. Issue #55 replaces that with a
 * master-detail sidebar: a per-student list carrying first/last name, last
 * activity timestamp and sent-message count, plus exactly one student's chat
 * in the detail area, selected via a `studentid` URL parameter (no AMD-JS,
 * see ADR 0011).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\message;
use moodle_url;
use stdClass;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see dashboard_chats}.
 *
 * @covers \local_ai_task_guide\output\dashboard_chats
 */
final class dashboard_chats_test extends \advanced_testcase {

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
     * @param int $userid A fake user id (must be unique within a test to build distinct selection URLs).
     * @param string $fullname A fake student full name.
     * @param message[] $messages
     * @param int $lastactivity
     * @return stdClass `{user, conversation, messages, lastactivity, studentmessagecount}`
     */
    private function fake_group(int $userid, string $fullname, array $messages, int $lastactivity = 0): stdClass {
        $user = new stdClass();
        $user->id = $userid;
        $user->firstname = explode(' ', $fullname)[0];
        $user->lastname = explode(' ', $fullname)[1] ?? '';
        $user->firstnamephonetic = '';
        $user->lastnamephonetic = '';
        $user->middlename = '';
        $user->alternatename = '';

        $studentmessagecount = count(array_filter($messages, fn(message $m) => $m->get('sender') === message::SENDER_STUDENT));

        return (object) [
            'user' => $user,
            'conversation' => null,
            'messages' => $messages,
            'lastactivity' => $lastactivity,
            'studentmessagecount' => $studentmessagecount,
        ];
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
     * Without any Schuelerchats, the widget exports the empty-state label rather
     * than an empty list — the template needs an explicit flag to show it.
     */
    public function test_exports_empty_state_when_no_groups_exist(): void {
        global $PAGE;

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([], null, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasgroups);
        $this->assertSame([], $data->students);
        $this->assertSame(get_string('dashboard_chats_empty', 'local_ai_task_guide'), $data->emptylabel);
        $this->assertFalse($data->hasselection);
    }

    /**
     * Each sidebar entry carries first name, last name, last activity timestamp
     * and the count of messages the student themselves sent (Issue #55 acceptance
     * criterion) plus a per-student selection URL setting `studentid`.
     */
    public function test_sidebar_entry_carries_name_lastactivity_and_studentmessagecount(): void {
        global $PAGE;

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_STUDENT, 'Frage 1'),
            $this->fake_message(message::SENDER_BOT, 'Antwort'),
            $this->fake_message(message::SENDER_STUDENT, 'Frage 2'),
        ], 123456789);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], null, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertCount(1, $data->students);
        $entry = $data->students[0];

        $this->assertSame('Anna', $entry->firstname);
        $this->assertSame('Beispiel', $entry->lastname);
        $this->assertSame(2, $entry->studentmessagecount);
        $this->assertSame(userdate(123456789), $entry->lastactivity);
        $this->assertStringContainsString('studentid=7', $entry->selecturl);
        $this->assertStringContainsString('cmid=5', $entry->selecturl);
    }

    /**
     * With no `studentid` given, the topmost student of the (caller-supplied,
     * already lastactivity-descending sorted) group list is auto-selected —
     * server-side, since there is no AMD-JS to do this client-side (ADR 0011).
     */
    public function test_auto_selects_topmost_student_when_no_studentid_given(): void {
        global $PAGE;

        $first = $this->fake_group(1, 'Anna Arnold', [$this->fake_message(message::SENDER_STUDENT, 'Frage von Anna')], 200);
        $second = $this->fake_group(2, 'Bob Bauer', [$this->fake_message(message::SENDER_STUDENT, 'Frage von Bob')], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$first, $second], null, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hasselection);
        $this->assertFalse($data->studentidexplicit);
        $this->assertSame('Anna Arnold', $data->selectedgroup->studentname);
        $this->assertCount(1, $data->selectedgroup->messages);
    }

    /**
     * An explicit `studentid` shows exactly that student's chat — not the
     * topmost one — and the detail area carries a back-to-list URL without
     * `studentid` (Issue #55 acceptance criterion: "Zurück-Button führt zur
     * Liste zurück").
     */
    public function test_explicit_studentid_selects_that_students_chat_only(): void {
        global $PAGE;

        $first = $this->fake_group(1, 'Anna Arnold', [$this->fake_message(message::SENDER_STUDENT, 'Frage von Anna')], 200);
        $second = $this->fake_group(2, 'Bob Bauer', [$this->fake_message(message::SENDER_STUDENT, 'Frage von Bob')], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$first, $second], 2, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hasselection);
        $this->assertTrue($data->studentidexplicit);
        $this->assertSame('Bob Bauer', $data->selectedgroup->studentname);
        $this->assertStringContainsString('Frage von Bob', $data->selectedgroup->messages[0]->text);
        $this->assertStringNotContainsString('studentid', $data->selectedgroup->backurl);
        $this->assertStringContainsString('cmid=5', $data->selectedgroup->backurl);
    }

    /**
     * Sidebar entries flag which one is currently selected, so the template can
     * highlight it.
     */
    public function test_sidebar_entry_flags_the_selected_student(): void {
        global $PAGE;

        $first = $this->fake_group(1, 'Anna Arnold', [$this->fake_message(message::SENDER_STUDENT, 'Frage von Anna')], 200);
        $second = $this->fake_group(2, 'Bob Bauer', [$this->fake_message(message::SENDER_STUDENT, 'Frage von Bob')], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$first, $second], 2, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->students[0]->isselected);
        $this->assertTrue($data->students[1]->isselected);
    }

    /**
     * Image and PDF-as-image attachments are still exported with their full data
     * URI and a kind-specific label inside the selected student's messages —
     * "alle Nachrichtentypen" continues to apply to the detail view.
     */
    public function test_selected_group_exports_attachments_with_data_uri_and_type_specific_label(): void {
        global $PAGE;

        $imagemessage = $this->fake_message(
            message::SENDER_STUDENT, 'Hier mein Foto', 'data:image/png;base64,AAAA', message::ATTACHMENTTYPE_IMAGE
        );
        $pdfmessage = $this->fake_message(
            message::SENDER_STUDENT, 'Hier meine Datei', 'data:image/png;base64,BBBB', message::ATTACHMENTTYPE_PDF
        );
        $group = $this->fake_group(1, 'Lea Lehrer', [$imagemessage, $pdfmessage], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], 1, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        [$exportedimage, $exportedpdf] = $data->selectedgroup->messages;

        $this->assertTrue($exportedimage->hasattachment);
        $this->assertSame('data:image/png;base64,AAAA', $exportedimage->attachment);
        $this->assertSame(get_string('aufgabenbot_attachment_label_image', 'local_ai_task_guide'), $exportedimage->attachmentlabel);

        $this->assertTrue($exportedpdf->hasattachment);
        $this->assertSame('data:image/png;base64,BBBB', $exportedpdf->attachment);
        $this->assertSame(get_string('aufgabenbot_attachment_label_pdf', 'local_ai_task_guide'), $exportedpdf->attachmentlabel);
    }

    /**
     * An unknown `studentid` (e.g. stale URL after the student was removed)
     * falls back to no selection rather than erroring — defense in depth.
     */
    public function test_unknown_studentid_results_in_no_selection(): void {
        global $PAGE;

        $group = $this->fake_group(1, 'Anna Arnold', [$this->fake_message(message::SENDER_STUDENT, 'Frage')], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], 999, $baseurl);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasselection);
        $this->assertNull($data->selectedgroup);
    }
}
