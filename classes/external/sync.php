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
use mod_collabspace\local\presence;
use mod_collabspace\local\session;
use mod_collabspace\local\sync as worker;

/**
 * Sends own changes and returns those of the others.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'roomid' => new external_value(PARAM_INT, 'Workspace'),
            'client' => new external_value(PARAM_INT, 'Yjs client id of the browser'),
            'seq' => new external_value(PARAM_INT, 'Last known step', VALUE_DEFAULT, 0),
            'update' => new external_value(PARAM_RAW, 'Own changes as base64', VALUE_DEFAULT, ''),
            'relay' => new external_value(PARAM_BOOL, 'Holds changes of others who could not save them', VALUE_DEFAULT, false),
            'pastes' => new external_multiple_structure(new external_single_structure([
                'chars' => new external_value(PARAM_INT, 'Characters'),
                'inside' => new external_value(PARAM_BOOL, 'Copied from the same workspace'),
            ]), 'Large insertions', VALUE_DEFAULT, []),
            'state' => new external_value(PARAM_RAW, 'Cursor and other passing state as JSON', VALUE_DEFAULT, ''),
            'messages' => new external_multiple_structure(new external_single_structure([
                'to' => new external_value(PARAM_INT, 'Client id of the receiver'),
                'data' => new external_value(PARAM_RAW, 'Text of the message'),
            ]), 'Messages for a direct connection', VALUE_DEFAULT, []),
            'owners' => new external_value(PARAM_INT, 'Number of known owners', VALUE_DEFAULT, 0),
            'card' => new external_value(PARAM_INT, 'Last known card of the tutor', VALUE_DEFAULT, 0),
            'leave' => new external_value(PARAM_BOOL, 'The page is being closed', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Sends own changes and returns those of the others.
     *
     * @param int $roomid the workspace
     * @param int $client id of the browser
     * @param int $seq last known step
     * @param string $update own changes as base64
     * @param bool $relay holds changes of others
     * @param array $pastes large insertions
     * @param string $state passing state as JSON
     * @param array $messages messages for a direct connection
     * @param int $owners number of known owners
     * @param int $card last known card
     * @param bool $leave the page is being closed
     * @return array
     */
    public static function execute(
        int $roomid,
        int $client,
        int $seq,
        string $update,
        bool $relay,
        array $pastes,
        string $state,
        array $messages,
        int $owners,
        int $card,
        bool $leave
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), ['roomid' => $roomid, 'client' => $client, 'seq' => $seq,
            'update' => $update, 'relay' => $relay, 'pastes' => $pastes, 'state' => $state, 'messages' => $messages,
            'owners' => $owners,
            'card' => $card, 'leave' => $leave]);
        [$room, $access] = self::enter($params['roomid']);
        if ($params['client'] < 1 || $params['client'] > 0xffffffff) {
            throw new \invalid_parameter_exception('Unknown client');
        }
        $session = new session($room, $access);
        $sync = new worker($room, $access);
        $result = ['status' => 'none', 'missing' => []];
        if ($params['update'] !== '') {
            $result = $sync->push(self::bytes($params['update']), $params['relay'], $params['pastes']);
        }
        $missing = [];
        foreach ($result['missing'] as $id => $clock) {
            $missing[] = ['client' => $id, 'clock' => $clock];
        }
        $presence = new presence($room->id());
        if ($params['leave']) {
            $presence->leave($params['client'], $access->userid);
        } else if ($access->can_edit($room) || $access->facilitates()) {
            // A class that only watches is not listed: 200 people would otherwise read and write the entries of all others.
            $presence->announce($params['client'], ['user' => $access->userid, 'edit' => $access->can_edit($room),
                'teacher' => $access->facilitates(), 'state' => $params['state'], 'out' => $params['messages']]);
        }
        return ['status' => $result['status'], 'missing' => $missing] + $sync->pull($params['seq'])
            + $session->others($params['client'], $params['owners']) + $session->owners($params['owners'])
            + ['cards' => $session->cards($params['card']), 'info' => json_encode($session->info())];
    }

    /**
     * Name, picture and colour of a person.
     *
     * @return external_single_structure
     */
    private static function person(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'User'),
            'name' => new external_value(PARAM_RAW, 'Name, plain text'),
            'initials' => new external_value(PARAM_RAW, 'Initials, plain text'),
            'picture' => new external_value(PARAM_RAW, 'Address of the picture, empty if there is none'),
            'colour' => new external_value(PARAM_INT, 'Number of the colour'),
        ]);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'none, saved, missing or refused'),
            'missing' => new external_multiple_structure(new external_single_structure([
                'client' => new external_value(PARAM_INT, 'Client id'),
                'clock' => new external_value(PARAM_INT, 'What the server has of it'),
            ])),
            'steps' => new external_multiple_structure(new external_value(PARAM_RAW, 'Update as base64')),
            'seq' => new external_value(PARAM_INT, 'Number of the last step in this answer'),
            'more' => new external_value(PARAM_BOOL, 'There are further steps'),
            'peers' => new external_multiple_structure(new external_single_structure([
                'client' => new external_value(PARAM_INT, 'Client id'),
                'user' => new external_value(PARAM_INT, 'User'),
                'edit' => new external_value(PARAM_BOOL, 'May change the workspace'),
                'teacher' => new external_value(PARAM_BOOL, 'Is a teacher'),
                'state' => new external_value(PARAM_RAW, 'Passing state as JSON'),
                'messages' => new external_multiple_structure(new external_single_structure([
                    'number' => new external_value(PARAM_INT, 'Number of the message'),
                    'data' => new external_value(PARAM_RAW, 'Text of the message'),
                ])),
            ])),
            'people' => new external_multiple_structure(self::person()),
            'owners' => new external_multiple_structure(new external_single_structure([
                'client' => new external_value(PARAM_INT, 'Client id'),
                'user' => new external_value(PARAM_INT, 'User'),
            ])),
            'cards' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Card'),
                'content' => new external_value(PARAM_RAW, 'Plain text'),
                'time' => new external_value(PARAM_INT, 'Time'),
            ])),
            'info' => new external_value(PARAM_RAW, 'State of the workspace as JSON'),
        ]);
    }
}
