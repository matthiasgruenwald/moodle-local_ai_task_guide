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
 * Contract tests for the dead-attribute removal and the server-contract
 * vocabulary single source of the Aufgabenchat frontend (issue #161,
 * spec #157 slices S6-JS + S7).
 *
 * The three unread data attributes of the Aufgabenbot widget (Upload-Modus,
 * icon, PDF allowance) are gone from the widget template and no AMD module
 * or CSS selects them; the Upload-Modus flows exclusively from the
 * start-state webservice into the reactive state. The server-contract
 * vocabulary of the frontend (Upload-Modus values, Plenumsphase lock
 * errorcode) lives exclusively in the constants module.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources and the widget
 * template — the AMD modules themselves are exercised in the browser
 * (Playwright seam), their "exactly one place" property is asserted here
 * (analogous to the structural single-source tests of issues
 * #142/#143/#144/#145/#146/#147/#152/#153).
 *
 * @coversNothing
 */
final class amd_frontend_single_source_test extends \basic_testcase {
    /**
     * The three unread data attributes removed from the Aufgabenbot widget
     * template: the Upload-Modus, the icon identifier and the PDF allowance.
     */
    private const DEAD_DATA_ATTRIBUTES = [
        'data-uploadmode',
        'data-icon',
        'data-allows-pdf',
    ];

    /**
     * The server-contract vocabulary literals the constants module owns:
     * the Upload-Modus values and the Plenumsphase lock errorcode.
     */
    private const CONTRACT_VOCABULARY = [
        "'off'",
        "'images'",
        "'files'",
        "'aufgabenbot_error_locked'",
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
     * The widget template is free of the three dead data attributes and no
     * AMD module or CSS rule selects them — the template carries no
     * Scheinwahrheiten about values nobody reads (issue #161).
     */
    public function test_the_widget_template_is_free_of_the_dead_data_attributes(): void {
        $template = file_get_contents($this->plugin_root() . '/templates/aufgabenbot.mustache');
        $styles = file_get_contents($this->plugin_root() . '/styles.css');

        foreach (self::DEAD_DATA_ATTRIBUTES as $attribute) {
            $this->assertStringNotContainsString($attribute, $template, "The widget template must not carry {$attribute}");
            $this->assertSame([], $this->files_containing($attribute), "No AMD module must select {$attribute}");
            $this->assertStringNotContainsString($attribute, $styles, "No CSS rule must select {$attribute}");
        }

        // The dataset access channel of the removed Upload-Modus attribute is gone too.
        $this->assertSame([], $this->files_containing('dataset.uploadmode'));
    }

    /**
     * The Upload-Modus has exactly one source: the start-state webservice
     * seeds it into the reactive config; neither the widget template data
     * nor the widget renderable export a second copy of it (or of the PDF
     * allowance derived from it).
     */
    public function test_the_upload_mode_flows_exclusively_from_the_start_state(): void {
        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');
        $this->assertStringContainsString(
            'uploadmode: state.uploadmode',
            $reactiveinit,
            'The reactive config must seed the Upload-Modus from the start state'
        );

        $renderable = file_get_contents($this->plugin_root() . '/classes/output/aufgabenbot_widget.php');
        $this->assertDoesNotMatchRegularExpression(
            '/\$data->uploadmode\b/',
            $renderable,
            'The widget renderable must not export the Upload-Modus value'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\$data->uploadallowspdf\b/',
            $renderable,
            'The widget renderable must not export the PDF allowance'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\$data->icon\b/',
            $renderable,
            'The widget renderable must not export the raw icon identifier'
        );
    }

    /**
     * The modal semantics in the widget template are backed by one keyboard
     * window-capture handler which closes on Escape without panel focus,
     * traps Tab only within the panel, and restores launcher focus.
     */
    public function test_the_modal_contract_has_a_keyboard_focus_handler(): void {
        $template = file_get_contents($this->plugin_root() . '/templates/aufgabenbot.mustache');
        $this->assertStringContainsString('aria-modal="true"', $template);

        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');
        $this->assertStringContainsString('wireModalKeyboard', $reactiveinit);
        $this->assertStringContainsString('const ownerWindow = ownerDocument.defaultView', $reactiveinit);
        $this->assertStringContainsString('if (!ownerWindow)', $reactiveinit);
        $this->assertStringContainsString("ownerWindow.addEventListener('keydown'", $reactiveinit);
        $this->assertStringNotContainsString("ownerDocument.addEventListener('keydown'", $reactiveinit);
        $this->assertStringContainsString('}, true);', $reactiveinit);
        $this->assertStringContainsString("if (panel.hasAttribute('hidden'))", $reactiveinit);
        $this->assertStringContainsString("event.key === 'Escape'", $reactiveinit);
        $this->assertMatchesRegularExpression(
            "/event\.key === 'Escape'[\\s\\S]*?!panel\.contains\(event\.target\)/",
            $reactiveinit,
            'Escape must be handled before rejecting an event whose focus is outside the panel'
        );
        $this->assertMatchesRegularExpression(
            "/!panel\.contains\(event\.target\)[\\s\\S]*?event\.key !== 'Tab'/",
            $reactiveinit,
            'The Tab focus trap must ignore events outside the panel'
        );
        $this->assertStringContainsString("event.key !== 'Tab'", $reactiveinit);
        $this->assertStringContainsString('launcher.focus()', $reactiveinit);
        $this->assertStringContainsString('const closePanel = (root, reactive)', $reactiveinit);
        $this->assertStringContainsString("reactive.dispatch('setPanelOpen', false)", $reactiveinit);
        $this->assertStringContainsString('wireModalKeyboard(root, () => closePanel(root, reactive))', $reactiveinit);
    }

    /**
     * Issue #200: the degraded second lifecycle is gone. A Reactive instance
     * is always built — with a fallback state when the initial-state
     * webservice fails — so exactly one toggle/close implementation and one
     * wiring block serve the launcher, the close button and the keyboard
     * contract.
     */
    public function test_the_reactive_instance_is_always_built_with_a_fallback_state(): void {
        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');

        $this->assertStringNotContainsString('togglePanelDegraded', $reactiveinit);
        $this->assertStringNotContainsString('closePanelDegraded', $reactiveinit);
        $this->assertStringContainsString('degraded: true', $reactiveinit);
        $this->assertStringContainsString('degraded: false', $reactiveinit);

        // Exactly one toggle/close implementation for the panel.
        $this->assertSame(1, substr_count($reactiveinit, 'const togglePanel = '));
        $this->assertSame(1, substr_count($reactiveinit, 'const closePanel = '));

        // Exactly one wiring block for launcher, close button and keyboard contract.
        $this->assertSame(1, substr_count($reactiveinit, "addEventListener('click', () => togglePanel(root, reactive))"));
        $this->assertSame(1, substr_count($reactiveinit, "addEventListener('click', () => closePanel(root, reactive))"));
        $this->assertSame(1, substr_count($reactiveinit, 'wireModalKeyboard('));

        // The viewmode component's body-class helper is not exposed anymore.
        $this->assertStringNotContainsString('Viewmode.applyPanelBodyClasses', $reactiveinit);
        $viewmode = $this->plugin_root() . '/amd/src/components/viewmode.js';
        $this->assertDoesNotMatchRegularExpression(
            '/static applyPanelBodyClasses/',
            file_get_contents($viewmode),
            'applyPanelBodyClasses must not be a public static member anymore'
        );
        $this->assertSame(
            [$viewmode],
            $this->files_containing('applyPanelBodyClasses'),
            'applyPanelBodyClasses must only be used inside viewmode.js'
        );

        // The failure feature goes into the one input-gate rule.
        $inputgate = file_get_contents($this->plugin_root() . '/amd/src/components/inputgate.js');
        $this->assertStringContainsString('config.degraded', $inputgate);
        $this->assertMatchesRegularExpression(
            '/const disabled = config\.locked \|\| config\.limitreached \|\| sending\.active \|\| config\.degraded;/',
            $inputgate,
            'The input gate must fold the degraded feature into its one disabled rule'
        );
    }

    /**
     * The constants module is the single source of the server-contract
     * vocabulary: it exports the Upload-Modus values and the Plenumsphase
     * lock errorcode, and no other AMD source carries a copy of them.
     */
    public function test_the_server_contract_vocabulary_lives_only_in_the_constants_module(): void {
        $constants = $this->plugin_root() . '/amd/src/constants.js';
        $source = file_get_contents($constants);
        foreach (['UPLOAD_MODES', 'PLENUMSPHASE_LOCKED_ERRORCODE'] as $export) {
            $this->assertMatchesRegularExpression(
                '/export const ' . $export . '\b/',
                $source,
                "constants.js must export {$export}"
            );
        }

        foreach (self::CONTRACT_VOCABULARY as $literal) {
            $this->assertSame(
                [$constants],
                $this->files_containing($literal),
                "{$literal} must live only in constants.js"
            );
        }

        // The former literal owners consume the vocabulary instead.
        $upload = file_get_contents($this->plugin_root() . '/amd/src/upload.js');
        $this->assertStringContainsString('UPLOAD_MODES.FILES', $upload, 'upload.js must consume the Upload-Modus vocabulary');
        $mutations = file_get_contents($this->plugin_root() . '/amd/src/mutations.js');
        $this->assertStringContainsString(
            'PLENUMSPHASE_LOCKED_ERRORCODE',
            $mutations,
            'mutations.js must consume the Plenumsphase errorcode vocabulary'
        );

        // No other module declares its own copy of the vocabulary.
        foreach ($this->amd_source_files() as $file) {
            if ($file === $constants) {
                continue;
            }
            $othersource = file_get_contents($file);
            foreach (['UPLOAD_MODES', 'PLENUMSPHASE_LOCKED_ERRORCODE', 'UPLOADMODE_FILES', 'LOCKED_ERRORCODE'] as $identifier) {
                $this->assertDoesNotMatchRegularExpression(
                    '/const\s+' . $identifier . '\s*=/',
                    $othersource,
                    basename($file) . " must not redeclare {$identifier}"
                );
            }
        }
    }
}
