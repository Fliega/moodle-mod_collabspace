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
 * One struct of a Yjs document: a piece of content, a deleted range or a gap.
 *
 * The names follow the source of Yjs, to make both easy to compare.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class item {
    /** @var int A range whose content is gone together with its parent. */
    public const GC = 0;
    /** @var int A deleted range. */
    public const DELETED = 1;
    /** @var int A list of JSON texts, only in old documents. */
    public const JSON = 2;
    /** @var int Bytes. */
    public const BINARY = 3;
    /** @var int Text. */
    public const STRING = 4;
    /** @var int An object inside of a text. */
    public const EMBED = 5;
    /** @var int Start or end of a text format. */
    public const FORMAT = 6;
    /** @var int A nested type. */
    public const TYPE = 7;
    /** @var int A list of values. */
    public const ANY = 8;
    /** @var int A nested document. */
    public const DOC = 9;
    /** @var int A gap in an update. */
    public const SKIP = 10;

    /** @var int[]|null Id of the left neighbour at the time of writing. */
    public ?array $origin = null;
    /** @var int[]|null Id of the right neighbour at the time of writing. */
    public ?array $rightorigin = null;
    /** @var string|null Name of the root type, if the parent is one. */
    public ?string $root = null;
    /** @var int[]|null Id of the item that holds the parent type. */
    public ?array $parentid = null;
    /** @var string|null Key, if the parent is a map. */
    public ?string $key = null;
    /** @var mixed The content. */
    public mixed $content = null;
    /** @var item|null Left neighbour. */
    public ?item $left = null;
    /** @var item|null Right neighbour. */
    public ?item $right = null;
    /** @var shared_type|null The type this item is part of. */
    public ?shared_type $parent = null;
    /** @var bool True once it was deleted. */
    public bool $deleted = false;

    /**
     * Constructor.
     *
     * @param int $client id of the client that wrote it
     * @param int $clock number of the first element
     * @param int $length number of elements
     * @param int $kind one of the constants
     */
    public function __construct(
        /** @var int Id of the client. */
        public int $client,
        /** @var int Number of the first element. */
        public int $clock,
        /** @var int Number of elements. */
        public int $length,
        /** @var int One of the constants. */
        public int $kind
    ) {
    }

    /**
     * Length of a text as JavaScript counts it.
     *
     * @param string $text UTF-8
     * @return int number of UTF-16 units
     */
    public static function text_length(string $text): int {
        if (mb_check_encoding($text, 'ASCII')) {
            return strlen($text);
        }
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /**
     * Cuts the item in two. The item keeps the first part.
     *
     * @param int $offset length of the first part
     * @return item the second part
     */
    public function split(int $offset): item {
        $rest = new item($this->client, $this->clock + $offset, $this->length - $offset, $this->kind);
        if ($this->kind !== self::GC && $this->kind !== self::SKIP) {
            $rest->origin = [$this->client, $this->clock + $offset - 1];
            $rest->rightorigin = $this->rightorigin;
            $rest->key = $this->key;
            $rest->parent = $this->parent;
            $rest->deleted = $this->deleted;
            $rest->left = $this;
            $rest->right = $this->right;
            if ($this->right) {
                $this->right->left = $rest;
            }
            $this->right = $rest;
        }
        [$this->content, $rest->content] = $this->split_content($offset);
        $this->length = $offset;
        return $rest;
    }

    /**
     * Cuts the content in two.
     *
     * @param int $offset length of the first part
     * @return array both parts
     */
    private function split_content(int $offset): array {
        if ($this->kind === self::STRING) {
            if (mb_check_encoding($this->content, 'ASCII')) {
                return [substr($this->content, 0, $offset), substr($this->content, $offset)];
            }
            $wide = mb_convert_encoding($this->content, 'UTF-16LE', 'UTF-8');
            $first = substr($wide, 0, $offset * 2);
            $second = substr($wide, $offset * 2);
            if ((ord($first[$offset * 2 - 1]) & 0xfc) === 0xd8) {
                // The cut goes through a sign of two units. Yjs puts a replacement on both sides.
                $first = substr($first, 0, -2) . "\xfd\xff";
                $second = "\xfd\xff" . substr($second, 2);
            }
            return [mb_convert_encoding($first, 'UTF-8', 'UTF-16LE'), mb_convert_encoding($second, 'UTF-8', 'UTF-16LE')];
        }
        if ($this->kind === self::ANY || $this->kind === self::JSON) {
            return [array_slice($this->content, 0, $offset), array_slice($this->content, $offset)];
        }
        return [null, null];
    }

    /**
     * Joins the next struct of the same client to this one, if nothing is lost by it.
     *
     * @param item $next the struct that follows
     * @param bool $adjacent true if both also stand side by side in the document
     * @return bool true if it was joined
     */
    public function join(item $next, bool $adjacent): bool {
        if ($this->kind !== $next->kind || $this->clock + $this->length !== $next->clock) {
            return false;
        }
        if ($this->kind !== self::GC && $this->kind !== self::SKIP) {
            if (
                !$adjacent || $this->deleted !== $next->deleted || $next->rightorigin !== $this->rightorigin
                || $next->origin !== [$this->client, $this->clock + $this->length - 1]
            ) {
                return false;
            }
            if ($this->kind === self::STRING) {
                $this->content .= $next->content;
            } else if ($this->kind === self::ANY || $this->kind === self::JSON) {
                $this->content = array_merge($this->content, $next->content);
            } else if ($this->kind !== self::DELETED) {
                return false;
            }
        }
        $this->length += $next->length;
        return true;
    }
}
