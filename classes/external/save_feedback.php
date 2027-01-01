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

namespace mod_collabspace\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_collabspace\local\space;

/**
 * Saves, changes or deletes a comment on a passage.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_feedback extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'roomid' => new external_value(PARAM_INT, 'Workspace'),
            'id' => new external_value(PARAM_INT, 'Comment, 0 for a new one', VALUE_DEFAULT, 0),
            'comment' => new external_value(PARAM_RAW, 'Text, empty to delete', VALUE_DEFAULT, ''),
            'criterion' => new external_value(PARAM_RAW, 'Name of the criterion', VALUE_DEFAULT, ''),
            'anchor' => new external_value(PARAM_RAW, 'Place as JSON', VALUE_DEFAULT, ''),
            'quote' => new external_value(PARAM_RAW, 'Commented passage', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Saves, changes or deletes a comment on a passage.
     *
     * @param int $roomid the workspace
     * @param int $id comment, 0 for a new one
     * @param string $comment text, empty to delete
     * @param string $criterion name of the criterion
     * @param string $anchor place as JSON
     * @param string $quote commented passage
     * @return array
     */
    public static function execute(int $roomid, int $id, string $comment, string $criterion, string $anchor, string $quote): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['roomid' => $roomid, 'id' => $id, 'comment' => $comment,
            'criterion' => $criterion, 'anchor' => $anchor, 'quote' => $quote]);
        [$room, $access] = self::enter($params['roomid'], 'grade');
        $now = space::now();
        $comment = \core_text::substr(trim(fix_utf8($params['comment'])), 0, 5000);
        if ($params['id']) {
            // Colleagues grade together, but each one changes only the own comments.
            $row = $DB->get_record(
                'collabspace_feedback',
                ['id' => $params['id'], 'roomid' => $room->id(), 'userid' => $access->userid],
                '*',
                MUST_EXIST
            );
            if ($comment === '') {
                $DB->delete_records('collabspace_feedback', ['id' => $row->id]);
            } else {
                $DB->update_record('collabspace_feedback', ['id' => $row->id, 'comment' => $comment, 'timemodified' => $now]);
            }
            return ['id' => $row->id];
        }
        if ($comment === '' || strlen($params['anchor']) > 5000 || !is_array(json_decode($params['anchor'], true))) {
            throw new \invalid_parameter_exception('Comment and place are needed');
        }
        $criterion = \core_text::substr(fix_utf8($params['criterion']), 0, 255);
        foreach ($DB->get_records('collabspace_feedback', ['roomid' => $room->id(), 'userid' => $access->userid]) as $row) {
            if ([$row->comment, $row->anchor, $row->criterion] === [$comment, $params['anchor'], $criterion]) {
                // The browser asks again if the first answer was lost on the way.
                return ['id' => $row->id];
            }
        }
        return ['id' => $DB->insert_record('collabspace_feedback', ['roomid' => $room->id(), 'userid' => $access->userid,
            'comment' => $comment, 'criterion' => $criterion, 'anchor' => $params['anchor'],
            'quote' => \core_text::substr(fix_utf8($params['quote']), 0, 300), 'timecreated' => $now, 'timemodified' => $now])];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Comment'),
        ]);
    }
}
