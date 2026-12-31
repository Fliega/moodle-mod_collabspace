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
 * A Yjs document in PHP. It applies updates in the same way as Yjs does and writes the merged state.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class document {
    /** @var item[][] Structs by client, without gaps. */
    private array $clients = [];

    /** @var int[] Next clock of each client. */
    private array $state = [];

    /** @var shared_type[] Root types by name. */
    private array $roots = [];

    /** @var update[] Updates that wait for structs that have not arrived. */
    private array $waiting = [];

    /**
     * Next clock of each client.
     *
     * @return int[]
     */
    public function state(): array {
        return $this->state;
    }

    /**
     * True if an update could not be applied because structs are missing.
     *
     * @return bool
     */
    public function incomplete(): bool {
        return (bool)$this->waiting;
    }

    /**
     * A root type.
     *
     * @param string $name its name
     * @return shared_type
     */
    public function root(string $name): shared_type {
        return $this->roots[$name] ??= new shared_type(-1, $name);
    }

    /**
     * Names of the root types that are in use.
     *
     * @return string[]
     */
    public function root_names(): array {
        return array_map('strval', array_keys($this->roots));
    }

    /**
     * Applies an update.
     *
     * @param update|string $update the update or its bytes
     */
    public function apply(update|string $update): void {
        $this->waiting[] = is_string($update) ? update::decode($update) : $update;
        do {
            $before = [array_sum($this->state), count($this->waiting)];
            $waiting = $this->waiting;
            $this->waiting = [];
            foreach ($waiting as $one) {
                if (!$this->apply_one($one)) {
                    $this->waiting[] = $one;
                }
            }
        } while ($this->waiting && $before !== [array_sum($this->state), count($this->waiting)]);
    }

    /**
     * Applies as much of an update as possible.
     *
     * @param update $update the update, loses the structs that were applied
     * @return bool true if everything was applied
     */
    private function apply_one(update $update): bool {
        do {
            $progress = false;
            foreach ($update->structs as $client => &$structs) {
                $used = 0;
                foreach ($structs as $item) {
                    $state = $this->state[$client] ?? 0;
                    if ($item->clock > $state || $item->kind === item::SKIP && $item->clock + $item->length > $state) {
                        break;
                    }
                    if ($item->clock + $item->length > $state) {
                        if (!$this->available($item)) {
                            break;
                        }
                        $this->integrate($item, $state - $item->clock);
                    }
                    $used++;
                }
                if ($used) {
                    $progress = true;
                    $structs = array_slice($structs, $used);
                }
            }
            unset($structs);
            $update->structs = array_filter($update->structs);
        } while ($update->structs && $progress);
        $complete = !$update->structs;
        foreach ($update->deletes as $client => $ranges) {
            foreach ($ranges as [$clock, $length]) {
                $complete = $this->delete_range($client, $clock, $length) && $complete;
            }
        }
        return $complete;
    }

    /**
     * True if everything an item refers to is there.
     *
     * @param item $item the item
     * @return bool
     */
    private function available(item $item): bool {
        foreach ([$item->origin, $item->rightorigin, $item->parentid] as $id) {
            if ($id && $id[1] >= ($this->state[$id[0]] ?? 0)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Position of the struct that holds an element.
     *
     * @param int $client id of the client
     * @param int $clock number of the element
     * @return int
     */
    private function find(int $client, int $clock): int {
        $structs = $this->clients[$client];
        $low = 0;
        $high = count($structs) - 1;
        while ($low < $high) {
            $middle = ($low + $high + 1) >> 1;
            if ($structs[$middle]->clock <= $clock) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        return $low;
    }

    /**
     * The struct that holds an element.
     *
     * @param int $client id of the client
     * @param int $clock number of the element
     * @return item|null
     */
    public function item(int $client, int $clock): ?item {
        return $clock < ($this->state[$client] ?? 0) ? $this->clients[$client][$this->find($client, $clock)] : null;
    }

    /**
     * The struct that starts with an element. Cuts a struct if needed.
     *
     * @param int $client id of the client
     * @param int $clock number of the element
     * @return item
     */
    private function starting(int $client, int $clock): item {
        $index = $this->find($client, $clock);
        $item = $this->clients[$client][$index];
        if ($item->clock < $clock) {
            $rest = $item->split($clock - $item->clock);
            array_splice($this->clients[$client], $index + 1, 0, [$rest]);
            $this->fix_map($rest);
            return $rest;
        }
        return $item;
    }

    /**
     * The struct that ends with an element. Cuts a struct if needed.
     *
     * @param int $client id of the client
     * @param int $clock number of the element
     * @return item
     */
    private function ending(int $client, int $clock): item {
        $index = $this->find($client, $clock);
        $item = $this->clients[$client][$index];
        if ($item->clock + $item->length - 1 > $clock) {
            $rest = $item->split($clock - $item->clock + 1);
            array_splice($this->clients[$client], $index + 1, 0, [$rest]);
            $this->fix_map($rest);
        }
        return $item;
    }

    /**
     * After a cut, the second part is the newest item of its key.
     *
     * @param item $rest the second part
     */
    private function fix_map(item $rest): void {
        if ($rest->key !== null && !$rest->right && $rest->parent) {
            $rest->parent->map[$rest->key] = $rest;
        }
    }

    /**
     * Puts an item into the document.
     *
     * @param item $item the item
     * @param int $offset number of elements at its start that are there already
     */
    private function integrate(item $item, int $offset): void {
        if ($item->kind !== item::GC) {
            $this->connect($item);
        }
        if ($offset > 0) {
            if ($item->kind === item::GC || !$item->parent) {
                $item->clock += $offset;
                $item->length -= $offset;
            } else {
                $item->right = $item->left = null;
                $rest = $item->split($offset);
                $rest->left = $this->ending($rest->client, $rest->clock - 1);
                $rest->right = $rest->rightorigin ? $this->starting(...$rest->rightorigin) : null;
                $item = $rest;
            }
        }
        if ($item->kind !== item::GC && $item->parent && $item->left?->kind !== item::GC) {
            $this->place($item);
        } else {
            $item = new item($item->client, $item->clock, $item->length, item::GC);
            $item->deleted = true;
        }
        $this->clients[$item->client][] = $item;
        $this->state[$item->client] = $item->clock + $item->length;
        $holder = $item->parent?->item;
        if (!$item->deleted && ($holder && $holder->deleted || $item->key !== null && $item->right)) {
            $this->delete($item);
        }
    }

    /**
     * Finds the neighbours and the parent of a new item.
     *
     * @param item $item the item
     */
    private function connect(item $item): void {
        $item->left = $item->origin ? $this->ending(...$item->origin) : null;
        $item->right = $item->rightorigin ? $this->starting(...$item->rightorigin) : null;
        $gone = $item->left?->kind === item::GC || $item->right?->kind === item::GC;
        if ($gone) {
            $item->parent = null;
        } else if ($item->left || $item->right) {
            $near = $item->left ?? $item->right;
            $item->parent = $near->parent;
            $item->key = $near->key;
        } else if ($item->parentid) {
            $holder = $this->item(...$item->parentid);
            $item->parent = $holder->kind === item::TYPE ? $holder->content : null;
        } else {
            $item->parent = $this->root((string)$item->root);
        }
    }

    /**
     * Puts an item between its neighbours. Items that were written at the same place at the same time get the order
     * that every copy of the document gives them.
     *
     * @param item $item the item
     */
    private function place(item $item): void {
        $parent = $item->parent;
        $left = $item->left;
        if (!$left && (!$item->right || $item->right->left) || $left && $left->right !== $item->right) {
            $other = $left ? $left->right : $this->first($parent, $item->key);
            $conflicts = [];
            $before = [];
            while ($other && $other !== $item->right) {
                $before[spl_object_id($other)] = true;
                $conflicts[spl_object_id($other)] = true;
                if ($item->origin === $other->origin) {
                    if ($other->client < $item->client) {
                        $left = $other;
                        $conflicts = [];
                    } else if ($item->rightorigin === $other->rightorigin) {
                        break;
                    }
                } else {
                    $origin = $other->origin ? spl_object_id($this->item(...$other->origin)) : 0;
                    if (!isset($before[$origin])) {
                        break;
                    }
                    if (!isset($conflicts[$origin])) {
                        $left = $other;
                        $conflicts = [];
                    }
                }
                $other = $other->right;
            }
        }
        $item->left = $left;
        if ($left) {
            $item->right = $left->right;
            $left->right = $item;
        } else {
            $item->right = $this->first($parent, $item->key);
            if ($item->key === null) {
                $parent->start = $item;
            }
        }
        if ($item->right) {
            $item->right->left = $item;
        } else if ($item->key !== null) {
            $parent->map[$item->key] = $item;
            if ($left) {
                $this->delete($left);
            }
        }
    }

    /**
     * First item of a list or of the history of a key.
     *
     * @param shared_type $parent the type
     * @param string|null $key the key, null for the list
     * @return item|null
     */
    private function first(shared_type $parent, ?string $key): ?item {
        if ($key === null) {
            return $parent->start;
        }
        $item = $parent->map[$key] ?? null;
        while ($item && $item->left) {
            $item = $item->left;
        }
        return $item;
    }

    /**
     * Marks an item and everything inside of it as deleted.
     *
     * @param item $item the item
     */
    private function delete(item $item): void {
        $open = [$item];
        while ($item = array_pop($open)) {
            if ($item->deleted) {
                continue;
            }
            $item->deleted = true;
            if ($item->kind === item::TYPE) {
                for ($child = $item->content->start; $child; $child = $child->right) {
                    $open[] = $child;
                }
                array_push($open, ...array_values($item->content->map));
            }
        }
    }

    /**
     * Deletes a range of elements.
     *
     * @param int $client id of the client
     * @param int $clock number of the first element
     * @param int $length number of elements
     * @return bool false if some of them have not arrived
     */
    private function delete_range(int $client, int $clock, int $length): bool {
        $state = $this->state[$client] ?? 0;
        $end = min($clock + $length, $state);
        if ($clock < $end) {
            $this->starting($client, $clock);
            $this->ending($client, $end - 1);
            for ($i = $this->find($client, $clock); $i < count($this->clients[$client]); $i++) {
                if ($this->clients[$client][$i]->clock >= $end) {
                    break;
                }
                $this->delete($this->clients[$client][$i]);
            }
        }
        return $clock + $length <= $state;
    }

    /**
     * Content of deleted items is not written, content inside of deleted items leaves only its length.
     *
     * @param item $item the item
     * @return item what to write
     */
    private static function reduce(item $item): item {
        if (!$item->deleted || $item->kind === item::GC) {
            return $item;
        }
        $gone = (bool)$item->parent->item?->deleted;
        $copy = new item($item->client, $item->clock, $item->length, $gone ? item::GC : item::DELETED);
        $copy->deleted = true;
        if (!$gone) {
            foreach (['origin', 'rightorigin', 'key', 'parent'] as $field) {
                $copy->$field = $item->$field;
            }
        }
        return $copy;
    }

    /**
     * The whole state as one update.
     *
     * @param int[] $known clocks the receiver has already, by client
     * @return update
     */
    public function to_update(array $known = []): update {
        $update = new update();
        foreach ($this->clients as $client => $structs) {
            $list = [];
            $previous = null;
            foreach ($structs as $item) {
                if ($item->deleted) {
                    $ranges = $update->deletes[$client] ?? [];
                    $last = count($ranges) - 1;
                    if ($last >= 0 && $ranges[$last][0] + $ranges[$last][1] === $item->clock) {
                        $update->deletes[$client][$last][1] += $item->length;
                    } else {
                        $update->deletes[$client][] = [$item->clock, $item->length];
                    }
                }
                if ($item->clock + $item->length <= ($known[$client] ?? 0)) {
                    continue;
                }
                $copy = clone self::reduce($item);
                if (!$list || !end($list)->join($copy, $previous->right === $item)) {
                    $list[] = $copy;
                }
                $previous = $item;
            }
            if ($list) {
                // A receiver that has the first elements already skips them itself.
                $update->structs[$client] = $list;
            }
        }
        return $update;
    }

    /**
     * The whole state as bytes.
     *
     * @param int[] $known clocks the receiver has already, by client
     * @return string
     */
    public function encode(array $known = []): string {
        return $this->to_update($known)->encode();
    }

    /**
     * All structs, for statistics.
     *
     * @return \Generator
     */
    public function structs(): \Generator {
        foreach ($this->clients as $structs) {
            yield from $structs;
        }
    }
}
