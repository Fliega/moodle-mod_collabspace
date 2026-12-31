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

use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\compactor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\task\compact_deltas::class)]
/**
 * Tests of merging the steps of the history.
 *
 * @covers     \mod_collabspace\local\compactor
 * @covers     \mod_collabspace\task\compact_deltas
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class compactor_test extends workspace_testcase {
    /**
     * Workspace with 30 steps, ten seconds apart, two days ago.
     *
     * @return room
     */
    private function history(): room {
        global $DB;
        $room = $this->room($this->space(['editormode' => 'code']));
        $builder = new builder(9);
        for ($i = 0; $i < 30; $i++) {
            $builder->text($builder->root('codetext:main'), chr(97 + $i % 26));
            $this->push($room, $this->users['ann'], $builder);
        }
        $start = time() - 2 * DAYSECS;
        foreach ($DB->get_records('collabspace_deltas', ['roomid' => $room->id()], 'seqnum') as $row) {
            $DB->set_field('collabspace_deltas', 'timecreated', $start + 10 * $row->seqnum, ['id' => $row->id]);
        }
        return $room;
    }

    /**
     * Text that the remaining steps make.
     *
     * @param room $room the workspace
     * @param int $until last step
     * @return string
     */
    private function replay(room $room, int $until = PHP_INT_MAX): string {
        $document = new yjs\document();
        foreach ($room->steps(0) as $step) {
            if ($step->seqnum <= $until) {
                $document->apply(base64_decode($step->deltablob));
            }
        }
        $this->assertFalse($document->incomplete());
        return $document->root('codetext:main')->text();
    }

    public function test_old_steps_become_minutes(): void {
        global $DB;
        $room = $this->history();
        $text = $this->replay($room);
        $DB->insert_record('collabspace_versions', ['roomid' => $room->id(), 'userid' => 0, 'name' => 'First draft', 'seqnum' => 15,
            'timecreated' => time()]);
        $before = $this->replay($room, 15);
        $this->expectOutputRegex('/steps merged/');
        (new \mod_collabspace\task\compact_deltas())->execute();
        $steps = $room->steps(0);
        $this->assertLessThan(10, count($steps));
        $this->assertSame($text, $this->replay($room));
        // The named version is still exactly what it was.
        $this->assertArrayHasKey(15, $steps);
        $this->assertSame($before, $this->replay($room, 15));
        $this->assertSame($text, room::load($room->space, $room->id())->document()->root('codetext:main')->text());
        // A second run finds nothing to do.
        $this->assertSame(0, compactor::compact($room, time() - DAYSECS));
    }

    public function test_recent_steps_stay(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], 'Now');
        $count = count($room->steps(0));
        $this->assertSame(0, compactor::compact($room, time() - DAYSECS));
        $this->assertCount($count, $room->steps(0));
    }

    public function test_history_ends_after_the_chosen_time(): void {
        global $DB;
        set_config('historydays', 1, 'mod_collabspace');
        $room = $this->history();
        $text = $this->replay($room);
        $this->expectOutputRegex('/steps merged/');
        (new \mod_collabspace\task\compact_deltas())->execute();
        $this->assertCount(1, $room->steps(0));
        $this->assertSame($text, $this->replay($room));
        $this->assertSame(0, $DB->count_records('collabspace_versions', ['roomid' => $room->id()]));
    }
}
