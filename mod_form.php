<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Settings of an activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_collabspace\local\presets;
use mod_collabspace\local\space;

/**
 * Form with the settings of an activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_collabspace_mod_form extends moodleform_mod {
    /**
     * Fields of the form.
     */
    public function definition(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'workspaceheader', get_string('workspace', 'mod_collabspace'));
        $mform->setExpanded('workspaceheader');
        $this->add_mode();
        $mform->addElement('date_time_selector', 'timelock', get_string('timelock', 'mod_collabspace'), ['optional' => true]);
        $mform->addHelpButton('timelock', 'timelock', 'mod_collabspace');
        $mform->addElement(
            'advcheckbox',
            'voice',
            get_string('voice', 'mod_collabspace'),
            get_string('voice_label', 'mod_collabspace')
        );
        $mform->setDefault('voice', 1);
        $mform->addHelpButton('voice', 'voice', 'mod_collabspace');

        $mform->addElement('header', 'teamworkheader', get_string('teamwork', 'mod_collabspace'));
        $mform->addElement(
            'advcheckbox',
            'jigsaw',
            get_string('jigsaw', 'mod_collabspace'),
            get_string('jigsaw_label', 'mod_collabspace')
        );
        $mform->addHelpButton('jigsaw', 'jigsaw', 'mod_collabspace');
        $mform->addElement('date_time_selector', 'phaseend', get_string('phaseend', 'mod_collabspace'), ['optional' => true]);
        $mform->addHelpButton('phaseend', 'phaseend', 'mod_collabspace');
        $mform->hideIf('phaseend', 'jigsaw');
        $mform->addElement('textarea', 'roles', get_string('roles', 'mod_collabspace'), ['rows' => 5, 'cols' => 50]);
        // The names are plain text and escaped wherever they appear. PARAM_TEXT would cut "p<0.05".
        $mform->setType('roles', PARAM_RAW);
        $mform->addHelpButton('roles', 'roles', 'mod_collabspace');
        $mform->hideIf('roles', 'editormode', 'neq', 'doc');

        $mform->addElement('header', 'tutorheader', get_string('tutor', 'mod_collabspace'));
        $mform->addElement(
            'advcheckbox',
            'tutor',
            get_string('tutor', 'mod_collabspace'),
            get_string('tutor_label', 'mod_collabspace')
        );
        $mform->addHelpButton('tutor', 'tutor', 'mod_collabspace');
        $mform->addElement(
            'textarea',
            'tutorhint',
            get_string('tutorhint', 'mod_collabspace'),
            ['rows' => 3, 'cols' => 50, 'maxlength' => 2000]
        );
        $mform->setType('tutorhint', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('tutorhint', 'tutorhint', 'mod_collabspace');
        $mform->hideIf('tutorhint', 'tutor');

        $mform->addElement('header', 'handinheader', get_string('handin', 'mod_collabspace'));
        $mform->addElement('select', 'assigncmid', get_string('assigncmid', 'mod_collabspace'), $this->assignments());
        $mform->addHelpButton('assigncmid', 'assigncmid', 'mod_collabspace');
        $text = get_string('autosubmit_label', 'mod_collabspace');
        $mform->addElement('advcheckbox', 'autosubmit', get_string('autosubmit', 'mod_collabspace'), $text);
        $mform->hideIf('autosubmit', 'timelock[enabled]');

        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Kind of workspace and what it starts with.
     */
    private function add_mode(): void {
        global $DB;
        $mform = $this->_form;
        $choices = [];
        foreach (space::MODES as $mode) {
            $label = \core\output\html_writer::span(get_string('mode_' . $mode, 'mod_collabspace'), 'csp-choice-name')
                . \core\output\html_writer::span(get_string('mode_' . $mode . '_text', 'mod_collabspace'), 'csp-choice-text');
            $choices[] = $mform->createElement(
                'radio',
                'editormode',
                '',
                $label,
                $mode,
                ['class' => 'csp-choice csp-choice-' . $mode]
            );
        }
        $mform->addGroup($choices, 'modegroup', get_string('editormode', 'mod_collabspace'), '', false);
        $mform->setDefault('editormode', 'doc');
        if ($this->_instance && $DB->record_exists('collabspace_rooms', ['collabspaceid' => $this->_instance])) {
            $mform->freeze('modegroup');
            $mform->addElement('static', 'modefixed', '', get_string('modefixed', 'mod_collabspace'));
        }
        if (!$this->_instance) {
            foreach (presets::NAMES as $mode => $names) {
                $options = [];
                foreach ($names as $name) {
                    $options[$name] = get_string("start_{$name}", 'mod_collabspace');
                }
                $mform->addElement('select', 'preset_' . $mode, get_string('preset', 'mod_collabspace'), $options);
                $mform->hideIf('preset_' . $mode, 'editormode', 'neq', $mode);
                $mform->addHelpButton('preset_' . $mode, 'preset', 'mod_collabspace');
            }
        }
        $languages = [
            'python' => 'Python',
            'javascript' => 'JavaScript',
            'html' => 'HTML',
            'css' => 'CSS',
            'sql' => 'SQL',
            'latex' => 'LaTeX',
        ];
        $mform->addElement('select', 'language', get_string('language', 'mod_collabspace'), $languages);
        $mform->hideIf('language', 'editormode', 'neq', 'code');
    }

    /**
     * Assignments of the course that take files.
     *
     * @return string[] names by course module
     */
    private function assignments(): array {
        global $DB;
        $options = [0 => get_string('noassignment', 'mod_collabspace')];
        $select = "assignment = ? AND plugin = 'file' AND subtype = 'assignsubmission' AND name = 'enabled' AND "
            . $DB->sql_compare_text('value') . ' = ?';
        foreach (get_fast_modinfo($this->current->course)->get_instances_of('assign') as $cm) {
            if ($DB->record_exists_select('assign_plugin_config', $select, [$cm->instance, '1'])) {
                $options[$cm->id] = $cm->get_formatted_name();
            }
        }
        return $options;
    }

    /**
     * Fills in the stored settings.
     *
     * @param array $values values of the form
     */
    public function data_preprocessing(&$values): void {
        parent::data_preprocessing($values);
        if (!empty($values['workflowconfig'])) {
            $config = (array)space::decode_config($values['workflowconfig']);
            $config['roles'] = implode("\n", $config['roles']);
            $values = array_merge($values, $config);
        }
        $suffix = $this->get_suffix();
        $values['completionedits' . $suffix] = $values['completionedits'] ?? 0;
        $values['completioneditsenabled' . $suffix] = empty($values['completionedits']) ? 0 : 1;
    }

    /**
     * Fields of the own condition for completion.
     *
     * @return string[]
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $enabled = 'completioneditsenabled' . $suffix;
        $number = 'completionedits' . $suffix;
        $fields = [
            $mform->createElement('checkbox', $enabled, '', get_string('completionedits', 'mod_collabspace')),
            $mform->createElement('text', $number, get_string('completionedits_number', 'mod_collabspace'), ['size' => 6]),
        ];
        $mform->setType($number, PARAM_INT);
        $mform->addGroup($fields, 'completioneditsgroup' . $suffix, '', ' ', false);
        $mform->hideIf($number, $enabled);
        return ['completioneditsgroup' . $suffix];
    }

    /**
     * True if the own condition is used.
     *
     * @param array $data values of the form
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        return !empty($data['completioneditsenabled' . $suffix]) && (int)($data['completionedits' . $suffix] ?? 0) > 0;
    }

    /**
     * Values without a condition that was switched off.
     *
     * @param \stdClass $data values of the form
     */
    public function data_postprocessing($data): void {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $automatic = ($data->{'completion' . $suffix} ?? 0) == COMPLETION_TRACKING_AUTOMATIC;
            if (!$automatic || empty($data->{'completioneditsenabled' . $suffix})) {
                $data->{'completionedits' . $suffix} = 0;
            }
        }
    }

    /**
     * Checks the values.
     *
     * @param array $data values of the form
     * @param array $files files of the form
     * @return string[] faults by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $both = !empty($data['jigsaw']) && !empty($data['phaseend']) && !empty($data['timelock']);
        if ($both && $data['phaseend'] >= $data['timelock']) {
            $errors['phaseend'] = get_string('error_dates', 'mod_collabspace');
        }
        if (count(array_filter(array_map('trim', preg_split('/\R/u', $data['roles'] ?? '')))) > 8) {
            $errors['roles'] = get_string('error_roles', 'mod_collabspace');
        }
        $suffix = $this->get_suffix();
        if (!empty($data['completioneditsenabled' . $suffix]) && (int)($data['completionedits' . $suffix] ?? 0) < 1) {
            $errors['completioneditsgroup' . $suffix] = get_string('error_completionedits', 'mod_collabspace');
        }
        return $errors;
    }
}
