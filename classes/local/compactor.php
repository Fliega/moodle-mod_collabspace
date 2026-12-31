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

use mod_collabspace\local\yjs\update;

/**
 * Merges old steps, so that the table does not grow for ever while the replay keeps working.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class compactor {
    /** @var int Steps within that many seconds become one. */
    private const WINDOW = 60;

    /** @var int Steps that are read at once. */
    private const PORTION = 2000;

    /**
     * Merges the steps of a workspace that are old enough.
     *
     * @param room $room the workspace
     * @param int $before steps before this time are merged
     * @return int number of steps that went away
     */
    public static function compact(room $room, int $before): int {
        global $DB;
        $lock = room::lock('room' . $room->id());
        try {
            $room->record = $DB->get_record('collabspace_rooms', ['id' => $room->id()], '*', MUST_EXIST);
            $room->fold();
            $versions = $DB->get_fieldset_select('collabspace_versions', 'seqnum', 'roomid = ?', [$room->id()]);
            $gone = 0;
            $group = [];
            $after = 0;
            do {
                $where = 'roomid = ? AND iskeyframe = 0 AND timecreated < ? AND seqnum > ?';
                $steps = $DB->get_records_select(
                    'collabspace_deltas',
                    $where,
                    [$room->id(), $before, $after],
                    'seqnum',
                    '*',
                    0,
                    self::PORTION
                );
                foreach ($steps as $step) {
                    $first = reset($group);
                    if ($first && $step->timecreated - $first->timecreated >= self::WINDOW) {
                        $gone += self::merge($group);
                        $group = [];
                    }
                    $group[] = $step;
                    $after = (int)$step->seqnum;
                    if (in_array($step->seqnum, $versions)) {
                        // A named version stays exactly where it was.
                        $gone += self::merge($group);
                        $group = [];
                    }
                }
            } while (count($steps) === self::PORTION);
            return $gone + self::merge($group);
        } finally {
            $lock->release();
        }
    }

    /**
     * Ends the replay of old work: everything before a time becomes one first step.
     *
     * @param room $room the workspace
     * @param int $before the time
     */
    public static function forget(room $room, int $before): void {
        global $DB;
        $lock = room::lock('room' . $room->id());
        try {
            $where = 'roomid = ? AND iskeyframe = 1 AND timecreated < ?';
            $last = $DB->get_field_select('collabspace_deltas', 'MAX(seqnum)', $where, [$room->id(), $before]);
            while (
                $last && $steps = $DB->get_records_select('collabspace_deltas', 'roomid = ? AND seqnum <= ?', [$room->id(),
                $last], 'seqnum', '*', 0, self::PORTION)
            ) {
                if (count($steps) < 2) {
                    break;
                }
                self::merge(array_values($steps));
            }
            $DB->delete_records_select('collabspace_versions', 'roomid = ? AND seqnum < ?', [$room->id(), (int)$last]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Writes several steps as one, in the place of the last.
     *
     * @param \stdClass[] $steps the steps
     * @return int number of steps that went away
     */
    private static function merge(array $steps): int {
        global $DB;
        if (!$steps) {
            return 0;
        }
        $last = array_pop($steps);
        $changes = ['id' => $last->id, 'iskeyframe' => 1];
        if ($steps) {
            $parts = array_map(fn($step) => base64_decode($step->deltablob), array_merge($steps, [$last]));
            $changes['deltablob'] = base64_encode(update::merge($parts));
            $changes['userid'] = count(array_unique(array_column(array_merge($steps, [$last]), 'userid'))) > 1 ? 0 : $last->userid;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('collabspace_deltas', $changes);
        if ($steps) {
            $DB->delete_records_list('collabspace_deltas', 'id', array_column($steps, 'id'));
        }
        $transaction->allow_commit();
        return count($steps);
    }
}
