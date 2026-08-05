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
 * Contract tests for the single reactive truth with fine watchers (issue #153,
 * spec #148 candidate 6).
 *
 * The components watch the fine config properties they read
 * (config.<property>:updated, block_ai_chat pattern) instead of the whole
 * config object; the dataset shadow channel for the view mode is gone — the
 * reactive state is the single truth (the panel visibility is tracked in
 * config.panelopen). The viewmode module is the single owner of all
 * body-class transitions. The Tageslimit rule is defined exactly once and
 * maintained as the derived config.limitreached state value which the
 * usage-info and input-gate components read (the input gate stays the single
 * owner of the disabled state, issue #141). The constants module absorbs the
 * sender and attachment-type literals and is the single vocabulary source of
 * the frontend.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the AMD sources — the AMD modules
 * themselves are exercised in the browser (Playwright seam: view modes,
 * lock overlay, usage info, input gate), their "exactly one place" property
 * is asserted here (analogous to the structural single-source tests of
 * issues #142/#143/#144/#145/#146/#147/#152).
 *
 * @coversNothing
 */
final class amd_reactive_state_test extends \basic_testcase {
    /**
     * The fine config watchers each component registers — every component
     * watches only the properties it reads (block_ai_chat pattern).
     */
    private const FINE_WATCHERS = [
        'components/inputgate.js' => [
            "'config.locked:updated'",
            "'config.limitreached:updated'",
        ],
        'components/usageinfo.js' => [
            "'config.dailyused:updated'",
            "'config.limitreached:updated'",
        ],
        'components/viewmode.js' => [
            "'config.viewmode:updated'",
            "'config.panelopen:updated'",
        ],
        'components/lockoverlay.js' => [
            "'config.locked:updated'",
        ],
        'components/attachment.js' => [
            "'attachment:updated'",
        ],
    ];

    /**
     * The sender and attachment-type literals the constants module absorbed —
     * the single vocabulary source of the frontend.
     */
    private const VOCABULARY_LITERALS = [
        "'student'",
        "'bot'",
        "'image'",
        "'pdf'",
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
     * The components register the fine config.<property>:updated watchers for
     * exactly the properties they read; no component watches the whole config
     * object anymore.
     */
    public function test_the_components_watch_fine_config_properties(): void {
        foreach (self::FINE_WATCHERS as $module => $watchers) {
            $source = file_get_contents($this->plugin_root() . "/amd/src/{$module}");
            foreach ($watchers as $watcher) {
                $this->assertStringContainsString(
                    $watcher,
                    $source,
                    "{$module} must register the fine watcher {$watcher}"
                );
            }
        }

        $this->assertSame(
            [],
            $this->files_containing("'config:updated'"),
            'No component may watch the whole config object'
        );
    }

    /**
     * The dataset shadow channel for the view mode is gone: the widget
     * initialisation neither seeds nor reads root.dataset.viewMode — the view
     * mode starts from the constants default and the reactive state is the
     * single truth.
     */
    public function test_the_dataset_shadow_channel_for_the_view_mode_is_gone(): void {
        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');
        $this->assertStringNotContainsString(
            'dataset.viewMode',
            $reactiveinit,
            'reactive_init.js must not seed or read the dataset view-mode shadow channel'
        );
        $this->assertStringContainsString(
            'viewmode: VIEW_MODES[0]',
            $reactiveinit,
            'The view mode must start from the constants default'
        );

        // The viewmode component's change guard no longer compares against the
        // dataset; it writes the attribute as a pure state projection.
        $viewmode = file_get_contents($this->plugin_root() . '/amd/src/components/viewmode.js');
        $this->assertStringNotContainsString(
            '=== this.element.dataset.viewMode',
            $viewmode,
            'viewmode.js must not guard against the dataset shadow channel'
        );

        // The panel visibility is tracked in the reactive state: seeded closed
        // and flipped through the setPanelOpen mutation.
        $this->assertStringContainsString('panelopen: false', $reactiveinit);
        $mutations = file_get_contents($this->plugin_root() . '/amd/src/mutations.js');
        $this->assertStringContainsString('setPanelOpen', $mutations);
    }

    /**
     * The viewmode module is the single owner of the body-class transitions:
     * the view-mode classes and the open marker are applied by its watchers
     * alone; the widget initialisation only adds the one-off active marker.
     */
    public function test_the_viewmode_module_owns_the_body_class_transitions(): void {
        $viewmode = $this->plugin_root() . '/amd/src/components/viewmode.js';
        $constants = $this->plugin_root() . '/amd/src/constants.js';
        $reactiveinit = $this->plugin_root() . '/amd/src/reactive_init.js';

        $this->assertSame([$viewmode, $constants], $this->files_containing('VIEW_MODE_BODY_CLASSES'));
        $this->assertSame([$viewmode, $constants], $this->files_containing('BODY_CLASS_OPEN'));
        $this->assertSame([$constants, $reactiveinit], $this->files_containing('BODY_CLASS_ACTIVE'));

        $reactiveinitsource = file_get_contents($reactiveinit);
        $this->assertStringContainsString('document.body.classList.add(BODY_CLASS_ACTIVE)', $reactiveinitsource);
        $this->assertStringNotContainsString(
            'VIEW_MODE_BODY_CLASSES',
            $reactiveinitsource,
            'reactive_init.js must not apply view-mode body classes'
        );
        $this->assertStringNotContainsString(
            'BODY_CLASS_OPEN',
            $reactiveinitsource,
            'reactive_init.js must not apply the open marker itself'
        );
    }

    /**
     * The Tageslimit rule is defined exactly once (in its own named-export
     * module — the mutations module's AMD factory returns its default export
     * and cannot carry named exports) and maintained as the derived
     * config.limitreached state value: seeded by the reactive initialisation,
     * maintained by incrementUsage, read (never re-derived) by the usage-info
     * and input-gate components.
     */
    public function test_the_daily_limit_rule_is_a_single_derived_state_value(): void {
        $limit = $this->plugin_root() . '/amd/src/limit.js';
        $this->assertFileExists($limit);
        $this->assertStringContainsString('export const isLimitReached', file_get_contents($limit));

        $mutations = file_get_contents($this->plugin_root() . '/amd/src/mutations.js');
        $this->assertStringContainsString("from 'local_ai_task_guide/limit'", $mutations);
        $this->assertStringContainsString('state.config.limitreached = isLimitReached(', $mutations);
        // The mutations module's AMD factory returns its default export; named
        // exports would be invisible to RequireJS consumers (Issue #153).
        $this->assertDoesNotMatchRegularExpression(
            '/export const\b/',
            $mutations,
            'mutations.js may only carry its default export'
        );

        $reactiveinit = file_get_contents($this->plugin_root() . '/amd/src/reactive_init.js');
        $this->assertStringContainsString("from 'local_ai_task_guide/limit'", $reactiveinit);
        $this->assertStringContainsString('limitreached: isLimitReached(', $reactiveinit);

        // The rule body exists in exactly one module.
        $this->assertSame(
            [$limit],
            $this->files_containing('dailylimit > 0'),
            'The Tageslimit rule must live only in limit.js'
        );

        // The consumers read the derived value and do not re-derive it.
        $inputgate = file_get_contents($this->plugin_root() . '/amd/src/components/inputgate.js');
        $this->assertStringContainsString('config.limitreached', $inputgate);
        $this->assertStringNotContainsString('dailylimit', $inputgate, 'The input gate must not re-derive the limit rule');

        $usageinfo = file_get_contents($this->plugin_root() . '/amd/src/components/usageinfo.js');
        $this->assertStringContainsString('config.limitreached', $usageinfo);
        $this->assertStringNotContainsString('used >= limit', $usageinfo, 'The usage info must not re-derive the limit rule');
    }

    /**
     * The constants module is the single vocabulary source of the frontend:
     * it exports the sender and attachment-type literals and no other AMD
     * source carries a copy of them.
     */
    public function test_the_constants_module_is_the_single_vocabulary_source(): void {
        $constants = $this->plugin_root() . '/amd/src/constants.js';
        $source = file_get_contents($constants);
        foreach (['SENDERS', 'ATTACHMENT_TYPES'] as $export) {
            $this->assertMatchesRegularExpression(
                '/export const ' . $export . '\b/',
                $source,
                "constants.js must export {$export}"
            );
        }

        foreach (self::VOCABULARY_LITERALS as $literal) {
            $this->assertSame(
                [$constants],
                $this->files_containing($literal),
                "{$literal} must live only in constants.js"
            );
        }

        // The former literal consumers use the vocabulary instead.
        $consumers = [
            'amd/src/mutations.js' => 'SENDERS.STUDENT',
            'amd/src/components/message.js' => 'SENDERS.',
            'amd/src/components/attachment.js' => 'ATTACHMENT_TYPES.',
            'amd/src/upload.js' => 'ATTACHMENT_TYPES.',
        ];
        foreach ($consumers as $module => $vocabulary) {
            $this->assertStringContainsString(
                $vocabulary,
                file_get_contents($this->plugin_root() . '/' . $module),
                "{$module} must consume the constants vocabulary"
            );
        }
    }
}
