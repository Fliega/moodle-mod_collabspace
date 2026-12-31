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
 * A shared type: list, map, text or element.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shared_type {
    /** @var int List. */
    public const LIST = 0;
    /** @var int Map. */
    public const MAP = 1;
    /** @var int Text. */
    public const TEXT = 2;
    /** @var int XML element. */
    public const ELEMENT = 3;
    /** @var int XML fragment. */
    public const FRAGMENT = 4;
    /** @var int XML hook, not used by any mode. */
    public const HOOK = 5;
    /** @var int XML text. */
    public const XMLTEXT = 6;

    /** @var item|null First item of the list. */
    public ?item $start = null;
    /** @var item[] Newest item of each key. */
    public array $map = [];

    /**
     * Constructor.
     *
     * @param int $kind one of the constants, -1 for a root type
     * @param string $name name of the element or of the root type
     * @param item|null $item the item that holds this type, null for a root type
     */
    public function __construct(
        /** @var int One of the constants. */
        public readonly int $kind,
        /** @var string Name of the element or of the root type. */
        public readonly string $name = '',
        /** @var item|null The item that holds this type. */
        public ?item $item = null
    ) {
    }

    /**
     * The items that are not deleted, in order.
     *
     * @return \Generator
     */
    public function items(): \Generator {
        for ($item = $this->start; $item; $item = $item->right) {
            if (!$item->deleted) {
                yield $item;
            }
        }
    }

    /**
     * The value of a key.
     *
     * @param string $key the key
     * @return mixed a value, a type, or null
     */
    public function get(string $key): mixed {
        $item = $this->map[$key] ?? null;
        if (!$item || $item->deleted) {
            return null;
        }
        return $item->kind === item::ANY ? end($item->content) : $item->content;
    }

    /**
     * Keys and values of a map.
     *
     * @return array
     */
    public function values(): array {
        $values = [];
        foreach ($this->map as $key => $item) {
            if (!$item->deleted) {
                $values[$key] = $this->get((string)$key);
            }
        }
        return $values;
    }

    /**
     * The text of a text type.
     *
     * @return string
     */
    public function text(): string {
        $text = '';
        foreach ($this->items() as $item) {
            if ($item->kind === item::STRING) {
                $text .= $item->content;
            }
        }
        return $text;
    }
}
