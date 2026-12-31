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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\jigsaw::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\task\run_schedule::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\media::class)]
/**
 * Tests of joining the drafts of a group.
 *
 * @covers     \mod_collabspace\local\jigsaw
 * @covers     \mod_collabspace\task\run_schedule
 * @covers     \mod_collabspace\local\media
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jigsaw_test extends workspace_testcase {
    /**
     * Joined workspace of two people who have each written a text alone.
     *
     * @param array $values settings of the activity
     * @return room
     */
    private function join(array $values): room {
        $space = $this->space($values + ['jigsaw' => 1]);
        $this->write($this->room($space), $this->users['ann'], 'Draft of Ann');
        $this->write($this->room($space, 'ben'), $this->users['ben'], 'Ben wrote this');
        $space->start_group_phase();
        return $this->room($space);
    }

    public function test_documents(): void {
        $room = $this->join(['editormode' => 'doc']);
        $content = $room->snapshot();
        $this->assertStringContainsString('Draft of Ann', $content);
        $this->assertStringContainsString('Ben wrote this', $content);
        $this->assertStringContainsString(s(get_string('draftof', 'mod_collabspace', 'Ann Lee')), $content);
        $this->assertFalse($room->document()->incomplete());
        // The authors stay the authors.
        $people = (new collaboration_graph($room))->people();
        $this->assertSame(12, $people[$this->users['ann']->id]['visible']);
        $this->assertSame(14, $people[$this->users['ben']->id]['visible']);
        // And both can go on in it.
        $this->write($room, $this->users['ann'], 'Together');
        $this->assertStringContainsString('Together', $room->snapshot());
    }

    public function test_code(): void {
        $room = $this->join(['editormode' => 'code']);
        $files = (new render($room))->files();
        $this->assertSame(['main.py', 'ann_lee_main.py', 'ben_lee_main.py'], array_column($files, 'name'));
        $this->assertSame(['', 'Draft of Ann', 'Ben wrote this'], array_column($files, 'text'));
        $people = (new collaboration_graph($room))->people();
        $this->assertSame(12, $people[$this->users['ann']->id]['visible']);
    }

    public function test_boards_stand_side_by_side(): void {
        $room = $this->join(['editormode' => 'board']);
        $shapes = board_svg::elements($room->document());
        $frames = array_values(array_filter($shapes, fn($shape) => $shape->type === 'frame'));
        $this->assertCount(2, $frames);
        $this->assertGreaterThan($frames[0]->x + $frames[0]->width, $frames[1]->x);
        $this->assertStringContainsString('Draft of Ann', $room->snapshot());
    }

    public function test_people_with_the_same_client_number(): void {
        $space = $this->space(['jigsaw' => 1]);
        foreach (['ann' => 'Text of Ann', 'ben' => 'Text of Ben'] as $user => $text) {
            $builder = new builder(1234);
            $builder->element($builder->root('prosemirror'), 'paragraph', [], [$text]);
            $this->push($this->room($space, $user), $this->users[$user], $builder);
        }
        $space->start_group_phase();
        $content = $this->room($space)->snapshot();
        $this->assertStringContainsString('Text of Ann', $content);
        $this->assertStringContainsString('Text of Ben', $content);
    }

    public function test_phase_starts_by_itself(): void {
        global $DB;
        $space = $this->space(['jigsaw' => 1, 'phaseend' => time() + 100]);
        $this->write($this->room($space), $this->users['ann'], 'In time');
        $DB->set_field('collabspace', 'phaseend', time() - 1, ['id' => $space->id()]);
        $this->expectOutputRegex('/.*/');
        (new \mod_collabspace\task\run_schedule())->execute();
        $this->assertEquals(space::TOGETHER, $DB->get_field('collabspace', 'phase', ['id' => $space->id()]));
        $key = ['collabspaceid' => $space->id(), 'phase' => space::TOGETHER];
        $this->assertSame(2, $DB->count_records('collabspace_rooms', $key));
        $this->assertStringContainsString('In time', $this->room($space)->snapshot());
    }

    public function test_order_keys_sort_as_text(): void {
        $keys = array_map(jigsaw::index(...), range(0, 5000));
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $keys);
        $this->assertCount(5001, array_unique($keys));
    }
}
