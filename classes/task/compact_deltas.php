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

use mod_collabspace\local\compactor;
use mod_collabspace\local\room;
use mod_collabspace\local\space;

/**
 * Merges the steps of the last days at night.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compact_deltas extends \core\task\scheduled_task {
    /**
     * Name for people.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_compact', 'mod_collabspace');
    }

    /**
     * Runs the task.
     */
    public function execute(): void {
        global $DB;
        $before = space::now() - DAYSECS;
        $sql = 'SELECT DISTINCT r.id, r.collabspaceid
                  FROM {collabspace_rooms} r
                  JOIN {collabspace_deltas} d ON d.roomid = r.id
                 WHERE d.iskeyframe = 0 AND d.timecreated < ?';
        $this->each($DB->get_records_sql($sql, [$before]), function (room $room) use ($before): void {
            $gone = compactor::compact($room, $before);
            mtrace("  Workspace {$room->id()}: {$gone} steps merged");
        });
        $days = (int)get_config('mod_collabspace', 'historydays');
        if ($days > 0) {
            $limit = space::now() - $days * DAYSECS;
            $sql = 'SELECT r.id, r.collabspaceid
                      FROM {collabspace_rooms} r
                      JOIN {collabspace_deltas} d ON d.roomid = r.id
                     WHERE d.iskeyframe = 1 AND d.timecreated < ?
                  GROUP BY r.id, r.collabspaceid
                    HAVING COUNT(d.id) > 1';
            $this->each($DB->get_records_sql($sql, [$limit]), fn(room $room) => compactor::forget($room, $limit));
        }
    }

    /**
     * Does something for each workspace. A fault in one does not stop the others.
     *
     * @param \stdClass[] $rows id and activity of the workspaces
     * @param callable $work gets the workspace
     */
    private function each(array $rows, callable $work): void {
        foreach ($rows as $row) {
            try {
                $work(room::load(space::from_id((int)$row->collabspaceid), (int)$row->id));
            } catch (\Throwable $e) {
                mtrace("  Workspace {$row->id}: " . $e->getMessage());
            }
        }
    }
}
