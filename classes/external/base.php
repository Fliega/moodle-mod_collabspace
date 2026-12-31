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

use core_external\external_api;
use mod_collabspace\local\access;
use mod_collabspace\local\room;
use mod_collabspace\local\space;

/**
 * What all web services of a workspace have in common.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Opens a workspace for the current user, after all checks.
     *
     * @param int $roomid the workspace
     * @param string $capability what the person needs besides seeing the workspace
     * @return array the workspace and the rights of the person
     */
    protected static function enter(int $roomid, string $capability = 'view'): array {
        global $DB, $USER;
        $space = space::from_id((int)$DB->get_field('collabspace_rooms', 'collabspaceid', ['id' => $roomid], MUST_EXIST));
        self::validate_context($space->context);
        require_capability('mod/collabspace:' . $capability, $space->context);
        $room = room::load($space, $roomid);
        $access = new access($space, (int)$USER->id);
        if (!$access->can_view($room)) {
            throw new \required_capability_exception($space->context, 'mod/collabspace:view', 'nopermissions', '');
        }
        return [$room, $access];
    }

    /**
     * Bytes of a base64 text.
     *
     * @param string $text the text
     * @return string
     */
    protected static function bytes(string $text): string {
        $bytes = base64_decode($text, true);
        if ($bytes === false) {
            throw new \invalid_parameter_exception('Not base64');
        }
        return $bytes;
    }
}
