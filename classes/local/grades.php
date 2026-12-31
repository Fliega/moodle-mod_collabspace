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

namespace mod_collabspace\local;

/**
 * Grades of the people in an activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grades {
    /**
     * Row with the grade of a person. The rubric needs its id, so it is created when somebody starts to grade.
     *
     * @param space $space the activity
     * @param int $userid the person
     * @param int $graderid who grades, 0 to only look
     * @return \stdClass|null
     */
    public static function row(space $space, int $userid, int $graderid = 0): ?\stdClass {
        global $DB;
        $key = ['collabspaceid' => $space->id(), 'userid' => $userid];
        $row = $DB->get_record('collabspace_grades', $key);
        if (!$row && $graderid) {
            $lock = room::lock('grade' . implode('_', $key));
            try {
                if (!$DB->record_exists('collabspace_grades', $key)) {
                    $DB->insert_record('collabspace_grades', $key + ['grade' => null, 'feedback' => null,
                        'feedbackformat' => FORMAT_HTML,
                        'grader' => $graderid, 'timecreated' => space::now(), 'timemodified' => space::now()]);
                }
            } finally {
                $lock->release();
            }
            $row = $DB->get_record('collabspace_grades', $key, '*', MUST_EXIST);
        }
        return $row ?: null;
    }

    /**
     * Saves a grade and passes it to the gradebook.
     *
     * @param space $space the activity
     * @param int $userid the person
     * @param int $graderid who grades
     * @param float|null $grade the grade, null for none
     * @param string $feedback text for the person
     * @param int $format format of the text
     */
    public static function save(space $space, int $userid, int $graderid, ?float $grade, string $feedback, int $format): void {
        global $DB;
        $row = self::row($space, $userid, $graderid);
        $DB->update_record('collabspace_grades', ['id' => $row->id, 'grade' => $grade, 'feedback' => $feedback,
            'feedbackformat' => $format,
            'grader' => $graderid, 'timemodified' => space::now()]);
        collabspace_update_grades($space->record, $userid);
        \mod_collabspace\event\work_graded::create([
            'context' => $space->context,
            'objectid' => $row->id,
            'relateduserid' => $userid,
        ])->trigger();
    }

    /**
     * Deletes what graders have chosen in the rubric.
     *
     * @param int $collabspaceid the activity
     * @param \core\context\module $context its context
     * @param int $userid one person, 0 for everybody
     */
    public static function delete_fillings(int $collabspaceid, \core\context\module $context, int $userid = 0): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager($context, 'mod_collabspace', 'workspace');
        $controller = $manager->get_active_method() ? $manager->get_active_controller() : null;
        $key = ['collabspaceid' => $collabspaceid] + ($userid ? ['userid' => $userid] : []);
        foreach ($controller ? $DB->get_records('collabspace_grades', $key, '', 'id') : [] as $row) {
            foreach ($controller->get_active_instances($row->id) as $instance) {
                $instance->cancel();
            }
        }
    }

    /**
     * Grades in the form of the gradebook.
     *
     * @param int $collabspaceid the activity
     * @param int $userid one person, 0 for everybody
     * @return \stdClass[] by user
     */
    public static function for_gradebook(int $collabspaceid, int $userid = 0): array {
        global $DB;
        $grades = [];
        $key = ['collabspaceid' => $collabspaceid] + ($userid ? ['userid' => $userid] : []);
        foreach ($DB->get_records('collabspace_grades', $key) as $row) {
            $grades[$row->userid] = (object)['userid' => $row->userid, 'rawgrade' => $row->grade, 'feedback' => $row->feedback,
                'feedbackformat' => $row->feedbackformat, 'usermodified' => $row->grader, 'dategraded' => $row->timemodified];
        }
        return $grades;
    }

    /**
     * True if a person may see the comments on the own work: once the grade is there and not hidden.
     *
     * @param space $space the activity
     * @param int $userid the person
     * @return bool
     */
    public static function released(space $space, int $userid): bool {
        global $CFG;
        if (!(int)$space->record->grade) {
            return true;
        }
        $row = self::row($space, $userid);
        if (!$row || $row->grade === null) {
            return false;
        }
        require_once($CFG->libdir . '/gradelib.php');
        $info = grade_get_grades($space->record->course, 'mod', 'collabspace', $space->id(), $userid);
        $grade = $info->items[0]->grades[$userid] ?? null;
        return $grade && !$grade->hidden && empty($info->items[0]->hidden);
    }

    /**
     * Grade and feedback as the person sees them.
     *
     * @param space $space the activity
     * @param int $userid the person
     * @return array|null null as long as there is nothing to see
     */
    public static function result(space $space, int $userid): ?array {
        if (!(int)$space->record->grade || !self::released($space, $userid)) {
            return null;
        }
        $row = self::row($space, $userid);
        $info = grade_get_grades($space->record->course, 'mod', 'collabspace', $space->id(), $userid);
        $options = ['context' => $space->context];
        return ['grade' => $info->items[0]->grades[$userid]->str_long_grade,
            'feedback' => format_text((string)$row->feedback, (int)$row->feedbackformat, $options)];
    }

    /**
     * Comments on passages of a workspace that a person may read.
     *
     * @param room $room the workspace
     * @param access $access rights of the person
     * @return \stdClass[]
     */
    public static function feedback(room $room, access $access): array {
        global $DB;
        if (!$access->can('grade') && !($access->belongs_to($room) && self::released($room->space, $access->userid))) {
            return [];
        }
        return $DB->get_records('collabspace_feedback', ['roomid' => $room->id()], 'timecreated, id');
    }

    /**
     * Criteria of the rubric or marking guide, by id.
     *
     * @param space $space the activity
     * @return string[]
     */
    public static function criteria(space $space): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager($space->context, 'mod_collabspace', 'workspace');
        $controller = $manager->get_active_method() ? $manager->get_active_controller() : null;
        if (!$controller || !$controller->is_form_available()) {
            return [];
        }
        $definition = $controller->get_definition();
        $criteria = [];
        foreach ($definition->rubric_criteria ?? $definition->guide_criteria ?? [] as $id => $criterion) {
            $name = $criterion['shortname'] ?? $criterion['description'] ?? '';
            $criteria[$id] = shorten_text(trim(html_to_text($name, 0, false)), 80);
        }
        return $criteria;
    }
}
