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

use context_module;
use context_system;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\local\schuelerchat_overview;
use local_ai_task_guide\message;
use moodle_url;
use stdClass;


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
        $widget = new dashboard_chats([], null, $baseurl, context_system::instance());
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
        $widget = new dashboard_chats([$group], null, $baseurl, context_system::instance());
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
        $widget = new dashboard_chats([$first, $second], null, $baseurl, context_system::instance());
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
        $widget = new dashboard_chats([$first, $second], 2, $baseurl, context_system::instance());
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
        $widget = new dashboard_chats([$first, $second], 2, $baseurl, context_system::instance());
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

        // Attachments are read from the Anhangablage filepool (single read path,
        // Issue #115), so this detail-view test seeds real persisted messages with
        // stored files instead of fake in-memory ones.
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $activity->cmid;
        $context = context_module::instance($cmid);
        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => 1]);
        $conversation->create();

        $imagemessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Hier mein Foto',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $imagemessage->create();
        anhangablage::store('data:image/png;base64,AAAA', $context, (int) $imagemessage->get('id'));

        $pdfmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Hier meine Datei',
            'attachmenttype' => message::ATTACHMENTTYPE_PDF,
        ]);
        $pdfmessage->create();
        anhangablage::store('data:image/png;base64,BBBB', $context, (int) $pdfmessage->get('id'));

        $group = $this->fake_group(1, 'Lea Lehrer', [$imagemessage, $pdfmessage], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], 1, $baseurl, $context);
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
        $widget = new dashboard_chats([$group], 999, $baseurl, context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasselection);
        $this->assertNull($data->selectedgroup);
    }

    /**
     * The widget exports exactly three sort controls, in a fixed order
     * (firstname, lastname, lastactivity), each labelled and carrying a link
     * that sets `sortby`/`sortdir` (Issue #56 acceptance criterion: "Drei
     * Sortier-Steuerelemente: Vorname, Nachname, letzte Aktivität").
     */
    public function test_exports_three_sortcontrols_in_fixed_order(): void {
        global $PAGE;

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats(
            [],
            null,
            $baseurl,
            context_system::instance(),
            schuelerchat_overview::SORTBY_LASTACTIVITY,
            schuelerchat_overview::SORTDIR_DESC
        );
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertCount(3, $data->sortcontrols);
        $this->assertSame(
            [
                get_string('dashboard_chats_sortby_firstname', 'local_ai_task_guide'),
                get_string('dashboard_chats_sortby_lastname', 'local_ai_task_guide'),
                get_string('dashboard_chats_sortby_lastactivity', 'local_ai_task_guide'),
            ],
            array_map(fn($control) => $control->label, $data->sortcontrols)
        );
        foreach ($data->sortcontrols as $control) {
            $this->assertStringContainsString('sortby=', $control->url);
            $this->assertStringContainsString('sortdir=', $control->url);
        }
    }

    /**
     * Exactly one sort control is flagged active — the one matching the
     * currently active sort key — so the template can highlight it (Issue #56
     * acceptance criterion: "Aktiver Sortierschlüssel ... visuell erkennbar").
     */
    public function test_exactly_one_sortcontrol_is_flagged_active(): void {
        global $PAGE;

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats(
            [],
            null,
            $baseurl,
            context_system::instance(),
            schuelerchat_overview::SORTBY_LASTNAME,
            schuelerchat_overview::SORTDIR_ASC
        );
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $active = array_values(array_filter($data->sortcontrols, fn($control) => $control->isactive));
        $this->assertCount(1, $active);
        $this->assertSame(get_string('dashboard_chats_sortby_lastname', 'local_ai_task_guide'), $active[0]->label);
        $this->assertTrue($active[0]->isascending);
    }

    /**
     * Clicking the link of the already-active sort key must reverse the
     * current direction (Issue #56 acceptance criterion: "Klick auf aktiven
     * Schlüssel dreht die Sortierrichtung um").
     */
    public function test_active_sortcontrol_link_reverses_current_direction(): void {
        global $PAGE;

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats(
            [],
            null,
            $baseurl,
            context_system::instance(),
            schuelerchat_overview::SORTBY_LASTACTIVITY,
            schuelerchat_overview::SORTDIR_DESC
        );
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $active = array_values(array_filter($data->sortcontrols, fn($control) => $control->isactive))[0];

        $this->assertStringContainsString('sortby=' . schuelerchat_overview::SORTBY_LASTACTIVITY, $active->url);
        $this->assertStringContainsString('sortdir=' . schuelerchat_overview::SORTDIR_ASC, $active->url);
    }

    /**
     * Clicking the link of a sort key that is not currently active must
     * switch to it using its sensible default direction (Issue #56 acceptance
     * criterion: "Klick auf anderen Schlüssel wechselt den Schlüssel mit
     * sinnvoller Default-Richtung") — alphabetical asc for names, most-recent-
     * first desc for last activity.
     *
     * @dataProvider inactive_sortcontrol_default_direction_provider
     * @param string $activesortby The currently active sort key.
     * @param string $targetlabelstring The language string of the inactive control to inspect.
     * @param string $expecteddefaultdir The expected default direction in that control's link.
     */
    public function test_inactive_sortcontrol_link_switches_with_default_direction(
        string $activesortby,
        string $targetlabelstring,
        string $expecteddefaultdir
    ): void {
        global $PAGE;

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        // Direction is irrelevant to this scenario, but must be set to something.
        $widget = new dashboard_chats(
            [],
            null,
            $baseurl,
            context_system::instance(),
            $activesortby,
            schuelerchat_overview::SORTDIR_DESC
        );
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $targetlabel = get_string($targetlabelstring, 'local_ai_task_guide');
        $target = current(array_filter($data->sortcontrols, fn($control) => $control->label === $targetlabel));

        $this->assertFalse($target->isactive);
        $this->assertStringContainsString('sortdir=' . $expecteddefaultdir, $target->url);
    }

    /**
     * Data provider for {@see test_inactive_sortcontrol_link_switches_with_default_direction()}.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function inactive_sortcontrol_default_direction_provider(): array {
        return [
            'switching to firstname defaults to asc' => [
                schuelerchat_overview::SORTBY_LASTACTIVITY, 'dashboard_chats_sortby_firstname', schuelerchat_overview::SORTDIR_ASC,
            ],
            'switching to lastname defaults to asc' => [
                schuelerchat_overview::SORTBY_LASTACTIVITY, 'dashboard_chats_sortby_lastname', schuelerchat_overview::SORTDIR_ASC,
            ],
            'switching to lastactivity defaults to desc' => [
                schuelerchat_overview::SORTBY_FIRSTNAME, 'dashboard_chats_sortby_lastactivity', schuelerchat_overview::SORTDIR_DESC,
            ],
        ];
    }

    /**
     * Bot messages are exported pre-formatted through
     * {@see message::format_for_display()} — the same formatting path as the
     * Aufgabenchat widget — so the dashboard shows styled text instead of raw
     * Markdown/HTML (Issue #136). Student messages stay raw text: the template
     * escapes them on output.
     */
    public function test_bot_message_exported_as_formatted_html_while_student_message_stays_raw(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = context_module::instance((int) $activity->cmid);

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_BOT, 'Das ist **fett**.'),
            $this->fake_message(message::SENDER_STUDENT, 'Frage mit <script>alert(1)</script>'),
        ], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], null, $baseurl, $context);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        [$bot, $student] = $data->selectedgroup->messages;

        $this->assertTrue($bot->isbot);
        $this->assertStringContainsString('<strong>fett</strong>', $bot->formattedtext);
        $this->assertStringNotContainsString('**fett**', $bot->formattedtext);

        $this->assertFalse($student->isbot);
        $this->assertSame('Frage mit <script>alert(1)</script>', $student->text);
    }

    /**
     * An orphaned student message — no bot reply follows it — carries the
     * localized "KI-Antwort ausgeblieben" note in the detail export, derived
     * on read; answered student messages and bot messages carry none (issue #169).
     */
    public function test_orphaned_student_message_exports_the_orphaned_note(): void {
        global $PAGE;

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_STUDENT, 'Frage 1'),
            $this->fake_message(message::SENDER_BOT, 'Antwort'),
            $this->fake_message(message::SENDER_STUDENT, 'Frage 2 ohne Antwort'),
        ], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], null, $baseurl, context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        [$answered, $bot, $orphaned] = $data->selectedgroup->messages;

        $this->assertFalse(isset($answered->orphanednote));
        $this->assertFalse(isset($bot->orphanednote));
        $this->assertSame(
            get_string('aufgabenbot_orphanednote', 'local_ai_task_guide'),
            $orphaned->orphanednote
        );
    }

    /**
     * A fully answered chat exports no orphaned note at all (issue #169):
     * answered student messages stay clean.
     */
    public function test_answered_chat_exports_no_orphaned_note(): void {
        global $PAGE;

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_STUDENT, 'Frage 1'),
            $this->fake_message(message::SENDER_BOT, 'Antwort'),
        ], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $widget = new dashboard_chats([$group], null, $baseurl, context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        foreach ($data->selectedgroup->messages as $exported) {
            $this->assertFalse(isset($exported->orphanednote));
        }
    }

    /**
     * Rendered dashboard HTML (issue #169): the orphaned note appears exactly
     * once — at the orphaned student message — and never at an answered one.
     */
    public function test_rendered_html_shows_the_orphaned_note_only_for_orphaned_student_messages(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = context_module::instance((int) $activity->cmid);

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_STUDENT, 'Beantwortete Frage'),
            $this->fake_message(message::SENDER_BOT, 'Antwort'),
            $this->fake_message(message::SENDER_STUDENT, 'Verwaiste Frage'),
        ], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_teacher_chats(
            [$group],
            null,
            $baseurl,
            $context,
            schuelerchat_overview::SORTBY_LASTACTIVITY,
            schuelerchat_overview::SORTDIR_DESC
        );

        $note = get_string('aufgabenbot_orphanednote', 'local_ai_task_guide');
        $this->assertSame(1, substr_count($html, $note));
        $this->assertStringContainsString('dashboard-chats-message-orphanednote', $html);
    }

    /**
     * Rendered dashboard HTML (Issue #136): bot messages appear as unescaped,
     * filter-formatted HTML with the MathJax container class (same pattern as
     * the Aufgabenchat widget projection), while student messages stay escaped.
     */
    public function test_rendered_html_unescapes_bot_html_and_escapes_student_text(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = context_module::instance((int) $activity->cmid);

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_BOT, 'Das ist **fett** mit \\( x^2 \\).'),
            $this->fake_message(message::SENDER_STUDENT, 'Frage mit <script>alert(1)</script>'),
        ], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_teacher_chats(
            [$group],
            null,
            $baseurl,
            $context,
            schuelerchat_overview::SORTBY_LASTACTIVITY,
            schuelerchat_overview::SORTDIR_DESC
        );

        // Bot message: formatted HTML rendered unescaped, LaTeX survived masking, MathJax class present.
        $this->assertStringContainsString('<strong>fett</strong>', $html);
        $this->assertStringNotContainsString('**fett**', $html);
        $this->assertStringContainsString('\\( x^2 \\)', $html);
        $this->assertStringContainsString('filter_mathjaxloader_equation', $html);

        // Student message: raw text escaped on output.
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    /**
     * The rendered dashboard schedules MathJax typesetting (Issue #136): bot
     * messages carry the `filter_mathjaxloader_equation` container class, but
     * `format_for_display()` runs with `'filter' => false`, so the MathJax PHP
     * filter never sees the equations and never schedules its own typeset call.
     * The renderer issues the same `filter_mathjaxloader/loader` typeset call
     * the filter itself would (filter/mathjaxloader text_filter.php).
     */
    public function test_rendering_schedules_mathjax_typeset_for_server_rendered_bot_messages(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = context_module::instance((int) $activity->cmid);

        $group = $this->fake_group(7, 'Anna Beispiel', [
            $this->fake_message(message::SENDER_BOT, 'Formel \\( x^2 \\).'),
        ], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => 5]);
        $PAGE->get_renderer('local_ai_task_guide')->render_teacher_chats(
            [$group],
            null,
            $baseurl,
            $context,
            schuelerchat_overview::SORTBY_LASTACTIVITY,
            schuelerchat_overview::SORTDIR_DESC
        );

        $this->assertStringContainsString('filter_mathjaxloader/loader', $PAGE->requires->get_end_code());
        $this->assertStringContainsString('typeset', $PAGE->requires->get_end_code());
    }

    /**
     * Student selection links must preserve the active `sortby`/`sortdir` from
     * `$baseurl` (Issue #56 acceptance criterion: "Gewählte Sortierung ... bleibt
     * nach Schüler-Auswahl ... erhalten") — the widget itself never strips
     * parameters already present on `$baseurl`.
     */
    public function test_sidebar_selecturl_preserves_sort_params_carried_in_baseurl(): void {
        global $PAGE;

        $group = $this->fake_group(7, 'Anna Beispiel', [$this->fake_message(message::SENDER_STUDENT, 'Frage')], 100);

        $baseurl = new moodle_url('/local/ai_task_guide/dashboard.php', [
            'cmid' => 5,
            'sortby' => schuelerchat_overview::SORTBY_FIRSTNAME,
            'sortdir' => schuelerchat_overview::SORTDIR_ASC,
        ]);
        $widget = new dashboard_chats(
            [$group],
            null,
            $baseurl,
            context_system::instance(),
            schuelerchat_overview::SORTBY_FIRSTNAME,
            schuelerchat_overview::SORTDIR_ASC
        );
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertStringContainsString('sortby=' . schuelerchat_overview::SORTBY_FIRSTNAME, $data->students[0]->selecturl);
        $this->assertStringContainsString('sortdir=' . schuelerchat_overview::SORTDIR_ASC, $data->students[0]->selecturl);
    }
}
