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
use mod_collabspace\local\media;

/**
 * Saves a picture of a workspace.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_media extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'roomid' => new external_value(PARAM_INT, 'Workspace'),
            'data' => new external_value(PARAM_RAW, 'Picture as base64'),
        ]);
    }

    /**
     * Saves a picture of a workspace.
     *
     * @param int $roomid the workspace
     * @param string $data picture as base64
     * @return array
     */
    public static function execute(int $roomid, string $data): array {
        $params = self::validate_parameters(self::execute_parameters(), ['roomid' => $roomid, 'data' => $data]);
        [$room, $access] = self::enter($params['roomid'], 'edit');
        if (!$access->can_edit($room)) {
            throw new \moodle_exception('readonly', 'mod_collabspace');
        }
        if (strlen($params['data']) > media::MAXBYTES * 1.4) {
            throw new \moodle_exception('picturerefused', 'mod_collabspace', '', display_size(media::MAXBYTES));
        }
        return ['file' => media::save($room, $access->userid, self::bytes($params['data']))];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'file' => new external_value(PARAM_FILE, 'Name of the picture'),
        ]);
    }
}
