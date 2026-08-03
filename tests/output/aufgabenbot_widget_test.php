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
 * Unit tests for the Aufgabenbot widget's exported template data.
 *
 * Covers acceptance criterion "Bot zeigt eigenes Avatar/Icon, Titel und
 * Hinweiszeile aus dem Aufgabenprofil; visuell unterscheidbar von block_ai_chat"
 * from issue #3.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use context_module;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\local\avatar_library;
use local_ai_task_guide\message;


/**
 * Tests for {@see aufgabenbot_widget}.
 *
 * @covers \local_ai_task_guide\output\aufgabenbot_widget
 */
final class aufgabenbot_widget_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * The widget surfaces the profile's own title, opener and icon — its own visual identity,
     * distinguishable from block_ai_chat (PRD user story 12).
     */
    public function test_widget_exports_profiles_own_identity(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'title' => 'Mathe-Coach',
            'opener' => 'Frag mich, wenn du nicht weiterkommst!',
            'icon' => 'robot',
        ]);

        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame($cmid, $data->cmid);
        $this->assertSame('Mathe-Coach', $data->title);
        $this->assertSame('Frag mich, wenn du nicht weiterkommst!', $data->hint);
        $this->assertSame('robot', $data->icon);
    }

    /**
     * An invalid or removed profile value is rendered with the built-in fallback URL.
     */
    public function test_widget_exports_resolved_fallback_avatar_url(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'icon' => 'slot1',
        ]);

        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(avatar_library::FALLBACK_1, avatar_library::resolve('slot1'));
        $this->assertStringContainsString('fallback1', $data->iconurl);
    }

    /**
     * When the teacher left title/opener empty (both optional even when active), the widget
     * falls back to plugin defaults instead of showing a blank Aufgabenbot.
     */
    public function test_widget_falls_back_to_plugin_defaults_when_profile_fields_are_empty(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
        ]);

        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide'), $data->title);
        $this->assertSame(get_string('aufgabenbot_defaulthint', 'local_ai_task_guide'), $data->hint);
        $this->assertNull($data->icon);
    }

    /**
     * Only an editing teacher sees the context-length control; the default is 8.
     */
    public function test_widget_exports_context_controls_only_for_editing_teachers(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid, 'prompt' => 'Hilf.']);
        $widget = new aufgabenbot_widget((int) $page->cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->canmanagecontext);
        $this->assertSame(8, $data->contextlength);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot((int) $page->cmid, $profile);
        $this->assertStringContainsString('data-region="aufgabenbot-context-length"', $html);
        $this->assertStringContainsString('value="8"', $html);
    }

    /**
     * Students do not see teacher controls, while unavailable chat management actions explain
     * that they will be added later.
     */
    public function test_widget_hides_context_control_and_disables_chat_management_for_students(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid, 'prompt' => 'Hilf.']);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot((int) $page->cmid, $profile);

        $this->assertStringNotContainsString('data-region="aufgabenbot-context-length"', $html);
        $this->assertStringContainsString(get_string('aufgabenbot_newchat', 'local_ai_task_guide'), $html);
        $this->assertStringContainsString(get_string('aufgabenbot_history', 'local_ai_task_guide'), $html);
        $this->assertStringContainsString('disabled aria-disabled="true"', $html);
    }

    /**
     * An unlocked Aufgabenbot exports `locked = false` and no overlay text — the
     * default case, chat fully usable (issue #7).
     */
    public function test_widget_exports_unlocked_state_by_default(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);

        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->locked);
    }

    /**
     * During the Plenumsphase, the widget exports `locked = true` plus the overlay
     * texts — "Chat-Oberfläche vollständig verdeckt, wie in moo-gpt" (issue #7
     * acceptance criteria): the template needs this to cover the whole panel,
     * including any messages already rendered into it during this session.
     */
    public function test_widget_exports_locked_state_with_overlay_texts(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $profile->save();
        $profile->activate();
        $profile->lock();

        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->locked);
        $this->assertSame(get_string('aufgabenbot_locked_title', 'local_ai_task_guide'), $data->lockedtitle);
        $this->assertSame(get_string('aufgabenbot_locked_message', 'local_ai_task_guide'), $data->lockedmessage);
    }

    /**
     * Launcher contract since the #92 fix (9c5d7cf): the avatar replaces the visible
     * Bot-Titel. The launcher button carries its accessible name via aria-label/title
     * (opentitle) and keeps the avatar icon for both icon variants; the old visible
     * title element of issue #29 no longer exists (owner decision on issue #137).
     *
     * @dataProvider icon_provider
     * @param string $icon
     */
    public function test_launcher_carries_accessible_name_and_avatar_instead_of_visible_title(string $icon): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'title' => 'Mathe-Coach',
            'icon' => $icon,
        ]);

        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);

        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);

        $this->assertSame(1, preg_match('/<button[^>]*class="aufgabenbot-launcher"[^>]*>.*?<\/button>/s', $html, $matches));
        $launcher = $matches[0];

        $opentitle = get_string('aufgabenbot_opentitle', 'local_ai_task_guide');
        $this->assertStringContainsString('aria-label="' . $opentitle . '"', $launcher);
        $this->assertStringContainsString('title="' . $opentitle . '"', $launcher);
        $this->assertStringContainsString('aufgabenbot-icon', $launcher);
        // The issue #29 visible title element was deliberately retired by the #92 fix.
        $this->assertStringNotContainsString('aufgabenbot-launcher-title', $html);
    }

    /**
     * Data provider with and without a configured avatar/icon.
     *
     * @return array
     */
    public static function icon_provider(): array {
        return [
            'ohne Avatar (Platzhalter-Icon)' => [''],
            'mit Avatar' => ['robot'],
        ];
    }

    /**
     * Existing messages for the current student are exported so a page reload keeps
     * the conversation visible instead of starting with an empty chat panel.
     */
    public function test_widget_exports_current_students_existing_conversation_messages(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Meine erste Frage.',
        ]))->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Meine erste Antwort.',
        ]))->create();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertCount(2, $data->messages);
        $this->assertSame('student', $data->messages[0]->sender);
        $this->assertSame('Meine erste Frage.', $data->messages[0]->message);
        $this->assertSame('bot', $data->messages[1]->sender);
        // Bot messages are exported as formatted display HTML (issue #97 Markdown-Rendering),
        // the student message stays raw text for the projection to escape.
        $this->assertStringContainsString('Meine erste Antwort.', $data->messages[1]->message);
        $this->assertStringContainsString('<p>', $data->messages[1]->message);
    }

    /**
     * Every rendered message has a copy action and the header exposes only the four view modes.
     */
    public function test_widget_renders_copy_actions_and_four_view_modes_without_chat_management(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Frage',
        ]))->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Antwort',
        ]))->create();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei der Aufgabe.']);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        $this->assertSame(2, substr_count($html, 'data-action="copytoclipboard"'));
        foreach (['window', 'openfull', 'dockright', 'dockleft'] as $mode) {
            $this->assertStringContainsString('data-view-mode="' . $mode . '"', $html);
        }
        $this->assertStringNotContainsString('newconversation', $html);
        $this->assertStringNotContainsString('deleteconversation', $html);
    }

    /**
     * Persisted messages — including a student attachment — are rendered into the
     * actual Aufgabenbot HTML in the correct chronological order after a reload,
     * not just present in the exported template data (issue #31).
     */
    public function test_widget_renders_existing_conversation_with_attachment_in_order(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        $photomessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Hier mein Foto.',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $photomessage->create();
        anhangablage::store('data:image/png;base64,iVBORw0KGgo=', context_module::instance($cmid), (int) $photomessage->get('id'));
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Danke fuer das Bild.',
        ]))->create();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        $html = $renderer->render_aufgabenbot($cmid, $profile);

        $studentpos = strpos($html, 'Hier mein Foto.');
        $attachmentpos = strpos($html, 'src="data:image/png;base64,iVBORw0KGgo="');
        $botpos = strpos($html, 'Danke fuer das Bild.');

        $this->assertNotFalse($studentpos);
        $this->assertNotFalse($attachmentpos);
        $this->assertNotFalse($botpos);
        $this->assertTrue($attachmentpos < $botpos);
        $this->assertTrue($studentpos < $botpos);
    }

    /**
     * Bot replies arrive as HTML from the AI tool and must be rendered as such —
     * otherwise tags like `<p>` show up as visible raw text (issue #21, HITL
     * 12.06 finding "Textdarstellung vom Bot ist anscheinend noch reiner Text").
     * Student messages are user input and stay HTML-escaped (XSS protection).
     */
    public function test_widget_renders_bot_messages_as_html_and_escapes_student_messages(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => '<b>Hallo</b>',
        ]))->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => '<p>Antwort</p>',
        ]))->create();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);

        $this->assertStringContainsString('<p>Antwort</p>', $html);
        $this->assertStringContainsString('&lt;b&gt;Hallo&lt;/b&gt;', $html);
    }

    /**
     * Rendered Aufgabenbot HTML uses a Bootstrap 5 modal hierarchy and no longer uses
     * the old Card-panel chat surface (Issue #82/#83).
     *
     * Browser smoke verification required for window/fullscreen/dockright/dockleft:
     * open each mode, confirm header and footer remain visible, only message area scrolls,
     * dock modes start below Moodle navbar (56px), opposite dock direction offered in menu.
     */
    public function test_widget_rendered_html_uses_bs5_modal_hierarchy(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei der Aufgabe.']);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        $this->assertStringContainsString('modal-dialog', $html);
        $this->assertStringContainsString('modal-content', $html);
        $this->assertStringContainsString('modal-header', $html);
        $this->assertStringContainsString('modal-body', $html);
        $this->assertStringContainsString('modal-footer', $html);
        $this->assertStringNotContainsString('card-header', $html);
        $this->assertStringNotContainsString('card-body', $html);
        $this->assertStringNotContainsString('card-footer', $html);
    }

    /**
     * Rendered Aufgabenbot HTML must not contain Bootstrap 4-only data-toggle attributes.
     */
    public function test_widget_rendered_html_has_no_bootstrap4_attributes(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei der Aufgabe.']);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        $this->assertStringNotContainsString('data-toggle=', $html);
    }

    /**
     * The modal header must contain the avatar icon (issue #78: avatar oben links
     * im Chatfenster-Header, alle Modi).
     */
    public function test_widget_rendered_html_contains_header_avatar_icon(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei der Aufgabe.']);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        $this->assertStringContainsString('aufgabenbot-header-icon', $html);
        $headerpos = strpos($html, 'aufgabenbot-header');
        $iconpos = strpos($html, 'aufgabenbot-header-icon');
        $this->assertGreaterThan($headerpos, $iconpos);
    }

    /**
     * Bot messages are passed through Moodle's text filters, including MathJax.
     */
    public function test_widget_formats_bot_math_with_moodle_filters(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Formel \\( f(x) = ax^2 + bx + c \\)',
        ]))->create();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);

        // The formula must survive formatting; the filter_mathjaxloader_equation class
        // lives on the message projection template's bot container (block_ai_chat-aligned
        // MathJax pattern), not in the formatted message itself.
        $this->assertStringContainsString('\\( f(x) = ax^2 + bx + c \\)', $data->messages[0]->message);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);
        $this->assertStringContainsString('filter_mathjaxloader_equation', $html);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Upload-Modus "off": the widget hides the upload button, the hidden file input
     * and the attachment-preview region entirely (issue #104 acceptance criterion:
     * "The active Upload-Modus correctly controls the attachment affordance").
     */
    public function test_widget_hides_upload_affordance_when_uploadmode_is_off(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei der Aufgabe.',
            'uploadmode' => aufgabenprofil::UPLOADMODE_OFF,
        ]);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);

        $this->assertFalse($data->showupload);
        $this->assertStringNotContainsString('data-action="aufgabenbot-upload"', $html);
        $this->assertStringNotContainsString('data-region="aufgabenbot-upload-input"', $html);
        $this->assertStringNotContainsString('data-region="aufgabenbot-attachment-preview"', $html);
    }

    /**
     * Upload-Modus "images": the widget shows the upload button accepting only
     * images and marks PDF as not allowed (issue #104).
     */
    public function test_widget_shows_image_only_upload_affordance_when_uploadmode_is_images(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei der Aufgabe.',
            'uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES,
        ]);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);

        $this->assertTrue($data->showupload);
        $this->assertSame('image/*', $data->uploadaccept);
        $this->assertFalse($data->uploadallowspdf);
        $this->assertStringContainsString('data-action="aufgabenbot-upload"', $html);
        $this->assertStringContainsString('accept="image/*"', $html);
        $this->assertStringContainsString('data-allows-pdf="0"', $html);
        $this->assertStringContainsString('data-region="aufgabenbot-attachment-preview"', $html);
    }

    /**
     * Upload-Modus "files": the widget shows the upload button accepting images
     * and PDFs and marks PDF as allowed (issue #104).
     */
    public function test_widget_shows_image_and_pdf_upload_affordance_when_uploadmode_is_files(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei der Aufgabe.',
            'uploadmode' => aufgabenprofil::UPLOADMODE_FILES,
        ]);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);

        $this->assertTrue($data->showupload);
        $this->assertSame('image/*,application/pdf', $data->uploadaccept);
        $this->assertTrue($data->uploadallowspdf);
        $this->assertStringContainsString('data-action="aufgabenbot-upload"', $html);
        $this->assertStringContainsString('accept="image/*,application/pdf"', $html);
        $this->assertStringContainsString('data-allows-pdf="1"', $html);
    }

    /**
     * Create a student conversation with one student and one bot message for the given cmid.
     *
     * @param int $cmid The course module id.
     * @param int $userid The owning student user id.
     * @return conversation The created conversation.
     */
    private function create_conversation_with_messages(int $cmid, int $userid): conversation {
        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $userid]);
        $conversation->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie loese ich 2x + 3 = 7?',
        ]))->create();
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => '<p>Ziehe zuerst <strong>3</strong> ab.</p>',
        ]))->create();

        return $conversation;
    }

    /**
     * Extract the opening tag of the Plenumsphase lock overlay from rendered widget HTML.
     *
     * @param string $html The rendered Aufgabenbot HTML.
     * @return string The overlay's opening `<div ...>` tag.
     */
    private function extract_lock_overlay_tag(string $html): string {
        $this->assertSame(1, preg_match('/<div[^>]*data-region="aufgabenbot-lock-overlay"[^>]*>/', $html, $matches));

        return $matches[0];
    }

    /**
     * All four view modes stay usable with launcher, header and chat surface intact:
     * the rendered widget carries the launcher, the header identity, every view-mode
     * button and the chat surface (messages + form) together in one panel. The modes
     * differ only by a runtime body class, so one render proves the surface is present
     * and intact for window/openfull/dockright/dockleft alike (issue #105).
     */
    public function test_widget_view_modes_remain_usable_with_launcher_header_and_chat_surface(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'title' => 'Mathe-Coach',
        ]);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        // Launcher and header identity.
        $this->assertStringContainsString('data-action="aufgabenbot-toggle"', $html);
        $this->assertStringContainsString('aufgabenbot-header-icon', $html);
        $this->assertStringContainsString('Mathe-Coach', $html);

        // Every view mode is offered.
        foreach (['window', 'openfull', 'dockright', 'dockleft'] as $mode) {
            $this->assertStringContainsString('data-view-mode="' . $mode . '"', $html);
        }

        // Chat surface: messages and the input form, inside the one panel.
        $this->assertStringContainsString('data-region="aufgabenbot-panel"', $html);
        $this->assertStringContainsString('data-region="aufgabenbot-messages"', $html);
        $this->assertStringContainsString('Wie loese ich 2x + 3 = 7?', $html);
        $this->assertStringContainsString('data-region="aufgabenbot-form"', $html);
        $this->assertStringContainsString('data-region="aufgabenbot-input"', $html);
        $this->assertStringContainsString('data-action="aufgabenbot-send"', $html);
    }

    /**
     * View switching preserves the open Aufgabenchat: the chat surface is rendered
     * once inside the panel and the view modes are applied purely as body classes —
     * the reactive viewmode component only touches classList, the root data-view-mode
     * and the view buttons' hidden flag, never the messages region, so a mode change
     * cannot drop the open chat or its visible state (issue #105).
     */
    public function test_view_mode_switching_only_restyles_and_keeps_the_chat_surface(): void {
        global $CFG;

        $src = file_get_contents($CFG->dirroot . '/local/ai_task_guide/amd/src/components/viewmode.js');

        // View modes are body classes applied to document.body.
        $this->assertStringContainsString('document.body.classList.add(VIEW_MODE_BODY_CLASSES', $src);

        // The _updateViewMode path restyles only: classList + view-button hidden flag.
        $this->assertSame(1, preg_match('/_updateViewMode\(\{element\}\) \{(.*?)\n    \}/s', $src, $matches));
        $updatebody = $matches[1];
        $this->assertStringContainsString('classList', $updatebody);
        $this->assertStringNotContainsString('innerHTML', $updatebody);
        $this->assertStringNotContainsString('removeChild', $updatebody);
        $this->assertStringNotContainsString('replaceChildren', $updatebody);

        // The view-mode component never touches the message list.
        $this->assertDoesNotMatchRegularExpression('/messagesEl[^;\n]*(innerHTML\s*=|replaceChildren|removeChild)/', $src);
    }

    /**
     * During the Plenumsphase the rendered widget shows a visible lock overlay that
     * coexists with the messages and controls inside the panel — the overlay covers
     * the whole modal-content (position:absolute; inset:0) so existing messages and
     * the input are fully concealed in every view, not merely disabled (issue #105,
     * "kein Teil-Zugriff").
     */
    public function test_locked_widget_renders_visible_overlay_concealing_messages_and_controls(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $profile->save();
        $profile->activate();
        $profile->lock();

        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        // Panel carries the locked marker the AMD initial-state hook reads.
        $this->assertStringContainsString('data-locked="1"', $html);

        // Overlay is rendered and NOT hidden while locked.
        $overlaytag = $this->extract_lock_overlay_tag($html);
        $this->assertStringNotContainsString('hidden', $overlaytag);
        $this->assertStringContainsString(get_string('aufgabenbot_locked_title', 'local_ai_task_guide'), $html);

        // Messages and controls remain beneath the overlay, fully covered by it.
        $this->assertStringContainsString('Wie loese ich 2x + 3 = 7?', $html);
        $this->assertStringContainsString('data-region="aufgabenbot-form"', $html);
        $this->assertStringContainsString('data-action="aufgabenbot-send"', $html);
    }

    /**
     * Unlocking restores the usable chat without a page reload: the locked widget
     * keeps its messages and form in the DOM (only concealed by the overlay), and an
     * unlocked widget renders the same surface with the overlay hidden — so the AMD
     * poll flipping data-locked and the overlay's hidden attribute is enough to bring
     * history and input back, no reload required (issue #105).
     */
    public function test_unlock_restores_chat_without_reload_because_messages_stay_in_dom(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        // Locked: messages persist in the DOM beneath a visible overlay.
        $lockedprofile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $lockedprofile->save();
        $lockedprofile->activate();
        $lockedprofile->lock();
        $lockedhtml = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $lockedprofile);
        $this->assertStringContainsString('data-locked="1"', $lockedhtml);
        $this->assertStringContainsString('Wie loese ich 2x + 3 = 7?', $lockedhtml);
        $this->assertStringNotContainsString('hidden', $this->extract_lock_overlay_tag($lockedhtml));

        // Unlocked: identical surface, overlay now hidden, panel marked unlocked.
        $unlockedprofile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $unlockedhtml = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $unlockedprofile);
        $this->assertStringContainsString('data-locked="0"', $unlockedhtml);
        $this->assertStringContainsString('Wie loese ich 2x + 3 = 7?', $unlockedhtml);
        $this->assertStringContainsString('hidden', $this->extract_lock_overlay_tag($unlockedhtml));
    }

    /**
     * A message carrying an attachment still exposes the copy action — copy control
     * and attachments coexist in the rendered widget (issue #104 acceptance
     * criterion: "Copy control remains correct alongside attachments").
     */
    public function test_widget_renders_copy_action_alongside_attachment(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        $photomessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Hier mein Foto.',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $photomessage->create();
        anhangablage::store('data:image/png;base64,iVBORw0KGgo=', context_module::instance($cmid), (int) $photomessage->get('id'));

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei der Aufgabe.']);
        $html = $PAGE->get_renderer('local_ai_task_guide')->render_aufgabenbot($cmid, $profile);

        $this->assertStringContainsString('src="data:image/png;base64,iVBORw0KGgo="', $html);
        $this->assertStringContainsString('data-action="copytoclipboard"', $html);
    }
}
