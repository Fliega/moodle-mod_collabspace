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

use mod_collabspace\analytics\collaboration_graph;
use mod_collabspace\local\access;
use mod_collabspace\local\room;
use mod_collabspace\local\session;

/**
 * How a workspace came about: shares, collaboration, course over time and large insertions.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class figures implements \core\output\renderable, \core\output\templatable {
    /** @var int Columns of the chart over time. */
    private const SLOTS = 40;

    /** @var int Large insertions in the list. */
    private const MAXFLAGS = 25;

    /** @var array[] Name and colour by user. */
    private array $people = [];

    /**
     * Constructor.
     *
     * @param room $room the workspace
     * @param access $access rights of the current user
     */
    public function __construct(
        /** @var room The workspace. */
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
        $graph = new collaboration_graph($this->room);
        $figures = $graph->people();
        $members = $this->room->userid() ? [] : array_keys($this->room->space->people($this->room->groupid()));
        $users = array_slice(array_values(array_unique(array_merge($this->room->owners(), array_keys($figures), $members))), 0, 60);
        foreach ((new session($this->room, $this->access))->people($users) as $person) {
            $this->people[$person['id']] = $person;
        }
        $rows = [];
        foreach ($this->people as $userid => $person) {
            if (!isset($figures[$userid]) && !in_array($userid, $members)) {
                continue;
            }
            $figure = $figures[$userid] ?? ['share' => 0, 'added' => 0, 'deleted' => 0, 'minutes' => 0];
            $rows[] = ['name' => $person['name'], 'colour' => $person['colour'], 'share' => $figure['share'],
                'added' => $figure['added'],
                'deleted' => $figure['deleted'], 'minutes' => $figure['minutes'], 'nothing' => !$figure['added']
                    && !$figure['share']];
        }
        usort($rows, fn($a, $b) => [$b['share'], $b['added'], $a['name']] <=> [$a['share'], $a['added'], $b['name']]);
        $together = $graph->togetherness();
        return [
            'any' => (bool)$figures,
            'people' => $rows,
            'board' => $this->room->space->record->editormode === 'board',
            'graph' => count($figures) > 1 ? $this->graph($graph, $figures) : null,
            'together' => $together,
            'hastogether' => $together !== null,
            'verdict' => $together === null
                ? ''
                : get_string('together_' . ($together < 10 ? 'low' : ($together < 35 ? 'middle' : 'high')), 'mod_collabspace'),
            'timeline' => $figures ? $this->timeline($graph) : null,
            'flags' => $this->flags($figures),
        ];
    }

    /**
     * People on a circle, joined by lines.
     *
     * @param collaboration_graph $graph the data
     * @param array[] $figures figures by user
     * @return array
     */
    private function graph(collaboration_graph $graph, array $figures): array {
        $places = [];
        $number = 0;
        foreach (array_keys($figures) as $userid) {
            $angle = 2 * M_PI * $number++ / count($figures) - M_PI / 2;
            $places[$userid] = [150 + 88 * cos($angle), 120 + 78 * sin($angle)];
        }
        $links = $graph->links();
        $most = max([1, ...array_column($links, 'weight')]);
        $lines = [];
        foreach ($links as $link) {
            if (!isset($places[$link['from']], $places[$link['to']])) {
                continue;
            }
            [$from, $to] = [$places[$link['from']], $places[$link['to']]];
            $lines[] = ['x1' => round($from[0], 1), 'y1' => round($from[1], 1), 'x2' => round($to[0], 1), 'y2' => round($to[1], 1),
                'width' => round(1.5 + 7 * sqrt($link['weight'] / $most), 1),
                'text' => get_string('linkedpeople', 'mod_collabspace', ['from' => $this->people[$link['from']]['name'] ?? '',
                    'to' => $this->people[$link['to']]['name'] ?? '', 'weight' => $link['weight']])];
        }
        $nodes = [];
        foreach ($places as $userid => [$x, $y]) {
            $person = $this->people[$userid] ?? ['name' => '', 'initials' => '?', 'colour' => 0];
            $nodes[] = ['x' => round($x, 1), 'y' => round($y, 1), 'r' => round(13 + 11 * sqrt($figures[$userid]['share'] / 100), 1),
                'initials' => $person['initials'], 'name' => $person['name'], 'colour' => $person['colour']];
        }
        return ['lines' => $lines, 'nodes' => $nodes, 'none' => !$lines];
    }

    /**
     * Columns of work over time.
     *
     * @param collaboration_graph $graph the data
     * @return array
     */
    private function timeline(collaboration_graph $graph): array {
        $data = $graph->timeline(self::SLOTS);
        $sums = array_fill(0, self::SLOTS, 0);
        foreach ($data['people'] as $amounts) {
            foreach ($amounts as $slot => $amount) {
                $sums[$slot] += $amount;
            }
        }
        $most = max(1, max($sums));
        $bars = [];
        $heights = array_fill(0, self::SLOTS, 0.0);
        foreach ($data['people'] as $userid => $amounts) {
            foreach (array_filter($amounts) as $slot => $amount) {
                $height = max(1.5, 68 * $amount / $most);
                $heights[$slot] += $height;
                $bars[] = ['x' => $slot * 10 + 1, 'y' => round(72 - $heights[$slot], 1), 'height' => round($height, 1),
                    'colour' => $this->people[$userid]['colour'] ?? 0];
            }
        }
        $format = get_string(
            $data['seconds'] * self::SLOTS > 2 * DAYSECS ? 'strftimedateshort' : 'strftimedatetimeshort',
            'langconfig'
        );
        return ['bars' => $bars, 'width' => self::SLOTS * 10, 'from' => userdate($data['start'], $format),
            'to' => userdate($data['start'] + $data['seconds'] * self::SLOTS, $format)];
    }

    /**
     * Large insertions, newest first.
     *
     * @param array[] $figures figures by user
     * @return array[]
     */
    private function flags(array $figures): array {
        $flags = [];
        foreach ($figures as $userid => $figure) {
            foreach ($figure['flags'] as $flag) {
                $kind = in_array($flag['kind'] ?? '', ['paste', 'moved', 'block'], true) ? $flag['kind'] : 'block';
                $flags[] = ['time' => (int)$flag['time'], 'when' => userdate(
                    (int)$flag['time'],
                    get_string('strftimedatetimeshort', 'langconfig')
                ),
                    'text' => get_string('flag_' . $kind, 'mod_collabspace', ['name' => $this->people[$userid]['name'] ?? '',
                        'chars' => (int)$flag['chars']]), 'notable' => $kind === 'paste'];
            }
        }
        usort($flags, fn($a, $b) => $b['time'] <=> $a['time']);
        return array_slice($flags, 0, self::MAXFLAGS);
    }
}
