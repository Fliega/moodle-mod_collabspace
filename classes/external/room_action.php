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
use mod_collabspace\local\actions;
use mod_collabspace\local\session;

/**
 * Changes something about a workspace beside its content.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class room_action extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'roomid' => new external_value(PARAM_INT, 'Workspace'),
            'action' => new external_value(PARAM_ALPHA, 'role, version, unversion, mention, reopen, spotlight or groupphase'),
            'text' => new external_value(PARAM_RAW, 'Role or name of a version', VALUE_DEFAULT, ''),
            'number' => new external_value(PARAM_INT, 'User, version, or 1 for on', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Changes something about a workspace beside its content.
     *
     * @param int $roomid the workspace
     * @param string $action what to do
     * @param string $text role or name of a version
     * @param int $number user, version, or 1 for on
     * @return array
     */
    public static function execute(int $roomid, string $action, string $text, int $number): array {
        $params = self::validate_parameters(self::execute_parameters(), ['roomid' => $roomid, 'action' => $action, 'text' => $text,
            'number' => $number]);
        [$room, $access] = self::enter($params['roomid']);
        (new actions($room, $access))->run($params['action'], $params['text'], $params['number']);
        return ['info' => json_encode((new session($room, $access))->info())];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'info' => new external_value(PARAM_RAW, 'State of the workspace as JSON'),
        ]);
    }
}
