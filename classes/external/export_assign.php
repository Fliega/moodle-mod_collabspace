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
use mod_collabspace\local\submission;

/**
 * Hands in the work and passes it to the linked assignment.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_assign extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'roomid' => new external_value(PARAM_INT, 'Workspace'),
        ]);
    }

    /**
     * Hands in the work and passes it to the linked assignment.
     *
     * @param int $roomid the workspace
     * @return array
     */
    public static function execute(int $roomid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['roomid' => $roomid]);
        [$room, $access] = self::enter($params['roomid'], 'edit');
        $receipt = $access->can_edit($room)
            ? submission::hand_in($room, $access->userid)
            : submission::handed_in_by($room, $access->userid);
        if (!$receipt) {
            throw new \moodle_exception('handinrefused', 'mod_collabspace');
        }
        return ['receipt' => $receipt->id, 'sha256' => $receipt->sha256,
            'url' => $room->space->url('receipt', ['receipt' => $receipt->id])->out(false)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'receipt' => new external_value(PARAM_INT, 'Receipt'),
            'sha256' => new external_value(PARAM_ALPHANUM, 'Checksum'),
            'url' => new external_value(PARAM_URL, 'Page of the receipt'),
        ]);
    }
}
