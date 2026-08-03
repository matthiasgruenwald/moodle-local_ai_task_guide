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
 * Contract tests for the template-rendered Bildverständnis-Check UI and the
 * explicit prompt-field selector (issue #147, spec #138 Slice G).
 *
 * The check renders its UI over mustache templates on both sides — the server
 * panel (manage_profile.php) and the fresh-run result (image_check.js) — with
 * no imperative element construction left on either side. The Aufgabenprompt
 * form field the suggestions are applied to carries an explicit data-region
 * marker instead of the former magic [name="prompt"] selector.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Structural single-source contract over the panel page, the AMD source, the
 * form and the templates — analogous to the structural single-source tests of
 * issues #142/#143/#144/#145/#146.
 *
 * @coversNothing
 */
final class amd_image_check_test extends \basic_testcase {
    /**
     * The plugin root directory (the tests/ folder lives directly inside it).
     *
     * @return string the absolute path
     */
    private function plugin_root(): string {
        return dirname(__DIR__);
    }

    /**
     * The Bildverständnis-Check panel is rendered from a template: the page
     * carries no imperative html_writer construction for it anymore.
     */
    public function test_the_panel_is_rendered_from_a_template(): void {
        $root = $this->plugin_root();

        $page = file_get_contents($root . '/manage_profile.php');
        $this->assertStringContainsString('render_image_check_panel', $page, 'The page must render the panel via the renderer');
        $this->assertStringNotContainsString('html_writer', $page, 'The page must not construct the panel imperatively');

        $this->assertFileExists($root . '/templates/image_check.mustache');
        $this->assertFileExists($root . '/templates/image_check_result.mustache');
    }

    /**
     * The fresh-run result is rendered through a template: image_check.js
     * imports core/templates and carries no imperative element construction.
     */
    public function test_the_fresh_result_is_rendered_through_a_template(): void {
        $source = file_get_contents($this->plugin_root() . '/amd/src/image_check.js');

        $this->assertStringContainsString("from 'core/templates'", $source, 'image_check.js must use core/templates');
        $this->assertStringContainsString('renderForPromise', $source, 'image_check.js must render the result template');
        $this->assertStringContainsString(
            'local_ai_task_guide/image_check_result',
            $source,
            'image_check.js must name the result template'
        );
        $this->assertStringNotContainsString('createElement', $source, 'image_check.js must not construct elements imperatively');
    }

    /**
     * The Aufgabenprompt field the suggestions are applied to is addressed by
     * an explicit marker owned by the form — the magic [name="prompt"] selector
     * is gone from the frontend.
     */
    public function test_the_prompt_field_selector_is_explicit(): void {
        $root = $this->plugin_root();

        $source = file_get_contents($root . '/amd/src/image_check.js');
        $this->assertStringNotContainsString('[name="prompt"]', $source, 'The magic form-field selector must be gone');
        $this->assertStringContainsString('imagecheck-prompt-target', $source, 'image_check.js must use the explicit marker');

        $form = file_get_contents($root . '/classes/form/aufgabenprofil_form.php');
        $this->assertStringContainsString('imagecheck-prompt-target', $form, 'The form must own the explicit marker');
    }
}
