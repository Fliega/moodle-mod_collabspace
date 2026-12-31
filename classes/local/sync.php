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

use mod_collabspace\local\yjs\format_exception;
use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\update;

/**
 * Takes changes of a browser and hands out those of the others.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sync {
    /** @var int Largest single change. */
    public const MAXUPDATE = 2097152;

    /** @var int Bytes of steps in one answer. */
    private const MAXANSWER = 3000000;

    /** @var int Characters in one piece that count as a large insertion. */
    public const LARGE = 250;

    /** @var string Root types a browser may write to. */
    private const ROOTS = '/^(prosemirror|comments|elements|files|codetext:\w{1,40})$/';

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
     * Saves a change.
     *
     * The answer names what is missing if the change builds on something that has not arrived here. Then nothing is saved and
     * the browser sends it again together with the missing part.
     *
     * @param string $bytes the update
     * @param bool $relay true if it holds changes of others that they could not save themselves
     * @param array $pastes large insertions the browser has noticed, each with chars and inside
     * @return array status (saved, missing, refused) and missing (clocks by client)
     */
    public function push(string $bytes, bool $relay, array $pastes): array {
        global $DB;
        $limit = max(1, (int)get_config('mod_collabspace', 'maxroomsize')) * 1048576;
        if (strlen($bytes) > self::MAXUPDATE || (int)$this->room->record->bytes + strlen($bytes) > $limit) {
            throw new \moodle_exception('toolarge', 'mod_collabspace');
        }
        try {
            $update = update::decode($bytes);
        } catch (format_exception $e) {
            throw new \moodle_exception('invaliddata', 'error', '', null, $e->getMessage());
        }
        $lock = room::lock('room' . $this->room->id());
        try {
            // The row was read before the lock, somebody else may have saved since.
            $this->room->record = $DB->get_record('collabspace_rooms', ['id' => $this->room->id()], '*', MUST_EXIST);
            if (!$this->access->can_edit($this->room)) {
                return ['status' => 'refused', 'missing' => []];
            }
            $state = $this->room->state();
            $missing = $this->missing($update, $state);
            if ($missing) {
                return ['status' => 'missing', 'missing' => $missing];
            }
            if (!$this->is_new($update, $state)) {
                return ['status' => 'saved', 'missing' => []];
            }
            $owners = $this->room->owners();
            if (!$this->check_owners($update, $state, $owners, $relay) || !$this->check_places($update, $bytes)) {
                return ['status' => 'refused', 'missing' => []];
            }
            $transaction = $DB->start_delegated_transaction();
            $this->register($update, $state, $owners, $relay);
            $this->room->append($bytes, $this->access->userid);
            (new process($this->room))->record($this->access->userid, $update, $state, $this->room->owners(), $pastes, $relay);
            if ($this->room->phase() === room::TEMPLATE) {
                $this->room->fold();
                $DB->set_field('collabspace', 'templateyjs', $this->room->record->baseyjsstate, ['id' => $this->room->space->id()]);
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        return ['status' => 'saved', 'missing' => []];
    }

    /**
     * What a change needs and the server does not have.
     *
     * @param update $update the change
     * @param int[] $state clocks of the server
     * @return int[] clock the server has, by client
     */
    private function missing(update $update, array $state): array {
        $missing = [];
        $after = $state;
        foreach ($update->structs as $client => $structs) {
            $clock = $state[$client] ?? 0;
            $last = end($structs);
            if ($structs[0]->clock > $clock) {
                $missing[$client] = $clock;
            }
            $after[$client] = max($clock, $last->clock + $last->length);
        }
        $need = function (int $client, int $clock) use (&$missing, $after, $state): void {
            if ($clock >= ($after[$client] ?? 0)) {
                $missing[$client] = $state[$client] ?? 0;
            }
        };
        foreach ($update->structs as $client => $structs) {
            foreach ($structs as $item) {
                if ($item->kind === item::SKIP) {
                    $missing[$client] = $state[$client] ?? 0;
                }
                foreach ([$item->origin, $item->rightorigin, $item->parentid] as $id) {
                    if ($id) {
                        $need($id[0], $id[1]);
                    }
                }
            }
        }
        foreach ($update->deletes as $client => $ranges) {
            foreach ($ranges as [$clock, $length]) {
                $need($client, $clock + $length - 1);
            }
        }
        return $missing;
    }

    /**
     * False if the server has everything already, because the answer to an earlier request was lost.
     *
     * @param update $update the change
     * @param int[] $state clocks of the server
     * @return bool
     */
    private function is_new(update $update, array $state): bool {
        foreach ($update->structs as $client => $structs) {
            $last = end($structs);
            if ($last->clock + $last->length > ($state[$client] ?? 0)) {
                return true;
            }
        }
        foreach ($update->deletes as $client => $ranges) {
            foreach ($ranges as [$clock, $length]) {
                for ($end = $clock + $length; $clock < $end; $clock = $item->clock + $item->length) {
                    $item = $this->room->document()->item($client, $clock);
                    if (!$item->deleted) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * True if every new part was written by the person who sends it, or is passed on for somebody who is known here.
     *
     * @param update $update the change
     * @param int[] $state clocks of the server
     * @param int[] $owners user by client id
     * @param bool $relay true if parts of others are allowed
     * @return bool
     */
    private function check_owners(update $update, array $state, array $owners, bool $relay): bool {
        $present = null;
        foreach ($update->structs as $client => $structs) {
            $last = end($structs);
            if ($last->clock + $last->length <= ($state[$client] ?? 0)) {
                continue;
            }
            if (!isset($owners[$client])) {
                $present ??= (new presence($this->room->id()))->entries();
                $owner = $present[$client]['user'] ?? $this->access->userid;
                if ($owner !== $this->access->userid && !$relay || isset($state[$client])) {
                    return false;
                }
            } else if ($owners[$client] !== $this->access->userid && !$relay) {
                return false;
            }
        }
        return true;
    }

    /**
     * True if the change is only at places that are open to the person.
     *
     * @param update $update the change
     * @param string $bytes the same change
     * @return bool
     */
    private function check_places(update $update, string $bytes): bool {
        foreach ($update->structs as $structs) {
            foreach ($structs as $item) {
                if ($item->root !== null && !preg_match(self::ROOTS, $item->root)) {
                    return false;
                }
            }
        }
        $roles = $this->room->roles();
        if (!$roles || $this->access->facilitates()) {
            return true;
        }
        $mine = array_map(
            'strval',
            array_keys(array_filter($roles, fn($people) => in_array($this->access->userid, $people, true)))
        );
        // The check applies the change, so it works on its own copy.
        $copy = new room($this->room->space, clone $this->room->record);
        return (new zones($copy->document(), $mine))->allows(update::decode($bytes));
    }

    /**
     * Notes who owns new client ids.
     *
     * @param update $update the change
     * @param int[] $state clocks of the server
     * @param int[] $owners user by client id
     * @param bool $relay true if parts of others are inside
     */
    private function register(update $update, array $state, array $owners, bool $relay): void {
        global $DB;
        $present = $relay ? (new presence($this->room->id()))->entries() : [];
        foreach ($update->structs as $client => $structs) {
            $last = end($structs);
            if ($last->clock + $last->length <= ($state[$client] ?? 0)) {
                continue;
            }
            $owner = $owners[$client] ?? $present[$client]['user'] ?? $this->access->userid;
            $foreign = $owner !== $this->access->userid;
            if (!isset($owners[$client])) {
                $DB->insert_record('collabspace_clients', ['roomid' => $this->room->id(), 'clientid' => $client, 'userid' => $owner,
                    'relayed' => (int)$foreign, 'timecreated' => space::now()]);
            } else if ($foreign) {
                $DB->set_field_select(
                    'collabspace_clients',
                    'relayed',
                    1,
                    'roomid = ? AND clientid = ?',
                    [$this->room->id(), $client]
                );
            }
        }
    }

    /**
     * Steps of the others since the last request.
     *
     * @param int $after number of the last step the browser has
     * @return array steps, seq (number of the last one handed out), state and more
     */
    public function pull(int $after): array {
        $head = (int)$this->room->record->headseq;
        $answer = ['steps' => [], 'seq' => $head, 'more' => false];
        if ($after >= $head) {
            return $answer;
        }
        if ($head - $after > 100 && $this->room->record->lastseq > $after) {
            // Far behind: the merged state is smaller than all steps. Applying known parts again changes nothing.
            $answer['steps'][] = $this->room->record->baseyjsstate;
            $after = (int)$this->room->record->lastseq;
        }
        $size = 0;
        foreach ($this->room->steps($after, 500) as $step) {
            $size += strlen($step->deltablob);
            if ($size > self::MAXANSWER && $answer['steps']) {
                $answer['seq'] = $after;
                $answer['more'] = true;
                return $answer;
            }
            $answer['steps'][] = $step->deltablob;
            $after = (int)$step->seqnum;
        }
        $answer['more'] = $after < $head;
        $answer['seq'] = $after;
        return $answer;
    }
}
