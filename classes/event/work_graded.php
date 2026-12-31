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
 * Somebody was graded.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class work_graded extends \core\event\base {
    /**
     * Fixed properties.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'collabspace_grades';
    }

    /**
     * Name for people.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_work_graded', 'mod_collabspace');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' has graded the user with id '$this->relateduserid' in the "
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
        return ['db' => 'collabspace_grades', 'restore' => 'collabspace_grade'];
    }
}
