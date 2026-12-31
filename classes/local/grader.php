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
 * Grading of one person after another.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grader {
    /**
     * Constructor.
     *
     * @param access $access rights of the grader
     */
    public function __construct(
        /** @var access Rights of the grader. */
        private readonly access $access
    ) {
    }

    /**
     * People the grader may see.
     *
     * @return \stdClass[] by id
     */
    public function people(): array {
        $people = $this->access->space->people(0);
        return $this->access->all_groups()
            ? $people
            : array_filter($people, fn($user) => $this->access->sees_person((int)$user->id));
    }

    /**
     * Workspaces a person has worked in or belongs to, the one of the group first.
     *
     * @param int $userid the person
     * @return room[]
     */
    public function rooms(int $userid): array {
        global $DB;
        $space = $this->access->space;
        $rooms = [];
        foreach ($DB->get_records('collabspace_rooms', ['collabspaceid' => $space->id()], 'phase DESC, id') as $record) {
            $room = new room($space, $record);
            if (
                $room->phase() !== room::TEMPLATE && (new access(
                    $space,
                    $userid
                ))->belongs_to($room) && $this->access->can_view($room)
            ) {
                $rooms[] = $room;
            }
        }
        return $rooms;
    }

    /**
     * Rows of the list: characters added, last work, grade and state.
     *
     * @param int[] $userids the people
     * @return \stdClass[] by user
     */
    public function figures(array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $sql = "SELECT f.userid, SUM(f.charsadded) AS added, MAX(f.timecreated) AS last
                  FROM {collabspace_forensics} f
                  JOIN {collabspace_rooms} r ON r.id = f.roomid
                 WHERE r.collabspaceid = :id AND f.userid {$in}
              GROUP BY f.userid";
        $rows = $DB->get_records_sql($sql, $params + ['id' => $this->access->space->id()]);
        $grades = $DB->get_records_select_menu(
            'collabspace_grades',
            "collabspaceid = :id AND grade IS NOT NULL AND userid {$in}",
            $params + ['id' => $this->access->space->id()],
            '',
            'userid, grade'
        );
        $result = [];
        foreach ($userids as $userid) {
            $result[$userid] = (object)['added' => (int)($rows[$userid]->added ?? 0), 'last' => (int)($rows[$userid]->last ?? 0),
                'grade' => isset($grades[$userid]) ? (float)$grades[$userid] : null];
        }
        return $result;
    }

    /**
     * Instance of the rubric for a person.
     *
     * @param int $userid the person
     * @return \gradingform_instance|null null without a rubric
     */
    public function instance(int $userid): ?\gradingform_instance {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $space = $this->access->space;
        if (!(int)$space->record->grade) {
            return null;
        }
        $manager = get_grading_manager($space->context, 'mod_collabspace', 'workspace');
        $controller = $manager->get_active_method() ? $manager->get_active_controller() : null;
        if (!$controller || !$controller->is_form_available()) {
            return null;
        }
        $row = grades::row($space, $userid, $this->access->userid);
        $instance = $controller->get_or_create_instance(
            optional_param('advancedgradinginstanceid', 0, PARAM_INT),
            $this->access->userid,
            $row->id
        );
        $highest = (int)$space->record->grade;
        $instance->get_controller()->set_grade_range(make_grades_menu($highest), $highest > 0);
        return $instance;
    }

    /**
     * Saves what the form has sent.
     *
     * @param \stdClass $data values of the form
     * @param int $userid the person
     * @param room|null $room the workspace, for the whole group
     * @return int number of graded people
     */
    public function save(\stdClass $data, int $userid, ?room $room): int {
        $space = $this->access->space;
        $targets = [$userid];
        if (!empty($data->wholegroup) && $room) {
            $targets = array_unique(array_merge($targets, array_keys($space->people($room->groupid()))));
        }
        foreach ($targets as $target) {
            $grade = null;
            if (!empty($data->advancedgrading)) {
                $instance = $target === $userid ? $this->instance($userid) : $this->fresh_instance($target);
                $grade = $instance->submit_and_get_grade(
                    $data->advancedgrading,
                    grades::row($space, $target, $this->access->userid)->id
                );
                $grade = $grade < 0 ? null : (float)$grade;
            } else if (($data->grade ?? '') !== '' && $data->grade != -1) {
                $grade = (float)unformat_float($data->grade);
            }
            grades::save($space, $target, $this->access->userid, $grade, $data->feedback['text'], (int)$data->feedback['format']);
        }
        return count($targets);
    }

    /**
     * Instance of the rubric for another member of the group.
     *
     * @param int $userid the person
     * @return \gradingform_instance
     */
    private function fresh_instance(int $userid): \gradingform_instance {
        $controller = get_grading_manager($this->access->space->context, 'mod_collabspace', 'workspace')->get_active_controller();
        $highest = (int)$this->access->space->record->grade;
        $controller->set_grade_range(make_grades_menu($highest), $highest > 0);
        return $controller->get_or_create_instance(
            0,
            $this->access->userid,
            grades::row($this->access->space, $userid, $this->access->userid)->id
        );
    }
}
