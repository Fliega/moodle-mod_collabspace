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

namespace mod_collabspace\analytics;

use mod_collabspace\local\board_svg;
use mod_collabspace\local\room;
use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\shared_type;

/**
 * Who has written what in a workspace, and how closely people work together.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class collaboration_graph {
    /** @var \stdClass[] Rows of the process data. */
    private array $rows;

    /**
     * Constructor.
     *
     * @param room $room the workspace
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room
    ) {
        global $DB;
        $this->rows = $DB->get_records('collabspace_forensics', ['roomid' => $room->id()], 'timecreated, id');
    }

    /**
     * What is left of each person in the present state: characters, or shapes on a whiteboard.
     *
     * @return int[] amount by user
     */
    public function visible(): array {
        $cache = \cache::make('mod_collabspace', 'figures');
        $key = $this->room->id() . '_' . (int)$this->room->record->headseq;
        $stored = $cache->get($key);
        if (!is_array($stored)) {
            $stored = $this->count_visible();
            $cache->set($key, $stored);
        }
        return $stored;
    }

    /**
     * Counts what is left of each person.
     *
     * @return int[] amount by user
     */
    private function count_visible(): array {
        $owners = $this->room->owners();
        $document = $this->room->document();
        $amount = [];
        if ($this->room->space->record->editormode === 'board') {
            $map = $document->root('elements')->map;
            foreach (array_keys(board_svg::elements($document)) as $id) {
                // The first entry of a key belongs to whoever drew the shape.
                for ($first = $map[$id]; $first->left; $first = $first->left) {
                    continue;
                }
                $user = $owners[$first->client] ?? 0;
                $amount[$user] = ($amount[$user] ?? 0) + 1;
            }
        } else {
            foreach ($document->structs() as $item) {
                if ($item->kind === item::STRING && !$item->deleted && $this->is_content($item)) {
                    $user = $owners[$item->client] ?? 0;
                    $amount[$user] = ($amount[$user] ?? 0) + $item->length;
                }
            }
        }
        // What was in the template belongs to nobody.
        unset($amount[0]);
        return $amount;
    }

    /**
     * False for text in comments and other places beside the work itself.
     *
     * @param item $item the text
     * @return bool
     */
    private function is_content(item $item): bool {
        $type = $item->parent;
        while ($type && $type->item) {
            $type = $type->item->parent;
        }
        return $type instanceof shared_type && ($type->name === 'prosemirror' || str_starts_with($type->name, 'codetext:'));
    }

    /**
     * Figures for each person.
     *
     * @return array[] by user: visible, share (percent), added, deleted, minutes, flags, first and last
     */
    public function people(): array {
        $visible = $this->visible();
        $total = array_sum($visible);
        $people = [];
        $new = fn() => [
            'visible' => 0,
            'share' => 0,
            'added' => 0,
            'deleted' => 0,
            'minutes' => [],
            'flags' => [],
            'first' => 0,
            'last' => 0,
        ];
        foreach ($this->rows as $row) {
            $person = $people[$row->userid] ?? $new();
            $person['added'] += $row->charsadded;
            $person['deleted'] += $row->charsdeleted;
            $person['minutes'][$row->timecreated] = true;
            $person['flags'] = array_merge($person['flags'], json_decode((string)$row->pasteflags, true) ?: []);
            $person['first'] = $person['first'] ?: (int)$row->timecreated;
            $person['last'] = (int)$row->timecreated;
            $people[$row->userid] = $person;
        }
        foreach ($visible as $userid => $amount) {
            $people[$userid] ??= $new();
            $people[$userid]['visible'] = $amount;
            $people[$userid]['share'] = (int)round(100 * $amount / $total);
        }
        foreach ($people as &$person) {
            $person['minutes'] = count($person['minutes']);
        }
        return $people;
    }

    /**
     * Links between people: how much each one has written next to content of another.
     *
     * @return array[] each with from, to and weight
     */
    public function links(): array {
        $weights = [];
        foreach ($this->rows as $row) {
            if ($row->adjacentuserid && $row->charsadded) {
                $pair = [min($row->userid, $row->adjacentuserid), max($row->userid, $row->adjacentuserid)];
                $weights[implode('-', $pair)] = ($weights[implode('-', $pair)] ?? 0) + (int)$row->charsadded;
            }
        }
        $links = [];
        foreach ($weights as $pair => $weight) {
            [$from, $to] = array_map('intval', explode('-', $pair));
            $links[] = ['from' => $from, 'to' => $to, 'weight' => $weight];
        }
        return $links;
    }

    /**
     * Share of the work that was done next to content of others, in percent.
     *
     * Near 0, everybody has written a part of their own. High values mean that people have worked on the same passages.
     *
     * @return int|null null as long as fewer than two people have worked
     */
    public function togetherness(): ?int {
        $total = 0;
        $close = 0;
        $people = [];
        foreach ($this->rows as $row) {
            $total += $row->charsadded;
            $close += $row->adjacentuserid ? $row->charsadded : 0;
            $people[$row->userid] = true;
        }
        return count($people) > 1 && $total ? (int)round(100 * $close / $total) : null;
    }

    /**
     * Work of each person over time, for a chart.
     *
     * @param int $slots number of columns
     * @return array start, seconds (length of a column) and people (amounts by user)
     */
    public function timeline(int $slots = 30): array {
        if (!$this->rows) {
            return ['start' => 0, 'seconds' => 0, 'people' => []];
        }
        $start = (int)reset($this->rows)->timecreated;
        $end = (int)end($this->rows)->timecreated + 60;
        $seconds = max(60, (int)ceil(($end - $start) / $slots));
        $people = [];
        foreach ($this->rows as $row) {
            $people[$row->userid] ??= array_fill(0, $slots, 0);
            $slot = min($slots - 1, intdiv($row->timecreated - $start, $seconds));
            $people[$row->userid][$slot] += $row->charsadded + $row->charsdeleted;
        }
        return ['start' => $start, 'seconds' => $seconds, 'people' => $people];
    }
}
