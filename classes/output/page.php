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

namespace mod_collabspace\output;

use mod_collabspace\local\access;
use mod_collabspace\local\room;
use mod_collabspace\local\space;

/**
 * What all pages of an activity have in common: login, rights, title and address.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /** @var space The activity. */
    public readonly space $space;

    /** @var access Rights of the current user. */
    public readonly access $access;

    /** @var room|null The workspace of the page. */
    public ?room $room = null;

    /**
     * Checks the rights and sets up the page. The page itself has checked the login.
     *
     * @param \cm_info $cm the activity
     * @param string $name name of the file without the ending
     * @param string $capability what the person needs
     */
    public function __construct(
        \cm_info $cm,
        /** @var string Name of the file without the ending. */
        private readonly string $name,
        string $capability
    ) {
        global $PAGE, $USER;
        $this->space = space::from_cmid((int)$cm->id);
        require_capability('mod/collabspace:' . $capability, $this->space->context);
        $this->access = new access($this->space, (int)$USER->id);
        $PAGE->set_url($this->space->url($name));
        $PAGE->set_context($this->space->context);
        $PAGE->set_pagelayout('incourse');
        $PAGE->add_body_class('csp-page');
        $PAGE->set_heading(format_string($PAGE->course->fullname, true, ['context' => $this->space->context]));
        $this->title();
    }

    /**
     * Sets the title.
     *
     * @param string $text what the page shows, empty for the activity itself
     */
    public function title(string $text = ''): void {
        global $PAGE;
        $PAGE->set_title(implode(': ', array_filter([$text, $this->space->name(), $PAGE->course->shortname])));
        // Pages with a tab of their own are in the path already.
        if ($text !== '' && in_array($this->name, ['replay', 'receipt'], true)) {
            $PAGE->navbar->add($text);
        }
        if ($this->name !== 'view') {
            // The description belongs to the first page.
            $PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);
        }
    }

    /**
     * Opens a workspace that is named in the address, after checking the rights.
     *
     * @param int $roomid the workspace
     * @return room
     */
    public function open(int $roomid): room {
        global $PAGE;
        $room = room::load($this->space, $roomid);
        if (!$this->access->can_view($room)) {
            throw new \required_capability_exception($this->space->context, 'mod/collabspace:view', 'nopermissions', '');
        }
        $PAGE->set_url($this->space->url($this->name, ['room' => $roomid]));
        return $this->room = $room;
    }
}
