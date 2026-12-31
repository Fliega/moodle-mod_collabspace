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

use mod_collabspace\local\builder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/collabspace/tests/fixtures/shape.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\yjs\document::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\yjs\update::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\yjs\shared_type::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\yjs\item::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\yjs\reader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\yjs\writer::class)]
/**
 * Tests that documents of the browser are read and written without loss.
 *
 * @covers     \mod_collabspace\local\yjs\document
 * @covers     \mod_collabspace\local\yjs\update
 * @covers     \mod_collabspace\local\yjs\shared_type
 * @covers     \mod_collabspace\local\yjs\item
 * @covers     \mod_collabspace\local\yjs\reader
 * @covers     \mod_collabspace\local\yjs\writer
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class document_test extends \basic_testcase {
    /**
     * Documents that Yjs has made from random edits of several people.
     *
     * @return \stdClass[]
     */
    private static function cases(): array {
        return json_decode(file_get_contents(__DIR__ . '/../../fixtures/yjs.json'));
    }

    /**
     * Content of a document as text, to compare it.
     *
     * @param document $document the document
     * @return string
     */
    private static function shape(document $document): string {
        return json_encode(mod_collabspace_shape($document));
    }

    public function test_same_content_as_the_browser(): void {
        foreach (self::cases() as $number => $case) {
            $document = new document();
            foreach ($case->updates as $update) {
                $document->apply(base64_decode($update));
            }
            $want = json_encode($case->content);
            $this->assertSame($want, self::shape($document), "Case {$number} from single updates");
            $this->assertFalse($document->incomplete());
            $state = new document();
            $state->apply(base64_decode($case->state));
            $this->assertSame($want, self::shape($state), "Case {$number} from the whole state");
            $again = new document();
            $again->apply($document->encode());
            $this->assertSame($want, self::shape($again), "Case {$number} written and read again");
        }
    }

    public function test_order_and_repetition_do_not_matter(): void {
        foreach (self::cases() as $number => $case) {
            $document = new document();
            foreach (array_reverse($case->updates) as $update) {
                $document->apply(base64_decode($update));
                $document->apply(base64_decode($update));
            }
            $this->assertSame(json_encode($case->content), self::shape($document), "Case {$number}");
        }
    }

    public function test_merged_updates_hold_everything(): void {
        foreach (self::cases() as $number => $case) {
            $parts = array_map('base64_decode', $case->updates);
            $half = intdiv(count($parts), 2);
            $first = $half ? [update::merge(array_slice($parts, 0, $half))] : [];
            $merged = update::merge(array_merge($first, array_slice($parts, $half)));
            $document = new document();
            $document->apply($merged);
            $this->assertFalse($document->incomplete());
            $this->assertSame(json_encode($case->content), self::shape($document), "Case {$number}");
        }
    }

    public function test_only_the_missing_part_is_sent(): void {
        $case = self::cases()[7];
        $parts = array_map('base64_decode', $case->updates);
        $old = new document();
        foreach (array_slice($parts, 0, 3) as $part) {
            $old->apply($part);
        }
        $new = new document();
        array_map($new->apply(...), $parts);
        $old->apply($new->encode($old->state()));
        $this->assertSame(json_encode($case->content), self::shape($old));
    }

    public function test_renamed_clients_keep_the_content(): void {
        foreach (array_slice(self::cases(), 0, 10) as $case) {
            $update = update::decode(base64_decode($case->state));
            $names = [];
            $update->rename_clients(function (int $client) use (&$names): int {
                return $names[$client] ??= builder::new_client();
            });
            $document = new document();
            $document->apply($update->encode());
            $this->assertFalse($document->incomplete());
            $this->assertEqualsCanonicalizing(array_values($names), array_keys($document->state()));
        }
    }

    public function test_broken_bytes_are_refused(): void {
        $whole = base64_decode(self::cases()[5]->state);
        $refused = 0;
        // Cut, changed and invented bytes: each one is read or refused, but never ends in another error or an endless loop.
        mt_srand(4);
        $inputs = ['', "\xff", str_repeat("\xff", 40), "\x01\xff\xff\xff\xff\x0f\x01\x00"];
        for ($i = 0; $i < 300; $i++) {
            $bytes = $whole;
            $bytes[mt_rand(0, strlen($bytes) - 1)] = chr(mt_rand(0, 255));
            $inputs[] = $i % 2 ? $bytes : substr($whole, 0, mt_rand(1, strlen($whole) - 1));
        }
        foreach ($inputs as $bytes) {
            try {
                (new document())->apply($bytes);
            } catch (format_exception $e) {
                $refused++;
            }
        }
        $this->assertGreaterThan(150, $refused);
    }

    public function test_length_counts_like_the_browser(): void {
        $this->assertSame(1, item::text_length('ü'));
        $this->assertSame(2, item::text_length("\u{1F600}"));
        $this->assertSame(3, item::text_length("a\u{1D4B3}"));
    }
}
