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

use mod_collabspace\analytics\collaboration_graph;

/**
 * All workspaces of an activity at a glance.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class classview {
    /** @var int Seconds without a change after which a present group counts as stuck. */
    private const STALLED = 300;

    /**
     * Constructor.
     *
     * @param access $access rights of the teacher
     */
    public function __construct(
        /** @var access Rights of the teacher. */
        private readonly access $access
    ) {
    }

    /**
     * Workspaces the teacher may see, also those that nobody has opened yet.
     *
     * @return array[]
     */
    public function rooms(): array {
        global $DB;
        $space = $this->access->space;
        $phase = $space->phase();
        $records = $DB->get_records('collabspace_rooms', ['collabspaceid' => $space->id(), 'phase' => $phase], 'id');
        $places = [];
        if ($phase === space::ALONE) {
            $people = $space->people(0);
            foreach ($people as $userid => $user) {
                if ($this->access->sees_person((int)$userid)) {
                    $places["0-{$userid}"] = [fullname($user), [$userid => $user]];
                }
            }
        } else if ($space->groupmode() === NOGROUPS) {
            $places['0-0'] = [get_string('allparticipants'), $space->people(0)];
        } else {
            foreach ($this->access->visible_groups() as $group) {
                $name = format_string($group->name, true, ['context' => $space->context, 'escape' => false]);
                $places["{$group->id}-0"] = [$name, $space->people((int)$group->id)];
            }
        }
        $rooms = [];
        foreach ($records as $record) {
            $key = "{$record->groupid}-{$record->userid}";
            if (isset($places[$key])) {
                $rooms[$key] = new room($space, $record);
            }
        }
        $cards = [];
        foreach ($places as $key => [$name, $people]) {
            $cards[] = $this->card($rooms[$key] ?? null, $name, $people);
        }
        return $cards;
    }

    /**
     * One workspace.
     *
     * @param room|null $room the workspace, null if nobody has opened it
     * @param string $name its name
     * @param \stdClass[] $people members
     * @return array
     */
    private function card(?room $room, string $name, array $people): array {
        $online = $room ? (new presence($room->id()))->users() : [];
        $graph = $room && $room->record->timeedited ? new collaboration_graph($room) : null;
        $figures = $graph?->people() ?? [];
        $edited = (int)($room->record->timeedited ?? 0);
        $members = [];
        $flags = 0;
        foreach (array_slice($people, 0, 12, true) as $userid => $user) {
            $members[] = ['id' => (int)$userid, 'name' => fullname($user), 'initials' => \core_user::get_initials($user),
                'online' => in_array((int)$userid, $online, true), 'share' => $figures[$userid]['share'] ?? 0];
        }
        foreach ($figures as $person) {
            $flags += count(array_filter($person['flags'], fn($flag) => $flag['kind'] === 'paste'));
        }
        $present = count(array_intersect($online, array_keys($people)));
        $space = $this->access->space;
        return [
            'room' => $room ? $room->id() : 0,
            'name' => $name,
            'url' => $room ? $space->url('view', ['room' => $room->id()])->out(false) : '',
            'members' => $members,
            'more' => max(0, count($people) - 12),
            'online' => $present,
            'edited' => $edited,
            'stalled' => $present > 0 && $edited && $edited < space::now() - self::STALLED && !$room->record->frozen,
            'frozen' => (bool)($room->record->frozen ?? false),
            'shown' => $room && (int)$space->record->spotlightroomid === $room->id(),
            'together' => $graph?->togetherness(),
            'flags' => $flags,
            'preview' => $room && $room->record->headseq ? $this->preview($room) : '',
        ];
    }

    /**
     * Beginning of the work, for the preview.
     *
     * @param room $room the workspace
     * @return string HTML that the server has made
     */
    private function preview(room $room): string {
        $content = $room->snapshot();
        switch ($room->space->record->editormode) {
            case 'board':
                return $content;
            case 'code':
                return '<pre>' . s(\core_text::substr($content, 0, 1500)) . '</pre>';
        }
        // A cut inside of a tag would break the card, so only the text is cut.
        return strlen($content) < 6000
            ? $content
            : '<p>' . nl2br(s(\core_text::substr((new render($room))->plain(), 0, 1500))) . '</p>';
    }
}
