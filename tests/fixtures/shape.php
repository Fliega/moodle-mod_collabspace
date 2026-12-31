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

/**
 * Reads a Yjs document into plain values, to compare it with what Yjs says.
 *
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_collabspace\local\yjs\document;
use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\shared_type;
use mod_collabspace\local\yjs\undefined;

/**
 * Plain values of a shared type or of a value inside of one.
 *
 * @param mixed $value the type or value
 * @return mixed
 */
function mod_collabspace_plain(mixed $value): mixed {
    if ($value instanceof undefined) {
        return null;
    }
    if (!$value instanceof shared_type) {
        return $value;
    }
    if ($value->kind === shared_type::TEXT || $value->kind === shared_type::XMLTEXT || $value->name === 'text') {
        return $value->text();
    }
    $values = array_map(mod_collabspace_plain(...), $value->values());
    ksort($values, SORT_STRING);
    if ($value->kind === shared_type::MAP || $value->name === 'map') {
        return (object)$values;
    }
    $children = [];
    foreach ($value->items() as $item) {
        array_push(
            $children,
            ...array_map(mod_collabspace_plain(...), $item->kind === item::ANY ? $item->content : [$item->content])
        );
    }
    if ($value->kind === shared_type::ELEMENT) {
        return ['name' => $value->name, 'attributes' => (object)$values, 'children' => $children];
    }
    return $children;
}

/**
 * Plain values of the four root types of the test documents.
 *
 * @param document $document the document
 * @return array
 */
function mod_collabspace_shape(document $document): array {
    return array_map(fn($name) => mod_collabspace_plain($document->root($name)), ['text' => 'text', 'map' => 'map', 'xml' => 'xml',
        'list' => 'list']);
}
