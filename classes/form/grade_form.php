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

namespace mod_collabspace\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Grade and feedback for one person or a whole group.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade_form extends \moodleform {
    /**
     * Fields of the form.
     */
    protected function definition(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/gradelib.php');
        $mform = $this->_form;
        ['space' => $space, 'instance' => $instance, 'group' => $group] = $this->_customdata;
        $mform->addElement('hidden', 'id', $space->cm->id);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'userid');
        $mform->setType('userid', PARAM_INT);
        $grade = (int)$space->record->grade;
        if ($instance) {
            $mform->addElement('grading', 'advancedgrading', get_string('gradenoun'), ['gradinginstance' => $instance]);
        } else if ($grade > 0) {
            $mform->addElement('text', 'grade', get_string('gradeoutof', 'mod_collabspace', $grade), ['size' => 6]);
            $mform->setType('grade', PARAM_RAW_TRIMMED);
        } else if ($grade < 0) {
            $mform->addElement(
                'select',
                'grade',
                get_string('gradenoun'),
                [-1 => get_string('nograde')] + make_grades_menu($grade)
            );
            $mform->setType('grade', PARAM_INT);
        }
        $mform->addElement('editor', 'feedback', get_string('feedback'), ['rows' => 12], ['maxfiles' => 0, 'autosave' => false]);
        $mform->setType('feedback', PARAM_RAW);
        if ($group) {
            $mform->addElement('advcheckbox', 'wholegroup', '', get_string('wholegroup', 'mod_collabspace', $group));
        }
        $buttons = [$mform->createElement('submit', 'save', get_string('savechanges')),
            $mform->createElement('submit', 'savenext', get_string('savenext', 'mod_collabspace'))];
        $mform->addGroup($buttons, 'buttons', '', ' ', false);
        $mform->closeHeaderBefore('buttons');
    }

    /**
     * Checks the grade.
     *
     * @param array $data values of the form
     * @param array $files files of the form
     * @return string[] faults by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $highest = (int)$this->_customdata['space']->record->grade;
        if ($highest > 0 && ($data['grade'] ?? '') !== '') {
            $grade = unformat_float($data['grade'], true);
            if ($grade === false || $grade === null || $grade < 0 || $grade > $highest) {
                $errors['grade'] = get_string('error_grade', 'mod_collabspace', $highest);
            }
        }
        return $errors;
    }
}
