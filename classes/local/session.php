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
 * What the page of one person needs to know about a workspace beside its content.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class session {
    /** @var int Number of colours for people. */
    public const COLOURS = 10;

    /** @var int[]|null User by client id. */
    private ?array $owners = null;

    /** @var int People in the list of one browser. The answer would grow with the square of the class otherwise. */
    private const MAXPEERS = 40;

    /**
     * Constructor.
     *
     * @param room $room the workspace
     * @param access $access rights of the person
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room,
        /** @var access Rights of the person. */
        private readonly access $access
    ) {
    }

    /**
     * Other browsers in the workspace and all people who have worked in it.
     *
     * @param int $client id of the own browser
     * @param int $known number of authors the browser knows, their names are sent again only if there are more
     * @return array peers and people
     */
    public function others(int $client, int $known = -1): array {
        $this->owners ??= $this->room->owners();
        $peers = [];
        $users = array_values(array_unique($this->owners));
        $present = [];
        $entries = (new presence($this->room->id()))->entries();
        unset($entries[$client]);
        if (count($entries) > self::MAXPEERS) {
            // Teachers and people who write come first. Whoever sends a message for a direct connection is always in the list.
            $weight = fn($entry) => ($entry['teacher'] ? 4 : 0) + ($entry['edit'] ? 1 : 0)
                + (in_array($client, array_column($entry['out'], 'to'), true) ? 8 : 0);
            uasort($entries, fn($a, $b) => $weight($b) <=> $weight($a));
            $entries = array_slice($entries, 0, self::MAXPEERS, true);
        }
        foreach ($entries as $id => $entry) {
            $present[] = $entry['user'];
            $messages = array_filter($entry['out'], fn($message) => $message['to'] === $client);
            $peers[] = ['client' => $id, 'user' => $entry['user'], 'edit' => $entry['edit'], 'teacher' => $entry['teacher'],
                'state' => $entry['state'], 'messages' => array_values(array_map(fn($message) =>
                    ['number' => $message['number'], 'data' => $message['data']], $messages))];
        }
        $only = count($this->owners) > $known ? null : array_merge($present, [$this->access->userid]);
        return ['peers' => $peers, 'people' => $this->people(array_merge($users, $present), $only)];
    }

    /**
     * Names, pictures and colours.
     *
     * @param int[] $userids the people, in the order that decides about the colours
     * @param int[]|null $only leave out all others
     * @return array[]
     */
    public function people(array $userids, ?array $only = null): array {
        global $DB, $PAGE;
        $userids = array_values(array_unique(array_merge($userids, [$this->access->userid])));
        $fields = \core_user\fields::for_userpic()->get_sql('', false, '', '', false)->selects;
        $wanted = $only === null ? $userids : array_intersect($userids, $only);
        $users = $DB->get_records_list('user', 'id', $wanted, '', $fields . ', deleted');
        $people = [];
        foreach ($wanted as $number => $userid) {
            $user = $users[$userid] ?? null;
            $person = ['id' => $userid, 'name' => get_string('deleteduser', 'mod_collabspace'), 'initials' => '?', 'picture' => '',
                'colour' => $number % self::COLOURS];
            if ($user && !$user->deleted && $this->access->sees_person($userid)) {
                $person['name'] = fullname($user);
                $person['initials'] = \core_user::get_initials($user);
                if ($user->picture) {
                    $picture = new \core\output\user_picture($user);
                    $picture->size = 64;
                    $person['picture'] = $picture->get_url($PAGE)->out(false);
                }
            } else if ($user && !$user->deleted) {
                // Work of another group is on the screen of everybody. The names are not part of that.
                $person['name'] = get_string('participantnumber', 'mod_collabspace', $number + 1);
            }
            $people[] = $person;
        }
        return $people;
    }

    /**
     * Owners of client ids, if there are more than the browser knows.
     *
     * @param int $known how many it knows
     * @return array
     */
    public function owners(int $known): array {
        $this->owners ??= $this->room->owners();
        $rows = [];
        foreach (count($this->owners) > $known ? $this->owners : [] as $client => $userid) {
            $rows[] = ['client' => $client, 'user' => $userid];
        }
        return ['owners' => $rows];
    }

    /**
     * New questions of the tutor.
     *
     * @param int $after id of the last known one
     * @return array[]
     */
    public function cards(int $after): array {
        global $DB;
        $cards = [];
        foreach (
            $DB->get_records_select(
                'collabspace_cards',
                'roomid = ? AND id > ?',
                [$this->room->id(), $after],
                'id'
            ) as $card
        ) {
            if ((string)$card->content !== '') {
                $cards[] = ['id' => $card->id, 'content' => $card->content, 'time' => $card->timecreated];
            } else if ($card->timecreated > space::now() - 120) {
                // Still being written. Later cards wait, else this one would be skipped.
                break;
            }
        }
        return $cards;
    }

    /**
     * State of the workspace.
     *
     * @return array
     */
    public function info(): array {
        global $DB;
        $space = $this->room->space;
        $spotlight = null;
        $shown = (int)$space->record->spotlightroomid;
        if ($shown && $shown !== $this->room->id()) {
            $record = $DB->get_record('collabspace_rooms', ['id' => $shown, 'collabspaceid' => $space->id()]);
            if ($record) {
                $spotlight = ['room' => $shown, 'name' => (new room($space, $record))->name(),
                    'url' => $space->url('view', ['room' => $shown, 'embed' => 1])->out(false)];
            }
        }
        $roles = [];
        foreach ($this->room->roles() as $name => $people) {
            $roles[] = ['name' => (string)$name, 'people' => $people];
        }
        return [
            'edit' => $this->access->can_edit($this->room),
            'closed' => $space->closed(),
            'frozen' => (bool)$this->room->record->frozen,
            'phase' => $space->phase(),
            'roomphase' => $this->room->phase(),
            'timelock' => (int)$space->record->timelock,
            'phaseend' => $space->phase() === space::ALONE ? (int)$space->record->phaseend : 0,
            'now' => space::now(),
            'shown' => $shown === $this->room->id(),
            'spotlight' => $spotlight,
            'roles' => $roles,
        ];
    }
}
