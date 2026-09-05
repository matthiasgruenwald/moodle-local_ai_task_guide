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
 * Contract tests for the chat-component detachment (issue #166, spec #157):
 * the attachment affordances and the context-length setting are lifted out of
 * the chat component into their own components, the panel-body-class update
 * has exactly one implementation (view-mode switch and panel open/close
 * delegate to it) and the upload module's exports are narrowed to the
 * pipeline entry point. The upload-error mechanism itself (typed errors,
 * central display, localized mapping) stays untouched.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources — the AMD modules
 * themselves are exercised in the browser (Playwright seam: upload, preview,
 * remove, paste, view-mode switch, panel open/close), their "exactly one
 * place" property is asserted here (analogous to the structural single-source
 * tests of issues #142/#143/#144/#145/#146/#147/#152/#153/#161).
 *
 * @coversNothing
 */
final class amd_chat_component_test extends \basic_testcase {
    /**
     * Attachment-affordance markers the attachment component owns exclusively:
     * the attachment state watcher, the upload/clear dispatches, the paste/drop
     * acceptance, the localized label mapping and the preview rendering.
     */
    private const ATTACHMENT_MARKERS = [
        "'attachment:updated'",
        "dispatch('uploadAttachment'",
        "dispatch('clearAttachment'",
        "addEventListener(this.element, 'paste'",
        "addEventListener(this.element, 'drop'",
        'ATTACHMENT_LABEL_STRINGKEYS',
        'this.selectors.ATTACHMENT_PREVIEW',
    ];

    /**
     * The markers that must be gone from the chat component once the
     * attachment and context-length responsibilities are detached.
     */
    private const DETACHED_FROM_CHAT = [
        'uploadAttachment',
        'clearAttachment',
        'ATTACHMENT_PREVIEW',
        'ATTACHMENT_THUMB',
        'ATTACHMENT_LABEL',
        'ATTACHMENT_REMOVE',
        'UPLOAD_BUTTON',
        'UPLOAD_INPUT',
        'CONTEXT_LENGTH',
        'setContextLength',
        'contextlength',
        "'attachment:updated'",
        "'paste'",
        "'drop'",
        'getString',
        'ATTACHMENT_TYPES',
    ];

    /**
     * The plugin root directory (the tests/ folder lives directly inside it).
     *
     * @return string the absolute path
     */
    private function plugin_root(): string {
        return dirname(__DIR__);
    }

    /**
     * All AMD source files of the plugin (top level and components/).
     *
     * @return string[] absolute paths
     */
    private function amd_source_files(): array {
        $files = array_merge(
            glob($this->plugin_root() . '/amd/src/*.js'),
            glob($this->plugin_root() . '/amd/src/components/*.js')
        );
        sort($files);
        return $files;
    }

    /**
     * Filter the source files whose content contains the given needle.
     *
     * @param string $needle The substring to look for.
     * @return string[] the matching file paths
     */
    private function files_containing(string $needle): array {
        $matches = [];
        foreach ($this->amd_source_files() as $file) {
            if (strpos(file_get_contents($file), $needle) !== false) {
                $matches[] = $file;
            }
        }
        return $matches;
    }

    /**
     * Extract a component method body via the non-greedy match up to the
     * method's closing brace (four-space indent).
     *
     * @param string $source The module source.
     * @param string $method The method name.
     * @return string the method body
     */
    private function method_body(string $source, string $method): string {
        $this->assertSame(
            1,
            preg_match('/' . $method . '\(\{element\}\) \{(.*?)\n    \}/s', $source, $matches),
            "The method {$method} must exist exactly once"
        );
        return $matches[1];
    }

    /**
     * The chat component contains only form, keyboard and auto-resize logic;
     * every attachment affordance and the context-length setting are gone
     * from it (issue #166).
     */
    public function test_the_chat_component_owns_only_form_keyboard_and_resize(): void {
        $chat = file_get_contents($this->plugin_root() . '/amd/src/components/chat.js');

        foreach (["'submit'", "'keydown'", "'input'", "dispatch('sendMessage'", 'sending:updated'] as $marker) {
            $this->assertStringContainsString($marker, $chat, "chat.js must keep the input-interaction marker '{$marker}'");
        }

        foreach (self::DETACHED_FROM_CHAT as $marker) {
            $this->assertStringNotContainsString($marker, $chat, "chat.js must no longer contain '{$marker}'");
        }
    }

    /**
     * The attachment component exists and owns the attachment affordances
     * exclusively: no other AMD source wires upload button/input, remove,
     * paste/drop or renders the attachment preview.
     */
    public function test_the_attachment_component_owns_the_attachment_affordances(): void {
        $attachment = $this->plugin_root() . '/amd/src/components/attachment.js';
        $this->assertFileExists($attachment);
        $source = file_get_contents($attachment);

        foreach (self::ATTACHMENT_MARKERS as $marker) {
            $this->assertStringContainsString($marker, $source, "attachment.js must contain '{$marker}'");
            $this->assertSame([$attachment], $this->files_containing($marker), "'{$marker}' must live only in attachment.js");
        }
    }

    /**
     * The context-length setting lives in its own component: it is the only
     * dispatcher of the setContextLength mutation and the only selector
     * consumer besides the constants module.
     */
    public function test_the_context_length_setting_lives_in_its_own_component(): void {
        $contextlength = $this->plugin_root() . '/amd/src/components/contextlength.js';
        $constants = $this->plugin_root() . '/amd/src/constants.js';
        $this->assertFileExists($contextlength);
        $source = file_get_contents($contextlength);

        $this->assertStringContainsString("dispatch('setContextLength'", $source);
        $this->assertStringContainsString('config.contextlength', $source);
        $this->assertSame([$contextlength], $this->files_containing("dispatch('setContextLength'"));
        $this->assertSame([$contextlength, $constants], $this->files_containing('CONTEXT_LENGTH'));
    }

    /**
     * The panel-body-class update has exactly one implementation: both the
     * view-mode watcher and the panelopen watcher delegate to the module-private
     * applyPanelBodyClasses, so view-mode switch and panel opening can never
     * drift (issue #166). Since issue #200 no other module needs the helper.
     */
    public function test_the_panel_body_class_update_has_exactly_one_implementation(): void {
        $viewmodepath = $this->plugin_root() . '/amd/src/components/viewmode.js';
        $viewmode = file_get_contents($viewmodepath);

        // The class-altering statements exist exactly once in the module.
        foreach (['Object.values(VIEW_MODE_BODY_CLASSES).forEach', 'classList.toggle(BODY_CLASS_OPEN'] as $statement) {
            $this->assertSame(
                1,
                substr_count($viewmode, $statement),
                "'{$statement}' must exist exactly once in viewmode.js"
            );
        }

        // Both watchers delegate; the view-mode watcher no longer alters classes itself.
        $updateviewmode = $this->method_body($viewmode, '_updateViewMode');
        $this->assertStringContainsString('applyPanelBodyClasses(', $updateviewmode);
        $this->assertStringNotContainsString('classList', $updateviewmode);
        $updatebodyclasses = $this->method_body($viewmode, '_updateBodyClasses');
        $this->assertStringContainsString('applyPanelBodyClasses(', $updatebodyclasses);

        // Since issue #200 the Reactive instance always exists (fallback state
        // on initial-state failure), so no other module consumes the helper.
        $this->assertStringNotContainsString('applyPanelBodyClasses', file_get_contents(
            $this->plugin_root() . '/amd/src/reactive_init.js'
        ));
    }

    /**
     * The upload module exports only the pipeline entry point
     * processUploadFile; the typed error and the localized message stay
     * module-internal (issue #166). The error mechanism itself is unchanged:
     * the typed error class, the localized mapping and the central
     * notification display still live in the pipeline.
     */
    public function test_the_upload_module_exports_only_its_entry_point(): void {
        $upload = file_get_contents($this->plugin_root() . '/amd/src/upload.js');

        $this->assertMatchesRegularExpression('/export const processUploadFile\b/', $upload);
        $this->assertSame(
            1,
            preg_match_all('/\bexport\s+(const|class|function|default)\b/', $upload),
            'upload.js must carry exactly one export'
        );
        $this->assertDoesNotMatchRegularExpression('/export\s+class\s+UploadError\b/', $upload);
        $this->assertDoesNotMatchRegularExpression('/export\s+const\s+uploadErrorMessage\b/', $upload);

        // The error mechanism is intact, just no longer exported.
        $this->assertStringContainsString('class UploadError', $upload);
        $this->assertStringContainsString('const uploadErrorMessage', $upload);
        $this->assertStringContainsString('addNotification', $upload);
    }
}
