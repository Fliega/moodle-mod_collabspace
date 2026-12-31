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
 * Links to the other workspaces a person may open.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class switcher implements \core\output\renderable, \core\output\templatable {
    /** @var int Links in the menu. */
    private const MAXLINKS = 60;

    /**
     * Constructor.
     *
     * @param room $room the open workspace
     * @param access $access rights of the current user
     */
    public function __construct(
        /** @var room The open workspace. */
        private readonly room $room,
        /** @var access Rights of the current user. */
        private readonly access $access
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \core\output\renderer_base $output not used
     * @return array
     */
    public function export_for_template(\core\output\renderer_base $output): array {
        $space = $this->room->space;
        $links = [];
        $phase = $space->phase();
        if ($phase === space::TOGETHER) {
            foreach (array_slice($this->access->visible_groups(), 0, self::MAXLINKS, true) as $group) {
                $links[] = ['name' => format_string($group->name, true, ['context' => $space->context, 'escape' => false]),
                    'url' => $space->url('view', ['group' => $group->id])->out(false),
                    'current' => $this->room->phase() === $phase && (int)$group->id === $this->room->groupid()];
            }
        }
        $draft = $this->draft();
        return [
            'links' => count($links) > 1 || $links && !$links[0]['current'] ? $links : [],
            'draft' => $draft,
            'any' => count($links) > 1 || $draft,
        ];
    }

    /**
     * Address of the own work of the first phase, or of the group workspace if that work is open.
     *
     * @return array|null
     */
    private function draft(): ?array {
        global $DB;
        $space = $this->room->space;
        if (!$space->config->jigsaw || $space->phase() !== space::TOGETHER) {
            return null;
        }
        if ($this->room->phase() === space::ALONE) {
            return ['url' => $space->url()->out(false), 'name' => get_string('backtogroup', 'mod_collabspace')];
        }
        $key = ['collabspaceid' => $space->id(), 'phase' => space::ALONE, 'groupid' => 0, 'userid' => $this->access->userid];
        $id = $DB->get_field('collabspace_rooms', 'id', $key);
        return $id
            ? ['url' => $space->url('view', ['room' => $id])->out(false), 'name' => get_string('mydraft', 'mod_collabspace')]
            : null;
    }
}
