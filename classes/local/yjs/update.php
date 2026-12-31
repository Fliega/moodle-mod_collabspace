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

namespace mod_collabspace\local\yjs;

/**
 * An update of a Yjs document in its first format: new structs of each client and a set of deleted ranges.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update {
    /** @var int Structs in one update. */
    private const MAXSTRUCTS = 400000;

    /** @var item[][] Structs by client, in the order of their clocks. */
    public array $structs = [];

    /** @var int[][][] Deleted ranges by client, each with clock and length. */
    public array $deletes = [];

    /**
     * Reads an update.
     *
     * @param string $data the bytes
     * @return self
     */
    public static function decode(string $data): self {
        $update = new self();
        $reader = new reader($data);
        $total = 0;
        for ($i = $reader->uint(); $i > 0; $i--) {
            $count = $reader->uint();
            $client = $reader->uint();
            $clock = $reader->uint();
            $total += $count;
            if ($total > self::MAXSTRUCTS || isset($update->structs[$client])) {
                throw new format_exception('Too many structs');
            }
            $structs = [];
            for ($j = 0; $j < $count; $j++) {
                $struct = self::read_struct($reader, $client, $clock);
                $clock += $struct->length;
                $structs[] = $struct;
            }
            $update->structs[$client] = $structs;
        }
        for ($i = $reader->uint(); $i > 0; $i--) {
            $client = $reader->uint();
            for ($j = $reader->uint(); $j > 0; $j--) {
                $clock = $reader->uint();
                $update->deletes[$client][] = [$clock, $reader->uint()];
            }
        }
        if (!$reader->finished()) {
            throw new format_exception('Data after the end');
        }
        return $update;
    }

    /**
     * Reads one struct.
     *
     * @param reader $reader where to read
     * @param int $client id of the client
     * @param int $clock number of the first element
     * @return item
     */
    private static function read_struct(reader $reader, int $client, int $clock): item {
        $info = $reader->byte();
        $kind = $info & 31;
        if ($kind === item::GC || $kind === item::SKIP) {
            return new item($client, $clock, self::positive($reader->uint()), $kind);
        }
        $item = new item($client, $clock, 1, $kind);
        if ($info & 128) {
            $item->origin = [$reader->uint(), $reader->uint()];
        }
        if ($info & 64) {
            $item->rightorigin = [$reader->uint(), $reader->uint()];
        }
        if (!($info & 192)) {
            if ($reader->uint() === 1) {
                $item->root = $reader->string();
            } else {
                $item->parentid = [$reader->uint(), $reader->uint()];
            }
            if ($info & 32) {
                $item->key = $reader->string();
            }
        }
        self::read_content($reader, $item);
        return $item;
    }

    /**
     * Reads the content of an item.
     *
     * @param reader $reader where to read
     * @param item $item gets the content
     */
    private static function read_content(reader $reader, item $item): void {
        switch ($item->kind) {
            case item::DELETED:
                $item->length = self::positive($reader->uint());
                $item->deleted = true;
                break;
            case item::JSON:
            case item::ANY:
                $item->length = self::positive($reader->uint());
                $item->content = [];
                for ($i = 0; $i < $item->length; $i++) {
                    $item->content[] = $item->kind === item::ANY ? $reader->any() : $reader->string();
                }
                break;
            case item::BINARY:
                $item->content = $reader->bytes($reader->uint());
                break;
            case item::STRING:
                $item->content = $reader->string();
                $item->length = self::positive(item::text_length($item->content));
                break;
            case item::EMBED:
                $item->content = $reader->string();
                break;
            case item::FORMAT:
                $item->content = [$reader->string(), $reader->string()];
                break;
            case item::TYPE:
                $kind = $reader->uint();
                if ($kind > shared_type::XMLTEXT) {
                    throw new format_exception('Unknown shared type');
                }
                $named = $kind === shared_type::ELEMENT || $kind === shared_type::HOOK;
                $item->content = new shared_type($kind, $named ? $reader->string() : '', $item);
                break;
            case item::DOC:
                $item->content = [$reader->string(), $reader->any()];
                break;
            default:
                throw new format_exception('Unknown content');
        }
    }

    /**
     * Refuses a length of zero, which would end in a loop.
     *
     * @param int $length the length
     * @return int
     */
    private static function positive(int $length): int {
        if ($length < 1) {
            throw new format_exception('Empty struct');
        }
        return $length;
    }

    /**
     * Writes the update.
     *
     * @return string the bytes
     */
    public function encode(): string {
        $writer = new writer();
        $clients = array_filter($this->structs);
        krsort($clients);
        $writer->uint(count($clients));
        foreach ($clients as $client => $structs) {
            $writer->uint(count($structs));
            $writer->uint($client);
            $writer->uint($structs[0]->clock);
            foreach ($structs as $struct) {
                self::write_struct($writer, $struct);
            }
        }
        $deletes = array_filter($this->deletes);
        krsort($deletes);
        $writer->uint(count($deletes));
        foreach ($deletes as $client => $ranges) {
            $writer->uint($client);
            $writer->uint(count($ranges));
            foreach ($ranges as [$clock, $length]) {
                $writer->uint($clock);
                $writer->uint($length);
            }
        }
        return $writer->data;
    }

    /**
     * Writes one struct.
     *
     * @param writer $writer where to write
     * @param item $item the struct
     */
    private static function write_struct(writer $writer, item $item): void {
        if ($item->kind === item::GC || $item->kind === item::SKIP) {
            $writer->byte($item->kind);
            $writer->uint($item->length);
            return;
        }
        $writer->byte($item->kind | ($item->origin ? 128 : 0) | ($item->rightorigin ? 64 : 0) | ($item->key !== null ? 32 : 0));
        foreach ([$item->origin, $item->rightorigin] as $id) {
            if ($id) {
                $writer->uint($id[0]);
                $writer->uint($id[1]);
            }
        }
        if (!$item->origin && !$item->rightorigin) {
            $holder = $item->parent ? $item->parent->item : null;
            $root = $item->parent && !$holder ? $item->parent->name : $item->root;
            $id = $holder ? [$holder->client, $holder->clock] : $item->parentid;
            if ($id) {
                $writer->uint(0);
                $writer->uint($id[0]);
                $writer->uint($id[1]);
            } else {
                $writer->uint(1);
                $writer->string((string)$root);
            }
            if ($item->key !== null) {
                $writer->string($item->key);
            }
        }
        self::write_content($writer, $item);
    }

    /**
     * Writes the content of an item.
     *
     * @param writer $writer where to write
     * @param item $item the item
     */
    private static function write_content(writer $writer, item $item): void {
        switch ($item->kind) {
            case item::DELETED:
                $writer->uint($item->length);
                break;
            case item::JSON:
                $writer->uint($item->length);
                array_map($writer->string(...), $item->content);
                break;
            case item::ANY:
                $writer->uint($item->length);
                array_map($writer->any(...), $item->content);
                break;
            case item::FORMAT:
                $writer->string($item->content[0]);
                $writer->string($item->content[1]);
                break;
            case item::TYPE:
                $writer->uint($item->content->kind);
                if ($item->content->kind === shared_type::ELEMENT || $item->content->kind === shared_type::HOOK) {
                    $writer->string($item->content->name);
                }
                break;
            case item::DOC:
                $writer->string($item->content[0]);
                $writer->any($item->content[1]);
                break;
            default:
                $writer->string($item->content);
        }
    }

    /**
     * Joins updates that follow each other. They may build on something that is not among them.
     *
     * @param string[] $parts the updates in their order
     * @return string the joined update
     */
    public static function merge(array $parts): string {
        $merged = new self();
        $all = [];
        foreach ($parts as $part) {
            $update = self::decode($part);
            foreach ($update->structs as $client => $structs) {
                $all[$client] ??= [];
                array_push($all[$client], ...array_filter($structs, fn($item) => $item->kind !== item::SKIP));
            }
            foreach ($update->deletes as $client => $ranges) {
                $merged->deletes[$client] = array_merge($merged->deletes[$client] ?? [], $ranges);
            }
        }
        foreach ($all as $client => $structs) {
            // The parts can come in any order. Gaps are filled by other parts or marked again.
            usort($structs, fn($a, $b) => $a->clock <=> $b->clock);
            foreach ($structs as $item) {
                $merged->add($client, $item);
            }
        }
        foreach ($merged->deletes as &$ranges) {
            sort($ranges);
            $joined = [];
            foreach ($ranges as [$clock, $length]) {
                $last = count($joined) - 1;
                if ($last >= 0 && $clock <= $joined[$last][0] + $joined[$last][1]) {
                    $joined[$last][1] = max($joined[$last][1], $clock + $length - $joined[$last][0]);
                } else {
                    $joined[] = [$clock, $length];
                }
            }
            $ranges = $joined;
        }
        return $merged->encode();
    }

    /**
     * Adds a struct behind those of the same client.
     *
     * @param int $client id of the client
     * @param item $item the struct
     */
    private function add(int $client, item $item): void {
        $last = empty($this->structs[$client]) ? null : end($this->structs[$client]);
        $end = $last ? $last->clock + $last->length : $item->clock;
        if ($item->clock + $item->length <= $end) {
            return;
        }
        if ($item->clock > $end) {
            $this->structs[$client][] = new item($client, $end, $item->clock - $end, item::SKIP);
        } else if ($item->clock < $end) {
            $item = $item->split($end - $item->clock);
        }
        // Only text is joined. A list of values can also be the history of a key, which has to stay apart.
        $text = in_array($item->kind, [item::STRING, item::GC, item::DELETED], true);
        if (!$last || !$text || !$last->join($item, true)) {
            $this->structs[$client][] = $item;
        }
    }

    /**
     * Gives clients new ids. Needed when one template is the start of several documents that are joined later.
     *
     * @param callable $rename gets the old id of a client and returns the new one
     */
    public function rename_clients(callable $rename): void {
        $structs = [];
        foreach ($this->structs as $client => $list) {
            foreach ($list as $item) {
                $item->client = $rename($item->client);
                foreach (['origin', 'rightorigin', 'parentid'] as $field) {
                    if ($item->$field) {
                        $item->$field = [$rename($item->$field[0]), $item->$field[1]];
                    }
                }
            }
            $structs[$rename($client)] = $list;
        }
        $this->structs = $structs;
        $deletes = [];
        foreach ($this->deletes as $client => $ranges) {
            $deletes[$rename($client)] = $ranges;
        }
        $this->deletes = $deletes;
    }
}
