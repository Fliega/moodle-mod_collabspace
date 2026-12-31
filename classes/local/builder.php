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
use mod_collabspace\local\yjs\shared_type;
use mod_collabspace\local\yjs\update;

/**
 * Writes content into a new Yjs document on the server: templates and the start of the group phase.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class builder {
    /** @var update What was written so far. */
    public readonly update $update;

    /** @var int[] Next clock by client. */
    private array $clocks = [];

    /** @var array Last item of each list, by object id of the type. */
    private array $last = [];

    /** @var shared_type[] Root types by name. */
    private array $roots = [];

    /**
     * Constructor.
     *
     * @param int $client client id that writes
     */
    public function __construct(
        /** @var int Client id that writes. */
        public int $client
    ) {
        $this->update = new update();
    }

    /**
     * A new client id. Yjs uses random numbers of 32 bits.
     *
     * @return int
     */
    public static function new_client(): int {
        return random_int(1, 0xffffffff);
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
     * Adds an item.
     *
     * @param int $kind kind of the content
     * @param shared_type $parent where it goes
     * @param string|null $key key of a map, null for the end of a list
     * @param int $length number of elements
     * @return item
     */
    private function item(int $kind, shared_type $parent, ?string $key, int $length = 1): item {
        $clock = $this->clocks[$this->client] ?? 0;
        $item = new item($this->client, $clock, $length, $kind);
        $this->clocks[$this->client] = $clock + $length;
        $item->parent = $parent;
        $item->key = $key;
        if ($key === null) {
            $last = $this->last[spl_object_id($parent)] ?? null;
            $item->origin = $last ? [$last->client, $last->clock + $last->length - 1] : null;
            $this->last[spl_object_id($parent)] = $item;
        }
        $this->update->structs[$this->client][] = $item;
        return $item;
    }

    /**
     * Sets a value of a map or an attribute of an element.
     *
     * @param shared_type $parent the map or element
     * @param string $key the key
     * @param mixed $value the value
     */
    public function set(shared_type $parent, string $key, mixed $value): void {
        $this->item(item::ANY, $parent, $key)->content = [$value];
    }

    /**
     * Adds a nested type.
     *
     * @param shared_type $parent where it goes
     * @param int $kind kind of the type
     * @param string $name name of an element
     * @return shared_type
     */
    private function nested(shared_type $parent, int $kind, string $name = ''): shared_type {
        $item = $this->item(item::TYPE, $parent, null);
        $item->content = new shared_type($kind, $name, $item);
        return $item->content;
    }

    /**
     * Adds an element with attributes and children.
     *
     * @param shared_type $parent where it goes
     * @param string $name name of the node of the editor
     * @param array $attributes attributes by name
     * @param array $children texts, or arrays with name, attributes and children
     * @return shared_type the element
     */
    public function element(shared_type $parent, string $name, array $attributes = [], array $children = []): shared_type {
        $element = $this->nested($parent, shared_type::ELEMENT, $name);
        foreach ($attributes as $key => $value) {
            $this->set($element, $key, $value);
        }
        foreach ($children as $child) {
            if (is_array($child)) {
                $this->element($element, $child[0], $child[1] ?? [], $child[2] ?? []);
            } else if ($child !== '') {
                $this->text($this->nested($element, shared_type::XMLTEXT), $child);
            }
        }
        return $element;
    }

    /**
     * Adds text at the end of a text type.
     *
     * @param shared_type $parent the text type
     * @param string $text the text
     */
    public function text(shared_type $parent, string $text): void {
        if ($text !== '') {
            $this->item(item::STRING, $parent, null, item::text_length($text))->content = $text;
        }
    }

    /**
     * Number of elements each client has written.
     *
     * @return int[]
     */
    public function clocks(): array {
        return $this->clocks;
    }
}
