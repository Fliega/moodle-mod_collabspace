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

namespace mod_collabspace\task;

use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\local\submission;

/**
 * Starts group phases and hands in work when its time has come.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_schedule extends \core\task\scheduled_task {
    /**
     * Name for people.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_schedule', 'mod_collabspace');
    }

    /**
     * Runs the task.
     */
    public function execute(): void {
        global $DB;
        $now = space::now();
        $select = 'phase = ? AND phaseend > 0 AND phaseend <= ?';
        foreach ($DB->get_records_select('collabspace', $select, [space::ALONE, $now], 'id', 'id') as $row) {
            $this->guard((int)$row->id, function (space $space): void {
                $space->start_group_phase();
                // The first student does not have to wait until the drafts are joined.
                foreach ($space->groupmode() === NOGROUPS ? [0] : array_keys($space->groups()) as $groupid) {
                    room::open($space, space::TOGETHER, (int)$groupid, 0);
                }
            });
        }
        $sql = 'SELECT DISTINCT c.id
                  FROM {collabspace} c
                  JOIN {collabspace_rooms} r ON r.collabspaceid = c.id
                 WHERE c.timelock > 0 AND c.timelock <= ? AND r.frozen = 0 AND r.phase = ? AND r.timeedited > 0';
        foreach ($DB->get_records_sql($sql, [$now, space::TOGETHER]) as $row) {
            $this->guard((int)$row->id, function (space $space) use ($DB): void {
                if (!$space->config->autosubmit) {
                    return;
                }
                $key = ['collabspaceid' => $space->id(), 'phase' => space::TOGETHER, 'frozen' => 0];
                foreach ($DB->get_records('collabspace_rooms', $key) as $record) {
                    if (submission::hand_in(new room($space, $record), 0)) {
                        mtrace("  Workspace {$record->id} was handed in");
                    }
                }
            });
        }
    }

    /**
     * Does something for an activity. A fault in one does not stop the others.
     *
     * @param int $id the activity
     * @param callable $work gets the activity
     */
    private function guard(int $id, callable $work): void {
        try {
            $work(space::from_id($id));
        } catch (\Throwable $e) {
            mtrace("  Activity {$id}: " . $e->getMessage());
        }
    }
}
