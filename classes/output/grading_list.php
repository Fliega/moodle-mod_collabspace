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

namespace mod_collabspace\output;

use mod_collabspace\local\access;
use mod_collabspace\local\grader;
use mod_collabspace\local\submission;

/**
 * List of the people who can be graded, and the receipts of what was handed in.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grading_list implements \core\output\renderable, \core\output\templatable {
    /** @var int People on one page. */
    private const PERPAGE = 50;

    /**
     * Constructor.
     *
     * @param grader $grader finds people and figures
     * @param access $access rights of the grader
     * @param \stdClass[] $people the people
     */
    public function __construct(
        /** @var grader Finds people and figures. */
        private readonly grader $grader,
        /** @var access Rights of the grader. */
        private readonly access $access,
        /** @var \stdClass[] The people. */
        private readonly array $people
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \core\output\renderer_base $output draws the page numbers
     * @return array
     */
    public function export_for_template(\core\output\renderer_base $output): array {
        global $PAGE;
        $space = $this->access->space;
        $groups = $this->access->visible_groups();
        $group = optional_param('group', 0, PARAM_INT);
        $people = isset($groups[$group]) ? array_intersect_key($this->people, $space->people($group)) : $this->people;
        $number = optional_param('page', 0, PARAM_INT);
        $shown = array_slice($people, max(0, $number) * self::PERPAGE, self::PERPAGE, true);
        $figures = $this->grader->figures(array_map('intval', array_keys($shown)));
        $names = [];
        foreach ($groups as $id => $item) {
            $names[$id] = format_string($item->name, true, ['context' => $space->context, 'escape' => false]);
        }
        $rows = [];
        foreach ($shown as $userid => $user) {
            $figure = $figures[$userid];
            $mine = array_intersect_key($names, array_flip(groups_get_user_groups($space->record->course, $userid)[0] ?? []));
            $rows[] = ['name' => fullname($user), 'picture' => $output->user_picture(
                $user,
                ['size' => 35, 'link' => false, 'alttext' => false]
            ),
                'groups' => implode(', ', $mine), 'added' => $figure->added,
                'last' => $figure->last ? userdate($figure->last, get_string('strftimedatetimeshort', 'langconfig')) : '',
                'grade' => $this->grade($figure->grade), 'url' => $space->url('grading', ['userid' => $userid])->out(false)];
        }
        $filters = [];
        foreach ($names as $id => $name) {
            $filters[] = ['id' => $id, 'name' => $name, 'selected' => $id == $group];
        }
        $url = $space->url('grading', $group ? ['group' => $group] : []);
        return ['rows' => $rows, 'any' => (bool)$rows, 'graded' => (bool)(int)$space->record->grade, 'filters' => $filters,
            'hasgroups' => (bool)$filters, 'action' => (
                new \core\url('/mod/collabspace/grading.php')
            )->out(false), 'cmid' => $space->cm->id,
            'pages' => $output->paging_bar(count($people), max(0, $number), self::PERPAGE, $url), 'receipts' => $this->receipts(),
            'wide' => $PAGE->pagelayout === 'incourse'];
    }

    /**
     * Grade for people.
     *
     * @param float|null $grade the stored value
     * @return string
     */
    private function grade(?float $grade): string {
        $highest = (int)$this->access->space->record->grade;
        if ($grade === null) {
            return '';
        }
        return $highest < 0
            ? (string)(make_grades_menu($highest)[(int)$grade] ?? '')
            : format_float($grade, 2, true, true) . ' / ' . $highest;
    }

    /**
     * Newest receipts.
     *
     * @return array[]
     */
    private function receipts(): array {
        global $DB;
        $space = $this->access->space;
        $sql = 'SELECT p.id, p.roomid, p.userid, p.sha256, p.detail, p.assigncmid, p.timecreated
                  FROM {collabspace_receipts} p
                  JOIN {collabspace_rooms} r ON r.id = p.roomid
                 WHERE r.collabspaceid = ?
              ORDER BY p.timecreated DESC, p.id DESC';
        $rows = [];
        foreach ($DB->get_records_sql($sql, [$space->id()], 0, 100) as $receipt) {
            $room = \mod_collabspace\local\room::load($space, (int)$receipt->roomid);
            if (!$this->access->can_view($room)) {
                continue;
            }
            $rows[] = ['room' => $room->name(), 'when' => userdate(
                $receipt->timecreated,
                get_string('strftimedatetimeshort', 'langconfig')
            ),
                'short' => substr($receipt->sha256, 0, 12), 'delivery' => submission::delivery_text($receipt),
                'url' => $space->url('receipt', ['receipt' => $receipt->id])->out(false)];
        }
        return $rows;
    }
}
