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
 * Contract tests for the callExternalFunction adapter as the single core/ajax
 * seam of the plugin frontend (issue #152, spec #148 candidate 5).
 *
 * One utils adapter after the block_ai_chat pattern (ADR 0009) owns every
 * core/ajax call and the webservice error display; all four former raw calls
 * (send message, Plenumsphase status poll, initial state, Bildverständnis-Check
 * diagnosis) run through it. The mutations module is freed from error display
 * (toast, error message rendering) and hidden runtime state: the lock poll's
 * interval lifecycle (start/stop/cleanup) is owned by the lock-overlay
 * component, and the upload pipeline surfaces its own errors. The error paths
 * themselves are exercised in the browser (Playwright seam).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources — the AMD modules
 * themselves are exercised in the browser (Playwright seam), their "exactly
 * one place" property is asserted here (analogous to the structural
 * single-source tests of issues #142/#143/#144/#145/#146/#147).
 *
 * @coversNothing
 */
final class amd_ajax_adapter_test extends \basic_testcase {
    /**
     * The webservice calls of the AMD frontend and the module each one lives
     * in — all of them run through the adapter.
     */
    private const EXTERNAL_FUNCTION_CALLS = [
        'mutations.js' => [
            'local_ai_task_guide_send_message',
            'local_ai_task_guide_get_plenumsphase_status',
        ],
        'reactive_init.js' => [
            'local_ai_task_guide_get_initial_state',
        ],
        'image_check.js' => [
            'local_ai_task_guide_generate_image_check',
        ],
        'improvement_comparison.js' => [
            'local_ai_task_guide_generate_prompt_improvement',
        ],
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
     * The utils adapter exists, exports callExternalFunction and is the single
     * core/ajax seam: no other AMD source imports core/ajax.
     */
    public function test_the_adapter_is_the_single_core_ajax_seam(): void {
        $utils = $this->plugin_root() . '/amd/src/utils.js';
        $this->assertFileExists($utils);
        $source = file_get_contents($utils);
        $this->assertMatchesRegularExpression(
            '/export const callExternalFunction\b/',
            $source,
            'utils.js must export callExternalFunction'
        );

        $this->assertSame(
            [$utils],
            $this->files_containing("from 'core/ajax'"),
            'Exactly the utils adapter may import core/ajax'
        );
    }

    /**
     * The adapter owns the webservice error display (block_ai_chat pattern:
     * exception dialog, null on failure) — the callers early-return on null.
     */
    public function test_the_adapter_owns_the_webservice_error_display(): void {
        $source = file_get_contents($this->plugin_root() . '/amd/src/utils.js');

        $this->assertStringContainsString('core/notification', $source, 'The adapter must own the exception display');
        $this->assertStringContainsString('displayException', $source, 'The adapter must display webservice exceptions');
        $this->assertStringContainsString('return null', $source, 'The adapter must return null on failure');
    }

    /**
     * All four former raw core/ajax calls run through the adapter: each
     * consuming module names its external function and imports the adapter.
     */
    public function test_all_external_function_calls_run_through_the_adapter(): void {
        foreach (self::EXTERNAL_FUNCTION_CALLS as $module => $methodnames) {
            $source = file_get_contents($this->plugin_root() . "/amd/src/{$module}");
            foreach ($methodnames as $methodname) {
                $this->assertStringContainsString(
                    $methodname,
                    $source,
                    "{$module} must call {$methodname}"
                );
            }
            $this->assertStringContainsString(
                "from 'local_ai_task_guide/utils'",
                $source,
                "{$module} must consume the adapter"
            );
        }
    }

    /**
     * The mutations module is free of error display and hidden runtime state:
     * no toast, no exception dialog, no error message rendering, no interval —
     * it consumes the adapter and the upload pipeline instead.
     */
    public function test_mutations_are_free_of_error_display_and_runtime_state(): void {
        $mutations = file_get_contents($this->plugin_root() . '/amd/src/mutations.js');

        $this->assertStringContainsString(
            "from 'local_ai_task_guide/utils'",
            $mutations,
            'mutations.js must consume the adapter'
        );

        $markers = ['addNotification', 'displayException', 'setInterval', "from 'core/ajax'", 'aufgabenbot_error_generic'];
        foreach ($markers as $marker) {
            $this->assertStringNotContainsString(
                $marker,
                $mutations,
                "mutations.js must not contain '{$marker}'"
            );
        }
    }

    /**
     * The lock poll has an explicit lifecycle owned by the lock-overlay
     * component: start and stop with the interval kept on the component,
     * cleanup on teardown — the former never-cleared interval and its
     * module-level singleton set in the mutations are gone.
     */
    public function test_the_lock_poll_lifecycle_is_owned_by_the_lock_overlay(): void {
        $lockoverlay = file_get_contents($this->plugin_root() . '/amd/src/components/lockoverlay.js');

        $this->assertStringContainsString('setInterval', $lockoverlay, 'The lock overlay must start the poll');
        $this->assertStringContainsString('clearInterval', $lockoverlay, 'The lock overlay must stop the poll');
        $this->assertStringContainsString('destroy', $lockoverlay, 'The lock overlay must clean up on teardown');

        $this->assertSame([], $this->files_containing('lockPollCmids'), 'The module-level poll singleton set must be gone');
    }

    /**
     * The upload pipeline surfaces its own errors: the localized failure
     * notification lives in the upload module, not in the mutations.
     */
    public function test_the_upload_pipeline_surfaces_its_own_errors(): void {
        $upload = file_get_contents($this->plugin_root() . '/amd/src/upload.js');
        $this->assertStringContainsString('addNotification', $upload, 'The upload pipeline must display its error notification');
    }
}
