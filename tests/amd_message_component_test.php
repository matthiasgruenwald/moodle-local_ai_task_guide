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
 * Contract tests for the messages component and the state-driven loading
 * message (issue #146, spec #138 Slice F3).
 *
 * The message projection is a reactive component with watchers instead of a
 * plain function: it owns the live projection (messages:created), the reload
 * projection (initial render) and loads the clipboard module for the copy
 * button. The loading indicator is a state-driven transient message rendered
 * through the message template and removed via watcher — the raw innerHTML
 * duplicate of the message markup is gone, so the message markup has exactly
 * one owner. The parallel send flag outside the reactive state is gone; only
 * the state counts. The behaviour itself (copy button, sending, lock overlay,
 * reload display) is exercised in the browser (Playwright seam).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources and the message
 * template — analogous to the structural single-source tests of issues
 * #142/#143/#144/#145.
 *
 * @coversNothing
 */
final class amd_message_component_test extends \basic_testcase {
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
     * The message projection is a reactive component with watchers: it owns
     * the live projection (messages:created) and the reload projection
     * (initial render); the plain renderMessage function is gone.
     */
    public function test_the_message_projection_is_a_reactive_component_with_watchers(): void {
        $message = $this->plugin_root() . '/amd/src/components/message.js';
        $this->assertFileExists($message);
        $source = file_get_contents($message);

        $this->assertStringContainsString("from 'core/reactive'", $source, 'message.js must be a reactive component');
        $this->assertMatchesRegularExpression(
            '/export default class extends BaseComponent/',
            $source,
            'message.js must export a BaseComponent class'
        );
        $this->assertStringContainsString('getWatchers', $source, 'message.js must register watchers');
        $this->assertStringContainsString('messages:created', $source, 'message.js must watch the live projection');
        $this->assertStringContainsString('sending:updated', $source, 'message.js must watch the sending state');
        $this->assertStringContainsString('stateReady', $source, 'message.js must own the reload projection');

        // The plain-function projection and its only consumer are gone.
        $this->assertSame([], $this->files_containing('renderMessage'), 'The plain renderMessage function must be gone');

        // The widget initialisation registers the messages component.
        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');
        $this->assertStringContainsString('components/message', $reactiveinit, 'reactive_init.js must register the component');
    }

    /**
     * The messages component loads the clipboard module for the copy button
     * (Slice A regression): exactly one AMD module imports it.
     */
    public function test_the_message_component_loads_the_clipboard_module(): void {
        $this->assertSame(
            [$this->plugin_root() . '/amd/src/components/message.js'],
            $this->files_containing('core/copy_to_clipboard'),
            'Exactly the messages component must load core/copy_to_clipboard'
        );
    }

    /**
     * The loading indicator is a state-driven transient message: the message
     * template owns the loading variant, and no AMD source duplicates the
     * message markup (no innerHTML message clone).
     */
    public function test_the_loading_indicator_is_a_state_driven_transient_message(): void {
        // The message markup (including the loading variant) has exactly one
        // owner — the template. No AMD source carries message-markup strings.
        foreach (['aufgabenbot-message-content', 'spinner-border'] as $markup) {
            $this->assertSame([], $this->files_containing($markup), "No AMD source may contain '{$markup}'");
        }

        $template = file_get_contents($this->plugin_root() . '/templates/aufgabenbot_message.mustache');
        $this->assertStringContainsString('data-region="aufgabenbot-loading"', $template, 'The template owns the loading variant');
        $this->assertStringContainsString('spinner-border', $template, 'The template renders the loading spinner');
        $this->assertStringContainsString(
            'aufgabenbot_loading, local_ai_task_guide',
            $template,
            'The loading state must have localized screen-reader text'
        );
        $this->assertStringContainsString(
            'class="sr-only" role="status"',
            $template,
            'Only the localized loading text announces its status'
        );
    }

    /**
     * The parallel send flag outside the reactive state is removed; the send
     * guard reads the state alone.
     */
    public function test_the_send_guard_reads_only_the_reactive_state(): void {
        $this->assertSame([], $this->files_containing('_sendingInProgress'), 'The parallel send flag must be gone');

        $chat = file_get_contents($this->plugin_root() . '/amd/src/components/chat.js');
        $this->assertStringContainsString('sending.active', $chat, 'The send guard must read the reactive state');
    }

    /**
     * The orphaned note (issue #169) is a reload-projection concern: the
     * message template owns the note markup, exactly the messages component
     * passes the note from the start-state messages through, and the live
     * send path (optimistic message, bot reply) never carries it.
     */
    public function test_the_orphaned_note_lives_in_the_reload_projection_only(): void {
        $template = file_get_contents($this->plugin_root() . '/templates/aufgabenbot_message.mustache');
        $this->assertStringContainsString('orphanednote', $template, 'The message template owns the note markup');

        $this->assertSame(
            [$this->plugin_root() . '/amd/src/components/message.js'],
            $this->files_containing('orphanednote'),
            'Exactly the messages component handles the note; the live send path never carries it'
        );

        $message = file_get_contents($this->plugin_root() . '/amd/src/components/message.js');
        $this->assertStringContainsString('message.orphanednote', $message, 'The note comes from the message state');
    }
}
