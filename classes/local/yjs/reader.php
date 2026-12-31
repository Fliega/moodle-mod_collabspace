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
 * Reads the binary encoding of lib0, which Yjs uses for its updates.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reader {
    /** @var int How deep lists and objects may be nested. */
    private const MAXDEPTH = 40;

    /** @var int Position of the next byte. */
    private int $pos = 0;

    /** @var int Number of bytes. */
    private int $end;

    /**
     * Constructor.
     *
     * @param string $data the bytes
     */
    public function __construct(
        /** @var string The bytes. */
        private readonly string $data
    ) {
        $this->end = strlen($data);
    }

    /**
     * True once every byte was read.
     *
     * @return bool
     */
    public function finished(): bool {
        return $this->pos >= $this->end;
    }

    /**
     * Reads one byte.
     *
     * @return int
     */
    public function byte(): int {
        if ($this->pos >= $this->end) {
            throw new format_exception('Unexpected end of data');
        }
        return ord($this->data[$this->pos++]);
    }

    /**
     * Reads a number of bytes.
     *
     * @param int $length how many
     * @return string
     */
    public function bytes(int $length): string {
        if ($length < 0 || $length > $this->end - $this->pos) {
            throw new format_exception('Unexpected end of data');
        }
        $part = substr($this->data, $this->pos, $length);
        $this->pos += $length;
        return $part;
    }

    /**
     * Reads a whole number of variable length.
     *
     * @return int
     */
    public function uint(): int {
        $byte = $this->byte();
        if ($byte < 128) {
            return $byte;
        }
        $number = $byte & 127;
        $shift = 7;
        do {
            $byte = $this->byte();
            if ($shift > 49) {
                throw new format_exception('Number out of range');
            }
            $number |= ($byte & 127) << $shift;
            $shift += 7;
        } while ($byte > 127);
        return $number;
    }

    /**
     * Reads a signed number of variable length.
     *
     * @return int
     */
    private function int(): int {
        $byte = $this->byte();
        $number = $byte & 63;
        $negative = ($byte & 64) > 0;
        $shift = 6;
        while ($byte > 127) {
            $byte = $this->byte();
            if ($shift > 55) {
                throw new format_exception('Number out of range');
            }
            $number |= ($byte & 127) << $shift;
            $shift += 7;
        }
        return $negative ? -$number : $number;
    }

    /**
     * Reads a text.
     *
     * @return string UTF-8
     */
    public function string(): string {
        $text = $this->bytes($this->uint());
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new format_exception('Text is not UTF-8');
        }
        return $text;
    }

    /**
     * Reads a value of any type. Objects become stdClass, lists become arrays.
     *
     * @param int $depth how deep the value is nested
     * @return mixed
     */
    public function any(int $depth = 0): mixed {
        if ($depth > self::MAXDEPTH) {
            throw new format_exception('Nested too deeply');
        }
        $type = $this->byte();
        switch ($type) {
            case 127:
                return new undefined();
            case 126:
                return null;
            case 125:
                return $this->int();
            case 124:
                return unpack('G', $this->bytes(4))[1];
            case 123:
                return unpack('E', $this->bytes(8))[1];
            case 122:
                return unpack('J', $this->bytes(8))[1];
            case 121:
                return false;
            case 120:
                return true;
            case 119:
                return $this->string();
            case 118:
                $object = new \stdClass();
                for ($i = $this->uint(); $i > 0; $i--) {
                    $key = $this->string();
                    if (str_starts_with($key, "\0")) {
                        throw new format_exception('Unusable key');
                    }
                    $object->{$key} = $this->any($depth + 1);
                }
                return $object;
            case 117:
                $list = [];
                for ($i = $this->uint(); $i > 0; $i--) {
                    $list[] = $this->any($depth + 1);
                }
                return $list;
            case 116:
                return new binary($this->bytes($this->uint()));
        }
        throw new format_exception('Unknown type of value');
    }
}
