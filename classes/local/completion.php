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
 * Completion by amount of work.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class completion {
    /**
     * What a person has added in all workspaces of an activity.
     *
     * @param int $collabspaceid the activity
     * @param int $userid the person
     * @return int
     */
    public static function added(int $collabspaceid, int $userid): int {
        global $DB;
        $sql = 'SELECT COALESCE(SUM(f.charsadded), 0)
                  FROM {collabspace_forensics} f
                  JOIN {collabspace_rooms} r ON r.id = f.roomid
                 WHERE r.collabspaceid = ? AND f.userid = ?';
        return (int)$DB->get_field_sql($sql, [$collabspaceid, $userid]);
    }

    /**
     * Marks the activity as complete once there is enough work.
     *
     * @param space $space the activity
     * @param int $userid the person
     */
    public static function check(space $space, int $userid): void {
        global $CFG;
        $need = (int)$space->record->completionedits;
        if (!$need || (int)$space->cm->completion !== COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        require_once($CFG->libdir . '/completionlib.php');
        $info = new \completion_info($space->cm->get_course());
        if ($info->is_enabled($space->cm) && self::added($space->id(), $userid) >= $need) {
            $info->update_state($space->cm, COMPLETION_COMPLETE, $userid);
        }
    }
}
