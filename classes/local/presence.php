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
 * Who is in a workspace at the moment, and the messages by which two browsers find each other.
 *
 * Everything is in the cache only. Each browser writes nothing but its own entry, so that requests at the same moment do
 * not overwrite each other. A browser that is missing in the list adds itself again with its next request.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presence {
    /** @var int Seconds after which somebody counts as gone. */
    public const GONE = 40;

    /** @var int Longest cursor state and longest message. */
    private const MAXLENGTH = 20000;

    /** @var int Messages in the outbox of one browser. */
    private const MAXMESSAGES = 40;

    /** @var \cache The cache. */
    private \cache $cache;

    /**
     * Constructor.
     *
     * @param int $roomid the workspace
     */
    public function __construct(
        /** @var int The workspace. */
        private readonly int $roomid
    ) {
        $this->cache = \cache::make('mod_collabspace', 'presence');
    }

    /**
     * Browsers in the list, by client id.
     *
     * @return int[][] user and time
     */
    private function roster(): array {
        $limit = space::now() - self::GONE;
        return array_filter($this->cache->get('r' . $this->roomid) ?: [], fn($entry) => $entry[1] >= $limit);
    }

    /**
     * Writes the own entry.
     *
     * @param int $client id of the browser
     * @param array $entry user, edit, facilitates, state and out
     */
    public function announce(int $client, array $entry): void {
        $now = space::now();
        $old = $this->cache->get("c{$this->roomid}_{$client}") ?: [];
        if ($old && $old['user'] !== $entry['user']) {
            throw new \moodle_exception('invaliddata', 'error');
        }
        $out = $old['out'] ?? [];
        $number = $old['number'] ?? 0;
        foreach (array_slice($entry['out'], 0, self::MAXMESSAGES) as $message) {
            if (strlen($message['data']) <= self::MAXLENGTH) {
                $out[] = ['number' => ++$number, 'to' => (int)$message['to'], 'data' => $message['data'], 'time' => $now];
            }
        }
        $out = array_filter($out, fn($message) => $message['time'] > $now - self::GONE);
        $entry['out'] = array_values(array_slice($out, -self::MAXMESSAGES));
        $entry['number'] = $number;
        $entry['time'] = $now;
        $entry['state'] = strlen($entry['state']) <= self::MAXLENGTH ? $entry['state'] : '';
        $this->cache->set("c{$this->roomid}_{$client}", $entry);
        $roster = $this->roster();
        if (!isset($roster[$client]) || $roster[$client][1] < $now - 8) {
            $roster[$client] = [$entry['user'], $now];
            $this->cache->set('r' . $this->roomid, $roster);
        }
    }

    /**
     * Takes a browser out of the list.
     *
     * @param int $client id of the browser
     * @param int $userid its user
     */
    public function leave(int $client, int $userid): void {
        $roster = $this->roster();
        if (isset($roster[$client]) && $roster[$client][0] === $userid) {
            unset($roster[$client]);
            $this->cache->set('r' . $this->roomid, $roster);
            $this->cache->delete("c{$this->roomid}_{$client}");
        }
    }

    /**
     * Entries of all browsers in the workspace.
     *
     * @return array[] by client id
     */
    public function entries(): array {
        $keys = [];
        foreach (array_keys($this->roster()) as $client) {
            $keys["c{$this->roomid}_{$client}"] = $client;
        }
        $entries = [];
        foreach ($keys ? $this->cache->get_many(array_keys($keys)) : [] as $key => $entry) {
            if ($entry) {
                $entries[$keys[$key]] = $entry;
            }
        }
        return $entries;
    }

    /**
     * Users in the workspace.
     *
     * @return int[]
     */
    public function users(): array {
        return array_values(array_unique(array_column($this->roster(), 0)));
    }
}
