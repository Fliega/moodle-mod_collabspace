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

use mod_collabspace\analytics\collaboration_graph;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\process::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\analytics\collaboration_graph::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\completion\custom_completion::class)]
/**
 * Tests of the figures about who did what.
 *
 * @covers     \mod_collabspace\local\process
 * @covers     \mod_collabspace\analytics\collaboration_graph
 * @covers     \mod_collabspace\local\completion
 * @covers     \mod_collabspace\completion\custom_completion
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class process_test extends workspace_testcase {
    public function test_letters_are_counted_for_their_author(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], str_repeat('a', 30));
        $this->write($room, $this->users['ben'], str_repeat('b', 10));
        $people = (new collaboration_graph($room))->people();
        [$ann, $ben] = [$people[$this->users['ann']->id], $people[$this->users['ben']->id]];
        $this->assertSame([30, 75], [$ann['visible'], $ann['share']]);
        $this->assertSame([10, 25], [$ben['visible'], $ben['share']]);
        $this->assertSame(30, $ann['added']);
    }

    public function test_deleted_text_no_longer_counts_as_share(): void {
        $room = $this->room($this->space());
        $text = $this->write($room, $this->users['ann'], str_repeat('a', 30));
        $this->write($room, $this->users['ben'], str_repeat('b', 10));
        $delete = new builder(12);
        $last = $text->clocks()[$text->client];
        $delete->update->deletes[$text->client] = [[0, $last]];
        $this->assertSame('saved', $this->push($room, $this->users['ben'], $delete)['status']);
        $people = (new collaboration_graph($room))->people();
        $this->assertSame(100, $people[$this->users['ben']->id]['share']);
        $this->assertGreaterThanOrEqual(30, $people[$this->users['ben']->id]['deleted']);
    }

    public function test_large_insertions_are_marked(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], str_repeat('a', sync::LARGE - 1));
        $people = fn() => (new collaboration_graph($room))->people();
        $this->assertSame([], $people()[$this->users['ann']->id]['flags']);

        $this->write($room, $this->users['ann'], str_repeat('a', sync::LARGE));
        $this->assertSame(['block'], array_column($people()[$this->users['ann']->id]['flags'], 'kind'));

        $builder = new builder(8);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], [str_repeat('p', 400)]);
        $this->push($room, $this->users['ben'], $builder, false, [['chars' => 400, 'inside' => false]]);
        $this->assertSame(['paste'], array_column($people()[$this->users['ben']->id]['flags'], 'kind'));
    }

    public function test_writing_next_to_somebody_makes_a_link(): void {
        $room = $this->room($this->space(['editormode' => 'code']));
        $first = new builder(20);
        $first->text($first->root('codetext:main'), 'print(1)');
        $this->push($room, $this->users['ann'], $first);
        $second = new builder(21);
        $second->text($second->root('codetext:main'), ' # one');
        $second->update->structs[21][0]->origin = [20, 7];
        $second->update->structs[21][0]->parent = null;
        $this->assertSame('saved', $this->push($room, $this->users['ben'], $second)['status']);
        $this->assertSame('print(1) # one', $room->document()->root('codetext:main')->text());
        $graph = new collaboration_graph($room);
        $this->assertCount(1, $graph->links());
        $this->assertNotNull($graph->togetherness());
        $this->assertNotEmpty($graph->timeline());
    }

    public function test_completion_by_amount_of_work(): void {
        $space = $this->space(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionedits' => 20]);
        $room = $this->room($space);
        $info = new \completion_info($this->course);
        $state = fn() => (int)$info->get_data($space->cm, false, $this->users['ann']->id)->completionstate;
        $this->write($room, $this->users['ann'], 'Ten chars.');
        $this->assertSame(COMPLETION_INCOMPLETE, $state());
        $this->write($room, $this->users['ann'], 'Ten more..');
        $this->assertSame(COMPLETION_COMPLETE, $state());
    }

    public function test_marks_of_one_minute_are_limited(): void {
        global $DB;
        $room = $this->room($this->space());
        $builder = $this->write($room, $this->users['ann'], 'Start');
        for ($i = 0; $i < 6; $i++) {
            $builder->element($builder->root('prosemirror'), 'paragraph', [], ["Line {$i}"]);
            $this->push($room, $this->users['ann'], $builder, false, array_fill(0, 20, ['chars' => 900, 'inside' => false]));
        }
        foreach ($DB->get_fieldset('collabspace_forensics', 'pasteflags', ['roomid' => $room->id()]) as $flags) {
            $this->assertLessThanOrEqual(50, count(json_decode((string)$flags) ?: []));
        }
        $this->assertNotEmpty($DB->get_records_select('collabspace_forensics', 'pasteflags IS NOT NULL'));
    }
}
