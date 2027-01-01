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

use mod_collabspace\local\yjs\document;
use mod_collabspace\local\yjs\update;

/**
 * One workspace of a group or a person.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class room {
    /** @var int Phase number of the template. */
    public const TEMPLATE = 0;

    /** @var int Merge the steps into the stored state once there are that many. */
    private const FOLD = 150;

    /** @var document|null The state of all steps. */
    private ?document $document = null;

    /**
     * Constructor.
     *
     * @param space $space the activity
     * @param \stdClass $record row of the workspace
     */
    public function __construct(
        /** @var space The activity. */
        public readonly space $space,
        /** @var \stdClass Row of the workspace. */
        public \stdClass $record
    ) {
    }

    /**
     * Loads a workspace of an activity.
     *
     * @param space $space the activity
     * @param int $id id of the workspace
     * @return self
     */
    public static function load(space $space, int $id): self {
        global $DB;
        return new self(
            $space,
            $DB->get_record('collabspace_rooms', ['id' => $id, 'collabspaceid' => $space->id()], '*', MUST_EXIST)
        );
    }

    /**
     * The workspace of a group or a person. It is created when it is opened for the first time.
     *
     * @param space $space the activity
     * @param int $phase the phase
     * @param int $groupid the group, 0 if there is none
     * @param int $userid the person in the first phase, else 0
     * @return self
     */
    public static function open(space $space, int $phase, int $groupid, int $userid): self {
        global $DB;
        $key = ['collabspaceid' => $space->id(), 'phase' => $phase, 'groupid' => $groupid, 'userid' => $userid];
        $record = $DB->get_record('collabspace_rooms', $key);
        if (!$record) {
            // A whole class opens the page at the same moment, and only one request may fill the workspace.
            $lock = self::lock('open' . implode('_', $key));
            try {
                $record = $DB->get_record('collabspace_rooms', $key) ?: self::create($space, $key);
            } finally {
                $lock->release();
            }
        }
        return new self($space, $record);
    }

    /**
     * Creates a workspace from the template or, in the group phase, from the work of the members.
     *
     * @param space $space the activity
     * @param array $key columns that name the workspace
     * @return \stdClass the row
     */
    private static function create(space $space, array $key): \stdClass {
        global $DB;
        $now = space::now();
        $transaction = $DB->start_delegated_transaction();
        $record = (object)($key + ['statevector' => '{}', 'snapshotseq' => 0, 'lastseq' => 0, 'headseq' => 0, 'rolemap' => null,
            'frozen' => 0,
            'bytes' => 0, 'timeedited' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        $record->id = $DB->insert_record('collabspace_rooms', $record);
        $room = new self($space, $DB->get_record('collabspace_rooms', ['id' => $record->id], '*', MUST_EXIST));
        if ($key['phase'] === self::TEMPLATE) {
            $update = $space->record->templateyjs ? update::decode(base64_decode($space->record->templateyjs)) : null;
        } else if ($key['phase'] === space::TOGETHER && $space->config->jigsaw) {
            $update = jigsaw::merge($room);
        } else {
            $update = self::from_template($space, $room);
        }
        if ($update) {
            $room->append($update->encode(), 0);
        }
        $transaction->allow_commit();
        return $room->record;
    }

    /**
     * The template with new client ids. The same ids in several workspaces could not be joined later.
     *
     * @param space $space the activity
     * @param room $room the new workspace, gets copies of the pictures
     * @return update|null
     */
    private static function from_template(space $space, room $room): ?update {
        global $DB;
        if (!$space->record->templateyjs) {
            return null;
        }
        $names = [];
        $update = update::decode(base64_decode($space->record->templateyjs));
        $update->rename_clients(function (int $client) use (&$names): int {
            return $names[$client] ??= builder::new_client();
        });
        $template = $DB->get_field('collabspace_rooms', 'id', ['collabspaceid' => $space->id(), 'phase' => self::TEMPLATE]);
        if ($template) {
            media::copy($space, (int)$template, $room->id());
        }
        return $update;
    }

    /**
     * Waits for a lock.
     *
     * @param string $name what to lock
     * @return \core\lock\lock
     */
    public static function lock(string $name): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_collabspace')->get_lock($name, 10, 120);
        if (!$lock) {
            throw new \moodle_exception('busy', 'mod_collabspace');
        }
        return $lock;
    }

    /**
     * Id of the workspace.
     *
     * @return int
     */
    public function id(): int {
        return (int)$this->record->id;
    }

    /**
     * Phase of the workspace.
     *
     * @return int
     */
    public function phase(): int {
        return (int)$this->record->phase;
    }

    /**
     * Group of the workspace.
     *
     * @return int
     */
    public function groupid(): int {
        return (int)$this->record->groupid;
    }

    /**
     * Owner of a workspace of the first phase.
     *
     * @return int
     */
    public function userid(): int {
        return (int)$this->record->userid;
    }

    /**
     * Name for people.
     *
     * @return string not escaped
     */
    public function name(): string {
        if ($this->phase() === self::TEMPLATE) {
            return get_string('template', 'mod_collabspace');
        }
        if ($this->userid()) {
            $user = \core_user::get_user($this->userid());
            return $user ? fullname($user) : get_string('deleteduser', 'mod_collabspace');
        }
        if (!$this->groupid()) {
            return get_string('allparticipants');
        }
        $name = groups_get_group_name($this->groupid());
        $options = ['context' => $this->space->context, 'escape' => false];
        return $name === false ? get_string('deletedgroup', 'mod_collabspace') : format_string($name, true, $options);
    }

    /**
     * Next clock of each client.
     *
     * @return int[]
     */
    public function state(): array {
        return array_map('intval', json_decode((string)$this->record->statevector, true) ?: []);
    }

    /**
     * Steps after a number.
     *
     * @param int $after number of the last known step
     * @param int $limit how many
     * @return \stdClass[] by number
     */
    public function steps(int $after, int $limit = 0): array {
        global $DB;
        $fields = 'seqnum, id, userid, deltablob, iskeyframe, timecreated';
        return $DB->get_records_select(
            'collabspace_deltas',
            'roomid = ? AND seqnum > ?',
            [$this->id(), $after],
            'seqnum',
            $fields,
            0,
            $limit
        );
    }

    /**
     * The document with all steps.
     *
     * @return document
     */
    public function document(): document {
        if (!$this->document) {
            $this->document = new document();
            if ($this->record->baseyjsstate) {
                $this->document->apply(base64_decode($this->record->baseyjsstate));
            }
            foreach ($this->steps((int)$this->record->lastseq) as $step) {
                $this->document->apply(base64_decode($step->deltablob));
            }
        }
        return $this->document;
    }

    /**
     * Saves a step. The caller holds the lock and has checked the update.
     *
     * @param string $bytes the update
     * @param int $userid who sent it, 0 for the server
     */
    public function append(string $bytes, int $userid): void {
        global $DB;
        $now = space::now();
        $state = $this->state();
        foreach (update::decode($bytes)->structs as $client => $structs) {
            $last = end($structs);
            $state[$client] = max($state[$client] ?? 0, $last->clock + $last->length);
        }
        $head = (int)$this->record->headseq + 1;
        $DB->insert_record('collabspace_deltas', ['roomid' => $this->id(), 'userid' => $userid, 'seqnum' => $head,
            'deltablob' => base64_encode($bytes), 'iskeyframe' => 0, 'timecreated' => $now]);
        $changes = ['headseq' => $head, 'statevector' => json_encode((object)$state), 'timemodified' => $now,
            'bytes' => (int)$this->record->bytes + strlen($bytes)];
        if ($userid) {
            $changes['timeedited'] = $now;
        }
        $this->update($changes);
        $this->document?->apply($bytes);
        if ($head - $this->record->lastseq >= self::FOLD) {
            $this->fold();
        }
    }

    /**
     * Changes columns of the row.
     *
     * @param array $changes values by column
     */
    public function update(array $changes): void {
        global $DB;
        $DB->update_record('collabspace_rooms', ['id' => $this->id()] + $changes);
        foreach ($changes as $column => $value) {
            $this->record->$column = $value;
        }
    }

    /**
     * Merges all steps into the stored state, so that the page opens quickly. The steps stay for the replay.
     */
    public function fold(): void {
        if ($this->record->lastseq < $this->record->headseq) {
            $this->update(['baseyjsstate' => base64_encode($this->document()->encode()), 'lastseq' => $this->record->headseq]);
        }
    }

    /**
     * Content for grading, search and export, made by the server from the state.
     *
     * @return string HTML of a document, SVG of a whiteboard, or source code
     */
    public function snapshot(): string {
        if ($this->record->snapshotcontent === null || (int)$this->record->snapshotseq !== (int)$this->record->headseq) {
            $this->update(['snapshotcontent' => (new render($this))->content(), 'snapshotseq' => $this->record->headseq]);
        }
        return $this->record->snapshotcontent;
    }

    /**
     * Owners of the client ids of this workspace.
     *
     * @return int[] user by client id
     */
    public function owners(): array {
        global $DB;
        return array_map(
            'intval',
            $DB->get_records_menu('collabspace_clients', ['roomid' => $this->id()], 'id', 'clientid, userid')
        );
    }

    /**
     * People of each role, by name of the role. New members of the group get the role with the fewest people.
     *
     * @return int[][]
     */
    public function roles(): array {
        $names = $this->space->config->roles;
        if (!$names || $this->phase() !== space::TOGETHER || $this->space->record->editormode !== 'doc') {
            return [];
        }
        $stored = json_decode((string)$this->record->rolemap, true) ?: [];
        $people = array_map('intval', array_keys($this->space->people($this->groupid())));
        $map = [];
        foreach ($names as $name) {
            $map[$name] = array_values(array_intersect($stored[$name] ?? [], $people));
        }
        $placed = array_merge(...array_values($map));
        foreach (array_diff($people, $placed) as $userid) {
            $sizes = array_map('count', $map);
            $map[array_search(min($sizes), $sizes, true)][] = $userid;
        }
        // A small group has more roles than people: everybody gets several, so that no section stays closed.
        foreach (array_keys(array_filter($map, fn($holders) => !$holders)) as $number => $name) {
            // Empty on purpose stays empty. But if the holders have left the group, somebody else has to take over.
            if ($people && (!isset($stored[$name]) || $stored[$name])) {
                $map[$name][] = $people[$number % count($people)];
            }
        }
        $json = json_encode($map);
        if ($json !== $this->record->rolemap) {
            $this->update(['rolemap' => $json]);
        }
        return $map;
    }

    /**
     * Deletes the workspace with everything in it.
     */
    public function delete(): void {
        global $DB;
        foreach (['deltas', 'clients', 'forensics', 'versions', 'cards', 'feedback', 'receipts'] as $table) {
            $DB->delete_records('collabspace_' . $table, ['roomid' => $this->id()]);
        }
        get_file_storage()->delete_area_files($this->space->context->id, 'mod_collabspace', media::AREA, $this->id());
        $DB->delete_records('collabspace_rooms', ['id' => $this->id()]);
    }
}
