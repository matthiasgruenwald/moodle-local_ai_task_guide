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
 * Contract tests for the distinct naming of the two prompt tool modules
 * (issue #163, spec #157 slice S15).
 *
 * The editor button gating and the „Pruefen & verbessern" comparison page
 * used to be near-mirror modules (promptimprove vs. improve_prompt). They now
 * carry distinct role names, each one is wired to exactly its single calling
 * page, and no reference to the old twin names remains in the plugin.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural wiring contract over the prompt tool AMD sources and their
 * calling pages — the AMD modules themselves are exercised in the browser
 * (Playwright seam), their "distinct name, exactly one caller" property is
 * asserted here (analogous to the structural single-source tests of issues
 * #142/#143/#144/#145/#146/#147/#152).
 *
 * @coversNothing
 */
final class amd_prompt_tools_test extends \basic_testcase {
    /**
     * The wiring of each prompt tool module to its single calling page
     * (page script => AMD module name without the plugin prefix).
     */
    private const PAGE_MODULE_WIRING = [
        'manage_profile.php' => 'improve_button_gating',
        'improve_prompt.php' => 'improvement_comparison',
    ];

    /**
     * The old twin module names — no reference to them may remain anywhere
     * in the plugin (pages, classes, templates, lang, AMD sources, docs).
     */
    private const OLD_MODULE_NAMES = ['promptimprove', 'improve_prompt'];

    /**
     * The plugin root directory (the tests/ folder lives directly inside it).
     *
     * @return string the absolute path
     */
    private function plugin_root(): string {
        return dirname(__DIR__);
    }

    /**
     * All plugin files that may reference an AMD module name (PHP, templates,
     * lang, AMD sources and builds, docs) — except the tests/ folder, which
     * names the old twins only inside this very contract.
     *
     * @return string[] absolute paths
     */
    private function plugin_reference_files(): array {
        $filtered = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($this->plugin_root(), \FilesystemIterator::SKIP_DOTS),
            function ($current): bool {
                if ($current->isDir()) {
                    return !in_array($current->getFilename(), ['tests', 'node_modules', '.git'], true);
                }
                return in_array($current->getExtension(), ['php', 'mustache', 'js', 'md'], true);
            }
        );

        $files = [];
        foreach (new \RecursiveIteratorIterator($filtered) as $file) {
            $files[] = $file->getPathname();
        }
        sort($files);
        return $files;
    }

    /**
     * Both prompt tool modules exist under distinct names and each one
     * declares the matching @module tag.
     */
    public function test_the_prompt_tool_modules_have_distinct_names(): void {
        $modules = array_values(self::PAGE_MODULE_WIRING);
        $this->assertCount(
            2,
            array_unique($modules),
            'The two prompt tool modules must have distinct names'
        );

        foreach ($modules as $module) {
            $path = $this->plugin_root() . "/amd/src/{$module}.js";
            $this->assertFileExists($path);
            $this->assertStringContainsString(
                "@module     local_ai_task_guide/{$module}",
                file_get_contents($path),
                "{$module}.js must declare itself as local_ai_task_guide/{$module}"
            );
        }
    }

    /**
     * Each calling page initialises exactly its own module and none of the
     * other prompt tool modules.
     */
    public function test_each_page_calls_its_own_module(): void {
        foreach (self::PAGE_MODULE_WIRING as $page => $module) {
            $source = file_get_contents($this->plugin_root() . '/' . $page);

            $call = sprintf('$PAGE->requires->js_call_amd(\'local_ai_task_guide/%s\', \'init\'', $module);
            $this->assertStringContainsString(
                $call,
                $source,
                "{$page} must initialise local_ai_task_guide/{$module}"
            );

            foreach (self::PAGE_MODULE_WIRING as $otherpage => $othermodule) {
                if ($otherpage === $page) {
                    continue;
                }
                $this->assertStringNotContainsString(
                    "local_ai_task_guide/{$othermodule}",
                    $source,
                    "{$page} must not reference local_ai_task_guide/{$othermodule}"
                );
            }
        }
    }

    /**
     * Each prompt tool module is referenced by exactly one page script — the
     * "je genau eine Seite" property of the wiring.
     */
    public function test_each_module_is_called_by_exactly_one_page(): void {
        foreach (self::PAGE_MODULE_WIRING as $page => $module) {
            $callers = [];
            foreach (glob($this->plugin_root() . '/*.php') as $phpfile) {
                if (strpos(file_get_contents($phpfile), "local_ai_task_guide/{$module}") !== false) {
                    $callers[] = basename($phpfile);
                }
            }
            sort($callers);
            $this->assertSame(
                [$page],
                $callers,
                "local_ai_task_guide/{$module} must be called by {$page} alone"
            );
        }
    }

    /**
     * No reference to the old twin module names remains anywhere in the
     * plugin (pages, classes, templates, lang, AMD sources, docs) — matched
     * as an AMD module identifier, not as a page URL or lang string id.
     */
    public function test_no_reference_to_the_old_module_names_remains(): void {
        $pattern = '/local_ai_task_guide\/(' . implode('|', self::OLD_MODULE_NAMES) . ')(?=[\'"\s])/';

        foreach ($this->plugin_reference_files() as $file) {
            $this->assertDoesNotMatchRegularExpression(
                $pattern,
                file_get_contents($file),
                "{$file} must not reference the old prompt tool module names"
            );
        }
    }

    /**
     * The build artifacts of the old twin names are gone; the new bundles are
     * produced by the grunt AMD build (and the old ones are not resurrected).
     */
    public function test_the_old_build_artifacts_are_gone(): void {
        foreach (self::OLD_MODULE_NAMES as $module) {
            foreach (['.min.js', '.min.js.map'] as $suffix) {
                $this->assertFileDoesNotExist(
                    $this->plugin_root() . "/amd/build/{$module}{$suffix}",
                    "The orphaned build artifact {$module}{$suffix} must be gone"
                );
            }
        }
    }
}
