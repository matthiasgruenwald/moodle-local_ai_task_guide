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
 * Contract tests for the single-source frontend constants module and the dead
 * code removal (issue #144, spec #138 Slice F1).
 *
 * The chat frontend keeps its view modes, dock modes, body-class mapping,
 * selectors and the reactive event name in exactly one constants module; the
 * previously word-identical duplicates across the modules are gone. Dead code
 * (unused markdown library incl. build artifact, orphaned localStorage cleaner,
 * redundant fallbacks, unused context variable in the hook callback) is removed,
 * and the panel toggle of widget initialisation and Plenumsphase shortcut shares
 * one mechanism.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources — the AMD modules
 * themselves are exercised in the browser (Playwright seam), their "exactly one
 * place" property is asserted here (analogous to the reflection-based
 * single-source tests of issues #142/#143).
 *
 * @coversNothing
 */
final class amd_constants_test extends \basic_testcase {
    /**
     * The four view-mode body classes — the word-identical duplicate that used
     * to live in both reactive_init.js and components/viewmode.js.
     */
    private const VIEW_MODE_BODY_CLASSES = [
        'local-ai-task-guide-aufgabenbot-window',
        'local-ai-task-guide-aufgabenbot-openfull',
        'local-ai-task-guide-aufgabenbot-dockright',
        'local-ai-task-guide-aufgabenbot-dockleft',
    ];

    /** The reactive state-update event name. */
    private const EVENT_NAME = 'local_ai_task_guide/stateUpdated';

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
     * The constants module exists and owns the view modes, dock modes, the
     * body-class mapping, the selectors and the event name.
     */
    public function test_the_constants_module_owns_all_shared_frontend_constants(): void {
        $constants = $this->plugin_root() . '/amd/src/constants.js';
        $this->assertFileExists($constants);
        $source = file_get_contents($constants);

        foreach (['VIEW_MODES', 'DOCK_MODES', 'VIEW_MODE_BODY_CLASSES', 'SELECTORS', 'EVENT_NAME'] as $export) {
            $this->assertMatchesRegularExpression(
                '/export const ' . $export . '\b/',
                $source,
                "constants.js must export {$export}"
            );
        }

        foreach (self::VIEW_MODE_BODY_CLASSES as $bodyclass) {
            $this->assertStringContainsString($bodyclass, $source);
        }
        $this->assertStringContainsString(self::EVENT_NAME, $source);

        // The selectors that used to be duplicated across modules.
        foreach (['PANEL', 'INPUT', 'UPLOAD_BUTTON', 'TOGGLE', 'VIEW'] as $key) {
            $this->assertMatchesRegularExpression(
                '/\b' . $key . ':/',
                $source,
                "constants.js SELECTORS must define {$key}"
            );
        }
    }

    /**
     * The word-identical duplicates are gone: body-class mapping, event name
     * and widget selectors exist in exactly one AMD source file each.
     */
    public function test_the_duplicated_mappings_exist_exactly_once(): void {
        $constants = $this->plugin_root() . '/amd/src/constants.js';

        foreach (self::VIEW_MODE_BODY_CLASSES as $bodyclass) {
            $files = $this->files_containing($bodyclass);
            $this->assertSame([$constants], $files, "{$bodyclass} must live only in constants.js");
        }

        $this->assertSame([$constants], $this->files_containing(self::EVENT_NAME));

        // Aufgabenbot-widget selectors are owned by the constants module alone.
        foreach (['data-region="aufgabenbot', 'data-action="aufgabenbot'] as $selector) {
            $this->assertSame(
                [$constants],
                $this->files_containing($selector),
                "{$selector}* selectors must live only in constants.js"
            );
        }

        // No other module declares its own copy of the shared constants.
        foreach ($this->amd_source_files() as $file) {
            if ($file === $constants) {
                continue;
            }
            $source = file_get_contents($file);
            foreach (['VIEW_MODE_BODY_CLASSES', 'DOCK_MODES', 'EVENT_NAME'] as $identifier) {
                $this->assertDoesNotMatchRegularExpression(
                    '/const\s+' . $identifier . '\s*=/',
                    $source,
                    basename($file) . " must not redeclare {$identifier}"
                );
            }
        }
    }

    /**
     * The panel toggle of the widget initialisation and the Plenumsphase
     * shortcut share one mechanism: the hidden/aria-expanded core exists in
     * exactly one module and both consumers import it.
     */
    public function test_the_panel_toggle_is_a_shared_mechanism(): void {
        $files = $this->files_containing("setAttribute('aria-expanded'");
        $this->assertCount(1, $files, 'The aria-expanded toggle core must live in exactly one module');
        $shared = basename($files[0]);
        $this->assertNotSame('reactive_init.js', $shared);
        $this->assertNotSame('plenumsphase_shortcut.js', $shared);

        $sharedimport = "local_ai_task_guide/{$shared}";
        $sharedimport = substr($sharedimport, 0, -3);
        foreach (['reactive_init.js', 'plenumsphase_shortcut.js'] as $consumer) {
            $source = file_get_contents($this->plugin_root() . "/amd/src/{$consumer}");
            $this->assertStringContainsString($sharedimport, $source, "{$consumer} must use the shared toggle");
        }

        $sharedsource = file_get_contents($files[0]);
        $this->assertStringContainsString(
            'export const closePanelVisibility',
            $sharedsource,
            'The shared toggle module must own explicit panel closing'
        );
        // Since issue #200 the Reactive instance always exists (fallback state
        // on initial-state failure), so there is exactly one reactive close path.
        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');
        $this->assertSame(
            1,
            substr_count($reactiveinit, 'closePanelVisibility(launcher, panel)'),
            'The reactive close path must use the shared explicit close operation'
        );
    }

    /**
     * Dead code is removed: the unused markdown library incl. build artifact
     * and third-party declaration, the orphaned localStorage cleaner, the
     * redundant fallbacks and the unused context variable in the hook callback.
     */
    public function test_the_dead_code_is_removed(): void {
        $root = $this->plugin_root();

        foreach (
            [
                '/amd/src/vendor/marked.esm.js',
                '/amd/build/vendor/marked.esm.min.js',
                '/amd/build/vendor/marked.esm.min.js.map',
            ] as $deadfile
        ) {
            $this->assertFileDoesNotExist($root . $deadfile);
        }
        $this->assertStringNotContainsString('marked', file_get_contents($root . '/thirdpartylibs.xml'));

        $this->assertSame([], $this->files_containing('localStorage'), 'The orphaned localStorage cleaner must be gone');

        $reactiveinit = file_get_contents($root . '/amd/src/reactive_init.js');
        $this->assertStringNotContainsString("|| 'window'", $reactiveinit, 'Redundant view-mode fallbacks must be gone');
        $mutations = file_get_contents($root . '/amd/src/mutations.js');
        $this->assertStringNotContainsString('?? 0', $mutations, 'Redundant counter/lock fallbacks must be gone');
        $this->assertStringNotContainsString("?? ''", $mutations, 'Redundant attachment fallbacks must be gone');

        $hookcallbacks = file_get_contents($root . '/classes/local/hook_callbacks.php');
        $this->assertStringNotContainsString('context_module', $hookcallbacks, 'The unused context variable must be gone');
    }
}
