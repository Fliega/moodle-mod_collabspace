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
use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\shared_type;
use mod_collabspace\local\yjs\update;

/**
 * Checks that a change stays out of the sections that belong to other roles.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class zones {
    /**
     * Constructor.
     *
     * @param document $document the state before the change
     * @param string[] $myroles roles of the person
     */
    public function __construct(
        /** @var document The state before the change. */
        private readonly document $document,
        /** @var string[] Roles of the person. */
        private readonly array $myroles
    ) {
    }

    /**
     * Applies a change to the document and says if it was allowed.
     *
     * @param update $update the change
     * @return bool
     */
    public function allows(update $update): bool {
        foreach ($update->deletes as $client => $ranges) {
            foreach ($ranges as [$clock, $length]) {
                if (!$this->may_delete($client, $clock, $length)) {
                    return false;
                }
            }
        }
        $before = $this->document->state();
        $clients = array_keys($update->structs);
        $this->document->apply($update);
        foreach ($clients as $client) {
            $clock = $before[$client] ?? 0;
            while ($item = $this->document->item($client, $clock)) {
                if (!$this->may_write($item)) {
                    return false;
                }
                $clock = $item->clock + $item->length;
            }
        }
        return true;
    }

    /**
     * True if a range of elements may be deleted.
     *
     * @param int $client id of the client
     * @param int $clock number of the first element
     * @param int $length number of elements
     * @return bool
     */
    private function may_delete(int $client, int $clock, int $length): bool {
        $end = $clock + $length;
        while ($clock < $end && $item = $this->document->item($client, $clock)) {
            if (!$item->deleted && (self::holds_zone($item) || !$this->is_open($item))) {
                return false;
            }
            $clock = $item->clock + $item->length;
        }
        return true;
    }

    /**
     * True if a new item is at an allowed place.
     *
     * @param item $item the item
     * @return bool
     */
    private function may_write(item $item): bool {
        if ($item->kind === item::TYPE && self::role($item->content) !== null) {
            return false;
        }
        // An attribute of the section itself: its role or its label.
        if ($item->key !== null && $item->parent && self::role($item->parent) !== null) {
            return false;
        }
        return $this->is_open($item);
    }

    /**
     * Role of a section.
     *
     * @param shared_type $type any node
     * @return string|null null if it is no section with a role
     */
    private static function role(shared_type $type): ?string {
        $role = $type->kind === shared_type::ELEMENT && $type->name === 'zone' ? render::scalar($type->get('role')) : '';
        return $role === '' ? null : $role;
    }

    /**
     * True if no section around an item belongs to somebody else.
     *
     * @param item $item the item
     * @return bool
     */
    private function is_open(item $item): bool {
        for ($type = $item->parent; $type; $type = $type->item?->parent) {
            $role = self::role($type);
            if ($role !== null && !in_array($role, $this->myroles, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * True if an item is a section with a role or has one inside.
     *
     * @param item $item the item
     * @return bool
     */
    private static function holds_zone(item $item): bool {
        $open = $item->kind === item::TYPE ? [$item->content] : [];
        while ($type = array_pop($open)) {
            if (self::role($type) !== null) {
                return true;
            }
            foreach ($type->kind === shared_type::ELEMENT ? $type->items() : [] as $child) {
                if ($child->kind === item::TYPE) {
                    $open[] = $child->content;
                }
            }
        }
        return false;
    }
}
