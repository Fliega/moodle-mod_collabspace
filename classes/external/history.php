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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_collabspace\event\replay_viewed;

/**
 * Returns the steps of a workspace for the replay.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'roomid' => new external_value(PARAM_INT, 'Workspace'),
            'after' => new external_value(PARAM_INT, 'Last known step', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns the steps of a workspace for the replay.
     *
     * @param int $roomid the workspace
     * @param int $after last known step
     * @return array
     */
    public static function execute(int $roomid, int $after): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['roomid' => $roomid, 'after' => $after]);
        [$room] = self::enter($params['roomid'], 'replay');
        if (!$params['after']) {
            replay_viewed::create_from_room($room, (int)$USER->id)->trigger();
        }
        $steps = [];
        $size = 0;
        $last = $params['after'];
        foreach ($room->steps($last, 1000) as $step) {
            $size += strlen($step->deltablob);
            if ($size > 3000000 && $steps) {
                break;
            }
            $last = (int)$step->seqnum;
            $steps[] = ['seq' => $last, 'user' => $step->userid, 'time' => $step->timecreated, 'data' => $step->deltablob];
        }
        $versions = [];
        foreach ($DB->get_records('collabspace_versions', ['roomid' => $room->id()], 'seqnum') as $version) {
            $versions[] = ['id' => $version->id, 'name' => $version->name, 'seq' => $version->seqnum];
        }
        return ['steps' => $steps, 'more' => $last < (int)$room->record->headseq, 'versions' => $versions];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'steps' => new external_multiple_structure(new external_single_structure([
                'seq' => new external_value(PARAM_INT, 'Number'),
                'user' => new external_value(PARAM_INT, 'Who saved it, 0 for several people'),
                'time' => new external_value(PARAM_INT, 'Time'),
                'data' => new external_value(PARAM_RAW, 'Update as base64'),
            ])),
            'more' => new external_value(PARAM_BOOL, 'There are further steps'),
            'versions' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Version'),
                'name' => new external_value(PARAM_RAW, 'Name, plain text'),
                'seq' => new external_value(PARAM_INT, 'Step'),
            ])),
        ]);
    }
}
