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

namespace mod_collabspace\local;

/**
 * What one person may do in an activity. Every page and every web service asks here.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access {
    /** @var int[]|null Groups of the person. */
    private ?array $mygroups = null;

    /**
     * Constructor.
     *
     * @param space $space the activity
     * @param int $userid the person
     */
    public function __construct(
        /** @var space The activity. */
        public readonly space $space,
        /** @var int The person. */
        public readonly int $userid
    ) {
    }

    /**
     * True if the person has a capability of this activity.
     *
     * @param string $name name without the component
     * @return bool
     */
    public function can(string $name): bool {
        return has_capability('mod/collabspace:' . $name, $this->space->context, $this->userid);
    }

    /**
     * True for teachers.
     *
     * @return bool
     */
    public function facilitates(): bool {
        return $this->can('facilitate');
    }

    /**
     * True if the person may change the template, which is part of the settings of the activity.
     *
     * @return bool
     */
    public function edits_template(): bool {
        return $this->facilitates() && has_capability('moodle/course:manageactivities', $this->space->context, $this->userid);
    }

    /**
     * True if the person may see the work of all groups.
     *
     * @return bool
     */
    public function all_groups(): bool {
        return $this->space->groupmode() !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $this->space->context, $this->userid);
    }

    /**
     * Groups of the person that take part in this activity.
     *
     * @return int[]
     */
    public function my_groups(): array {
        if ($this->mygroups === null) {
            $all = $this->space->groups();
            $mine = groups_get_user_groups($this->space->record->course, $this->userid)[0] ?? [];
            $this->mygroups = array_values(array_filter(array_map('intval', $mine), fn($id) => isset($all[$id])));
        }
        return $this->mygroups;
    }

    /**
     * True if the person may see the names and work of somebody.
     *
     * @param int $userid the other person
     * @return bool
     */
    public function sees_person(int $userid): bool {
        if ($userid === $this->userid || $this->all_groups()) {
            return true;
        }
        foreach ($this->my_groups() as $groupid) {
            if (groups_is_member($groupid, $userid)) {
                return true;
            }
        }
        // Everybody may know the names of the teachers who work with them.
        return has_capability('mod/collabspace:facilitate', $this->space->context, $userid, false);
    }

    /**
     * True if the person may read a workspace.
     *
     * @param room $room the workspace
     * @return bool
     */
    public function can_view(room $room): bool {
        if (!$this->can('view') || (int)$room->record->collabspaceid !== $this->space->id()) {
            return false;
        }
        $groupid = $room->groupid();
        switch ($room->phase()) {
            case room::TEMPLATE:
                return $this->edits_template();
            case space::ALONE:
                return $room->userid() === $this->userid || $this->facilitates() && $this->sees_person($room->userid());
        }
        if ((int)$this->space->record->spotlightroomid === $room->id()) {
            return true;
        }
        if ($this->space->groupmode() === NOGROUPS) {
            return $groupid === 0 || $this->facilitates();
        }
        if (in_array($groupid, $this->my_groups(), true)) {
            return true;
        }
        return $groupid ? $this->all_groups() : $this->facilitates() && $this->all_groups();
    }

    /**
     * True if the person may change a workspace now.
     *
     * @param room $room the workspace
     * @return bool
     */
    public function can_edit(room $room): bool {
        if (!$this->can('edit') || !$this->can_view($room)) {
            return false;
        }
        if ($room->phase() === room::TEMPLATE) {
            return true;
        }
        if ($this->space->closed() || $room->record->frozen || $room->phase() !== $this->space->phase()) {
            return false;
        }
        return $this->belongs_to($room) || $room->phase() === space::TOGETHER && $this->facilitates();
    }

    /**
     * True if the workspace is one of the person's own.
     *
     * @param room $room the workspace
     * @return bool
     */
    public function belongs_to(room $room): bool {
        if ($room->phase() === space::ALONE) {
            return $room->userid() === $this->userid;
        }
        return $this->space->groupmode() === NOGROUPS
            ? $room->groupid() === 0
            : in_array($room->groupid(), $this->my_groups(), true);
    }

    /**
     * Groups whose work the person may see, by id.
     *
     * @return \stdClass[]
     */
    public function visible_groups(): array {
        $groups = $this->space->groups();
        return $this->all_groups() ? $groups : array_intersect_key($groups, array_flip($this->my_groups()));
    }

    /**
     * The workspace that opens first.
     *
     * @return room|null null if the person has none
     */
    public function own_room(): ?room {
        $phase = $this->space->phase();
        if ($phase === space::ALONE) {
            return $this->can('edit') && !$this->facilitates() ? room::open($this->space, $phase, 0, $this->userid) : null;
        }
        if ($this->space->groupmode() === NOGROUPS) {
            return room::open($this->space, $phase, 0, 0);
        }
        $mine = $this->my_groups();
        return $mine ? room::open($this->space, $phase, $mine[0], 0) : null;
    }
}
