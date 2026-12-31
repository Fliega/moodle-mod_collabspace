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

/**
 * Web services of CollabSpace.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_collabspace_sync' => [
        'classname' => 'mod_collabspace\external\sync',
        'description' => 'Sends own changes and returns those of the others',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/collabspace:edit',
    ],
    'mod_collabspace_history' => [
        'classname' => 'mod_collabspace\external\history',
        'description' => 'Returns the steps of a workspace for the replay',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/collabspace:replay',
    ],
    'mod_collabspace_upload_media' => [
        'classname' => 'mod_collabspace\external\upload_media',
        'description' => 'Saves a picture of a workspace',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/collabspace:edit',
    ],
    'mod_collabspace_room_action' => [
        'classname' => 'mod_collabspace\external\room_action',
        'description' => 'Roles, versions, handing in and other actions in a workspace',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/collabspace:view',
    ],
    'mod_collabspace_overview' => [
        'classname' => 'mod_collabspace\external\overview',
        'description' => 'Returns the state of all workspaces for the class view',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/collabspace:facilitate',
    ],
    'mod_collabspace_ask_tutor' => [
        'classname' => 'mod_collabspace\external\ask_tutor',
        'description' => 'Asks the tutor for a question that helps the group on',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/collabspace:edit',
    ],
    'mod_collabspace_save_feedback' => [
        'classname' => 'mod_collabspace\external\save_feedback',
        'description' => 'Saves or deletes a comment on a passage',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/collabspace:grade',
    ],
    'mod_collabspace_export_assign' => [
        'classname' => 'mod_collabspace\external\export_assign',
        'description' => 'Hands in the work and passes it to the linked assignment',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/collabspace:edit',
    ],
];
