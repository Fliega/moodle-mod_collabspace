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

namespace mod_collabspace\event;

/**
 * Somebody opened the replay of a workspace.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replay_viewed extends \core\event\base {
    /**
     * Fixed properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'collabspace_rooms';
    }

    /**
     * Event of a workspace.
     *
     * @param \mod_collabspace\local\room $room the workspace
     * @param int $userid who did it, 0 for a scheduled task
     * @return self
     */
    public static function create_from_room(\mod_collabspace\local\room $room, int $userid): self {
        return self::create(['context' => $room->space->context, 'objectid' => $room->id(), 'userid' => $userid]);
    }

    /**
     * Name for people.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_replay_viewed', 'mod_collabspace');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' has opened the replay of the workspace with id '$this->objectid' in the "
            . "activity with course module id '$this->contextinstanceid'.";
    }

    /**
     * Page the event belongs to.
     *
     * @return \core\url
     */
    public function get_url(): \core\url {
        return new \core\url('/mod/collabspace/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Table of the object, for the restore of logs.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'collabspace_rooms', 'restore' => 'collabspace_room'];
    }
}
