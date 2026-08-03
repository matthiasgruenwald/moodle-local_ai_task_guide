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
 * Tests for {@see \local_ai_task_guide\form\aufgabenprofil_form}.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\form;

use local_ai_task_guide\aufgabenprofil;


/**
 * Tests for {@see aufgabenprofil_form}.
 *
 * @covers \local_ai_task_guide\form\aufgabenprofil_form
 */
final class aufgabenprofil_form_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Clearing the Aufgabenprompt of an active profile must surface a visible
     * validation error on the prompt field — issue #19 UAT Phase 8 found that
     * submitting an empty prompt for an active profile produced neither a
     * success notification nor an error, because the underlying
     * validate_status() error was attached to the non-existent "status" form
     * field and silently dropped.
     */
    public function test_clearing_prompt_on_active_profile_shows_error_on_prompt_field(): void {
        global $CFG;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'title' => 'Bot',
            'prompt' => 'Erkläre Bruchrechnen.',
            'status' => aufgabenprofil::STATUS_DRAFT,
        ]);
        $profile->save();
        $profile->activate();

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);

        aufgabenprofil_form::mock_submit([
            'cmid' => $page->cmid,
            'title' => 'Bot',
            'prompt' => '',
            'icon' => '',
            'opener' => '',
            'uploadmode' => aufgabenprofil::UPLOADMODE_OFF,
        ]);

        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        $this->assertFalse($form->is_validated());
        $this->assertNull($form->get_data());

        $ref = new \ReflectionProperty($form, '_form');
        $ref->setAccessible(true);
        $mform = $ref->getValue($form);

        $this->assertNotEmpty($mform->getElementError('prompt'));
        $this->assertNull($mform->getElementError('status'));
    }

    /**
     * Issue #26: the "Pflichtfeld für Aktivierung"-Hinweis must sit at the Aufgabenprompt
     * label as a Moodle-standard help icon (`addHelpButton`), not as a separate static
     * text below the field.
     */
    public function test_prompt_field_has_help_button_and_no_separate_static_hint(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid]);

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);
        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        $ref = new \ReflectionProperty($form, '_form');
        $ref->setAccessible(true);
        $mform = $ref->getValue($form);

        $this->assertNotEmpty($mform->getElement('prompt')->getHelpButton());
        $this->assertFalse($mform->elementExists('prompt_help'));
    }

    /**
     * Issue #27: the "Prüfen & verbessern"-Button must sit directly under the
     * Aufgabenprompt textarea, not elsewhere in the form (12.06 #6) — only a help
     * element for "prompt" itself may sit between them.
     */
    public function test_improveprompt_button_directly_follows_prompt_field(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid]);

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);
        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        $ref = new \ReflectionProperty($form, '_form');
        $ref->setAccessible(true);
        $mform = $ref->getValue($form);

        $elementnames = array_map(fn($element) => $element->getName(), $mform->_elements);
        $promptindex = array_search('prompt', $elementnames, true);
        $buttonindex = array_search('improvepromptgroup', $elementnames, true);

        $this->assertNotFalse($promptindex);
        $this->assertNotFalse($buttonindex);
        $this->assertGreaterThan($promptindex, $buttonindex);
        $this->assertLessThanOrEqual(
            $promptindex + 2,
            $buttonindex,
            'Nur ein Hilfe-Element für "prompt" darf zwischen Aufgabenprompt und "Prüfen & verbessern"-Button stehen.'
        );
    }

    /**
     * Issue #62: the Aufgabenprofil form exposes an optional Zusammenfassungs-Schwerpunkt
     * field with a help button, and explicitly has no "Prüfen & verbessern"-Werkzeug for
     * it — that tool remains exclusive to the Aufgabenprompt.
     */
    public function test_summaryfocus_field_has_help_button_and_no_improve_tool(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid]);

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);
        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        $ref = new \ReflectionProperty($form, '_form');
        $ref->setAccessible(true);
        $mform = $ref->getValue($form);

        $this->assertTrue($mform->elementExists('summaryfocus'));
        $this->assertNotEmpty($mform->getElement('summaryfocus')->getHelpButton());
        $this->assertFalse($mform->elementExists('improvesummaryfocus'));
        $this->assertFalse($mform->elementExists('improvesummaryfocusgroup'));
    }

    /**
     * Issue #90: the Math-Modus checkbox was removed from the form.
     */
    public function test_form_does_not_contain_mathmode_field(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid]);

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);
        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        $ref = new \ReflectionProperty($form, '_form');
        $ref->setAccessible(true);
        $mform = $ref->getValue($form);

        $this->assertFalse($mform->elementExists('mathmode'));
    }

    /**
     * The Aufgabenprompt field carries the explicit marker the
     * Bildverständnis-Check uses to find it (issue #147) — the frontend no
     * longer relies on the magic [name="prompt"] selector.
     */
    public function test_prompt_field_carries_the_explicit_image_check_marker(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $page->cmid]);

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);
        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        ob_start();
        $form->display();
        $html = ob_get_clean();

        $this->assertStringContainsString('data-region="imagecheck-prompt-target"', $html);
    }

    /**
     * Legacy free-text avatar values are shown as the safe built-in fallback.
     */
    public function test_legacy_avatar_value_loads_as_fallback_selection(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'icon' => 'leaf',
        ]);

        $url = new \moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $page->cmid]);
        $form = new aufgabenprofil_form($url, ['persistent' => $profile]);

        $ref = new \ReflectionProperty($form, '_form');
        $ref->setAccessible(true);
        $mform = $ref->getValue($form);

        $this->assertSame(['fallback1'], $mform->getElement('icon')->getValue());
    }
}
