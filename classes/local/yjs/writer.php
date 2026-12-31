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
 * Writes the binary encoding of lib0, which Yjs uses for its updates.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class writer {
    /** @var string The bytes written so far. */
    public string $data = '';

    /**
     * Writes one byte.
     *
     * @param int $byte 0 to 255
     */
    public function byte(int $byte): void {
        $this->data .= chr($byte);
    }

    /**
     * Writes a whole number.
     *
     * @param int $number not negative
     */
    public function uint(int $number): void {
        while ($number > 127) {
            $this->data .= chr(128 | ($number & 127));
            $number >>= 7;
        }
        $this->data .= chr($number);
    }

    /**
     * Writes a text.
     *
     * @param string $text UTF-8
     */
    public function string(string $text): void {
        $this->uint(strlen($text));
        $this->data .= $text;
    }

    /**
     * Writes a value of any type.
     *
     * @param mixed $value the value
     */
    public function any(mixed $value): void {
        if ($value === null) {
            $this->byte(126);
        } else if (is_bool($value)) {
            $this->byte($value ? 120 : 121);
        } else if (is_int($value) && abs($value) <= 0x7fffffff) {
            $this->byte(125);
            $this->int($value);
        } else if (is_int($value) || is_float($value)) {
            $this->byte(123);
            $this->data .= pack('E', (float)$value);
        } else if (is_string($value)) {
            $this->byte(119);
            $this->string($value);
        } else if ($value instanceof undefined) {
            $this->byte(127);
        } else if ($value instanceof binary) {
            $this->byte(116);
            $this->string($value->data);
        } else if (is_array($value) && array_is_list($value)) {
            $this->byte(117);
            $this->uint(count($value));
            foreach ($value as $part) {
                $this->any($part);
            }
        } else {
            $value = (array)$value;
            $this->byte(118);
            $this->uint(count($value));
            foreach ($value as $key => $part) {
                $this->string((string)$key);
                $this->any($part);
            }
        }
    }

    /**
     * Writes a signed number.
     *
     * @param int $number the number
     */
    private function int(int $number): void {
        $negative = $number < 0;
        $number = abs($number);
        $this->byte(($number > 63 ? 128 : 0) | ($negative ? 64 : 0) | ($number & 63));
        $number >>= 6;
        while ($number > 0) {
            $this->byte(($number > 127 ? 128 : 0) | ($number & 127));
            $number >>= 7;
        }
    }
}
