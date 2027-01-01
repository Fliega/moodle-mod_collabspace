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

use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\update;

/**
 * Records how much each person contributes. The figures come from the saved changes, not from the browser.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class process {
    /** @var int Large insertions that are noted for one minute. */
    private const MAXFLAGS = 50;

    /** @var int Seconds that are counted together. */
    public const BUCKET = 60;

    /**
     * Constructor.
     *
     * @param room $room the workspace
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room
    ) {
    }

    /**
     * Records a change that was just saved.
     *
     * @param int $userid who sent it
     * @param update $update the change
     * @param int[] $state clocks before the change
     * @param int[] $owners user by client id
     * @param array $pastes large insertions the browser has noticed
     * @param bool $relay true if parts of others are inside
     */
    public function record(int $userid, update $update, array $state, array $owners, array $pastes, bool $relay): void {
        if ($this->room->phase() === room::TEMPLATE) {
            return;
        }
        $added = 0;
        $largest = 0;
        $near = [];
        foreach ($update->structs as $client => $structs) {
            if (($owners[$client] ?? 0) !== $userid) {
                continue;
            }
            foreach ($structs as $item) {
                $size = min($item->length, $item->clock + $item->length - ($state[$client] ?? 0));
                if ($size < 1 || !($item->kind === item::STRING || $item->kind === item::ANY && $this->is_shape($item))) {
                    continue;
                }
                $added += $size;
                $largest = max($largest, $item->kind === item::STRING ? $size : 0);
                $other = $item->origin ? $owners[$item->origin[0]] ?? 0 : 0;
                if ($other && $other !== $userid) {
                    $near[$other] = ($near[$other] ?? 0) + $size;
                }
            }
        }
        $deleted = 0;
        foreach ($relay ? [] : $update->deletes as $ranges) {
            $deleted += array_sum(array_column($ranges, 1));
        }
        $this->save($userid, $near, $added, $deleted, $this->flags($pastes, $largest));
    }

    /**
     * True for a shape of the whiteboard, false for attributes of the text editor.
     *
     * @param item $item the item
     * @return bool
     */
    private function is_shape(item $item): bool {
        return $this->room->space->record->editormode === 'board' && end($item->content) instanceof \stdClass;
    }

    /**
     * Large insertions worth a look.
     *
     * @param array $pastes what the browser has noticed
     * @param int $largest longest piece in the change
     * @return array[]
     */
    private function flags(array $pastes, int $largest): array {
        $flags = [];
        $explained = 0;
        foreach (array_slice($pastes, 0, 20) as $paste) {
            $explained = max($explained, (int)$paste['chars']);
            if ($paste['chars'] >= sync::LARGE) {
                $flags[] = [
                    'time' => space::now(),
                    'chars' => min(10000000, (int)$paste['chars']),
                    'kind' => $paste['inside'] ? 'moved' : 'paste',
                ];
            }
        }
        if ($largest > $explained && $largest >= sync::LARGE && $this->room->space->record->editormode !== 'board') {
            // Nobody types that much in one piece between two savings. After an outage it is only a long piece of own work.
            $flags[] = ['time' => space::now(), 'chars' => $largest, 'kind' => 'block'];
        }
        return $flags;
    }

    /**
     * Adds the figures to the row of this minute.
     *
     * @param int $userid who
     * @param int[] $near elements next to content of others, by user
     * @param int $added new elements
     * @param int $deleted deleted elements
     * @param array[] $flags large insertions
     */
    private function save(int $userid, array $near, int $added, int $deleted, array $flags): void {
        global $DB;
        arsort($near);
        $adjacent = (int)(array_key_first($near) ?? 0);
        $time = intdiv(space::now(), self::BUCKET) * self::BUCKET;
        $key = ['roomid' => $this->room->id(), 'userid' => $userid, 'adjacentuserid' => $adjacent, 'timecreated' => $time];
        $row = $DB->get_record('collabspace_forensics', $key);
        if (!$row) {
            $first = !$DB->record_exists_select(
                'collabspace_forensics',
                'roomid = ? AND userid = ? AND timecreated > ?',
                [$this->room->id(), $userid, $time - HOURSECS]
            );
            $DB->insert_record('collabspace_forensics', $key + ['charsadded' => $added, 'charsdeleted' => $deleted, 'edits' => 1,
                'pasteflags' => $flags ? json_encode($flags) : null]);
            if ($first) {
                // One entry in the log for each hour of work, not one for each saving.
                \mod_collabspace\event\workspace_edited::create_from_room($this->room, $userid)->trigger();
            }
        } else {
            $DB->update_record('collabspace_forensics', ['id' => $row->id, 'charsadded' => $row->charsadded + $added,
                'charsdeleted' => $row->charsdeleted + $deleted, 'edits' => $row->edits + 1,
                'pasteflags' => $flags
                    ? json_encode(array_slice(array_merge(json_decode((string)$row->pasteflags) ?: [], $flags), 0, self::MAXFLAGS))
                    : $row->pasteflags]);
        }
        completion::check($this->room->space, $userid);
    }
}
