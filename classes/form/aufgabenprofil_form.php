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
 * Shared Aufgabenprofil editor form.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\form;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\local\avatar_library;

/**
 * Editor form for the Aufgabenprofil — shared regardless of entry point
 * (activity page or, later, Kurs-Cockpit, see issue #8 / PRD story 15).
 *
 * Only edits the configuration fields (title, Aufgabenprompt, icon/avatar,
 * opener, Upload-Modus, Math-Modus). The Profilstatus is changed exclusively
 * via {@see aufgabenprofil::activate()} / {@see aufgabenprofil::deactivate()}
 * so that the "no activation without Aufgabenprompt" rule cannot be bypassed
 * by posting a status value through this form.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenprofil_form extends \core\form\persistent {
    /** @var string Persistent class name. */
    protected static $persistentclass = aufgabenprofil::class;

    /** @var string[] Persistent properties that this form does not expose as fields. */
    protected static $foreignfields = ['status'];

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'cmid');
        $mform->setType('cmid', PARAM_INT);

        $mform->addElement('text', 'title', get_string('profile_title', 'local_ai_task_guide'));
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'maxlength', 255, 'client');
        $mform->addHelpButton('title', 'profile_title', 'local_ai_task_guide');

        $mform->addElement(
            'textarea',
            'prompt',
            get_string('profile_prompt', 'local_ai_task_guide'),
            ['rows' => 12, 'cols' => 60]
        );
        $mform->setType('prompt', PARAM_RAW);
        $mform->addHelpButton('prompt', 'profile_prompt', 'local_ai_task_guide');

        // Directly below the Aufgabenprompt field (Issue #19 UAT): saves the form and
        // continues to the Prompt-Werkzeug. JS enables/disables this button live based on
        // the textarea content, independent of the saved Profilstatus/prompt.
        $mform->addGroup(
            [$mform->createElement(
                'submit',
                'improveprompt',
                get_string('improve_prompt_button', 'local_ai_task_guide'),
                ['class' => 'local-ai-task-guide-promptimprove-button']
            )],
            'improvepromptgroup',
            '',
            ' ',
            false
        );
        $mform->setType('improveprompt', PARAM_RAW);

        $mform->addElement(
            'select',
            'icon',
            get_string('profile_icon', 'local_ai_task_guide'),
            avatar_library::get_options()
        );
        $mform->setType('icon', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('icon', 'profile_icon', 'local_ai_task_guide');

        $mform->addElement(
            'textarea',
            'opener',
            get_string('profile_opener', 'local_ai_task_guide'),
            ['rows' => 3, 'cols' => 60]
        );
        $mform->setType('opener', PARAM_RAW);
        $mform->addHelpButton('opener', 'profile_opener', 'local_ai_task_guide');

        // No "Pruefen & verbessern"-Werkzeug for this field — that tool stays
        // exclusive to the Aufgabenprompt (Issue #62 acceptance criterion).
        $mform->addElement(
            'textarea',
            'summaryfocus',
            get_string('profile_summaryfocus', 'local_ai_task_guide'),
            ['rows' => 3, 'cols' => 60]
        );
        $mform->setType('summaryfocus', PARAM_RAW);
        $mform->addHelpButton('summaryfocus', 'profile_summaryfocus', 'local_ai_task_guide');

        $mform->addElement('select', 'uploadmode', get_string('profile_uploadmode', 'local_ai_task_guide'), [
            aufgabenprofil::UPLOADMODE_OFF => get_string('profile_uploadmode_off', 'local_ai_task_guide'),
            aufgabenprofil::UPLOADMODE_IMAGES => get_string('profile_uploadmode_images', 'local_ai_task_guide'),
            aufgabenprofil::UPLOADMODE_FILES => get_string('profile_uploadmode_files', 'local_ai_task_guide'),
        ]);
        $mform->setType('uploadmode', PARAM_ALPHA);
        $mform->addHelpButton('uploadmode', 'profile_uploadmode', 'local_ai_task_guide');

        $mform->addElement(
            'advcheckbox',
            'mathmode',
            get_string('profile_otheroptions', 'local_ai_task_guide'),
            get_string('profile_mathmode', 'local_ai_task_guide')
        );
        $mform->setType('mathmode', PARAM_BOOL);
        $mform->addHelpButton('mathmode', 'profile_mathmode', 'local_ai_task_guide');

        $this->add_action_buttons();
    }

    /**
     * Show a valid fallback for legacy free-text avatar values.
     *
     * @return \stdClass
     */
    protected function get_default_data() {
        $data = parent::get_default_data();
        if (isset($data->icon) && !array_key_exists($data->icon, avatar_library::get_options())) {
            $data->icon = avatar_library::resolve($data->icon);
        }

        return $data;
    }

    /**
     * Re-attach the "status" validation error to the "prompt" field.
     *
     * The persistent's validate_status() rejects an empty Aufgabenprompt while
     * the profile is active, but "status" is not a field of this form (see
     * $foreignfields), so {@see \core\form\persistent::validation()} would
     * attach that error to a non-existent element and it would be silently
     * dropped — submitting an empty prompt for an active profile then produced
     * neither a success nor an error message.
     *
     * @param array $data Submitted form data.
     * @param array $files Submitted files.
     * @param array $errors Validation errors collected so far, keyed by field name.
     * @return array Additional errors (always empty; $errors is amended in place).
     */
    protected function extra_validation($data, $files, array &$errors): array {
        if (isset($errors['status'])) {
            $errors['prompt'] = $errors['status'];
            unset($errors['status']);
        }

        return [];
    }
}
