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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\actions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\presence::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\media::class)]
/**
 * Tests of the small actions in a workspace.
 *
 * @covers     \mod_collabspace\local\actions
 * @covers     \mod_collabspace\local\presence
 * @covers     \mod_collabspace\local\media
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class actions_test extends workspace_testcase {
    /**
     * Runs an action.
     *
     * @param room $room the workspace
     * @param \stdClass $user the person
     * @param string $action name of the action
     * @param string $text text of the action
     * @param int $number number of the action
     */
    private function run_action(room $room, \stdClass $user, string $action, string $text = '', int $number = 0): void {
        $this->setUser($user);
        (new actions($room, new access($room->space, (int)$user->id)))->run($action, $text, $number);
    }

    /**
     * Learners cannot use the actions of teachers.
     *
     * @dataProvider teacher_actions
     * @param string $action name of the action
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('teacher_actions')]
    public function test_learners_are_refused(string $action): void {
        $room = $this->room($this->space(['roles' => "One\nTwo"]));
        $this->expectExceptionMessage(get_string('nopermissiontodo', 'mod_collabspace'));
        $this->run_action($room, $this->users['ann'], $action, 'One', (int)$this->users['ben']->id);
    }

    /**
     * Actions for teachers only.
     *
     * @return array[]
     */
    public static function teacher_actions(): array {
        return ['role' => ['role'], 'reopen' => ['reopen'], 'spotlight' => ['spotlight'], 'groupphase' => ['groupphase']];
    }

    public function test_roles(): void {
        $room = $this->room($this->space(['roles' => "One\nTwo"]));
        $room->roles();
        $ann = (int)$this->users['ann']->id;
        $holds = fn(string $role): bool => in_array($ann, $room->roles()[$role], true);
        $other = $holds('One') ? 'Two' : 'One';
        $this->run_action($room, $this->teacher, 'role', $other, $ann);
        $this->assertTrue($holds('One') && $holds('Two'));
        $this->run_action($room, $this->teacher, 'role', 'One', $ann);
        $this->assertFalse($holds('One'));
        // Without any role nobody could write.
        try {
            $this->run_action($room, $this->teacher, 'role', 'Two', $ann);
            $this->fail('The last role was removed');
        } catch (\moodle_exception $e) {
            $this->assertSame('lastrole', $e->errorcode);
        }
        $this->expectException(\invalid_parameter_exception::class);
        $this->run_action($room, $this->teacher, 'role', 'One', (int)$this->users['cid']->id);
    }

    public function test_versions(): void {
        global $DB;
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], 'Text');
        $this->run_action($room, $this->users['ann'], 'version', ' Before the review ');
        $row = $DB->get_record('collabspace_versions', ['roomid' => $room->id()], '*', MUST_EXIST);
        $this->assertSame('Before the review', $row->name);
        $this->assertEquals($room->record->headseq, $row->seqnum);
        $this->run_action($room, $this->users['ben'], 'unversion', '', (int)$row->id);
        $this->assertTrue($DB->record_exists('collabspace_versions', ['id' => $row->id]), 'Only the own ones');
        $this->run_action($room, $this->teacher, 'unversion', '', (int)$row->id);
        $this->assertFalse($DB->record_exists('collabspace_versions', ['id' => $row->id]));
        $this->expectException(\moodle_exception::class);
        $this->run_action($room, $this->users['ann'], 'version', '  ');
    }

    public function test_spotlight_and_group_phase(): void {
        $space = $this->space(['jigsaw' => 1]);
        $room = $this->room($space);
        $this->run_action($room, $this->teacher, 'spotlight', '', 1);
        $this->assertEquals($room->id(), space::from_id($space->id())->record->spotlightroomid);
        $this->run_action($room, $this->teacher, 'spotlight', '', 0);
        $this->assertEquals(0, space::from_id($space->id())->record->spotlightroomid);
        $this->run_action($room, $this->teacher, 'groupphase');
        $this->assertSame(space::TOGETHER, space::from_id($space->id())->phase());
    }

    public function test_mention_reaches_members_once(): void {
        $room = $this->room($this->space(['name' => 'A & B']));
        $sink = $this->redirectMessages();
        $ben = (int)$this->users['ben']->id;
        $this->run_action($room, $this->users['ann'], 'mention', '', $ben);
        $this->run_action($room, $this->users['ann'], 'mention', '', $ben);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($ben, $messages[0]->useridto);
        $this->assertStringContainsString('A & B', $messages[0]->fullmessage);
        $this->assertStringContainsString('A &amp; B', $messages[0]->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $messages[0]->fullmessagehtml);
        $this->expectException(\invalid_parameter_exception::class);
        $this->run_action($room, $this->users['ann'], 'mention', '', (int)$this->users['cid']->id);
    }

    public function test_presence(): void {
        $presence = new presence(7);
        $entry = ['user' => 3, 'edit' => true, 'teacher' => false, 'state' => 'here', 'out' => [['to' => 2, 'data' => 'hello']]];
        $presence->announce(1, $entry);
        $presence->announce(2, ['user' => 4, 'out' => [['to' => 1, 'data' => str_repeat('x', 30000)]]] + $entry);
        $entries = $presence->entries();
        $this->assertSame(['number' => 1, 'to' => 2, 'data' => 'hello'], array_slice($entries[1]['out'][0], 0, 3));
        $this->assertSame([], $entries[2]['out'], 'Too long');
        $this->assertSame([3, 4], $presence->users());
        $presence->leave(1, 4);
        $this->assertSame([3, 4], $presence->users(), 'Nobody can sign off somebody else');
        $presence->leave(1, 3);
        $this->assertSame([4], $presence->users());
        $this->expectException(\moodle_exception::class);
        $presence->announce(2, $entry);
    }

    public function test_pictures(): void {
        $room = $this->room($this->space());
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $name = media::save($room, (int)$this->users['ann']->id, $png);
        $this->assertSame($name, media::save($room, (int)$this->users['ben']->id, $png));
        $this->assertTrue(media::is_name($name));
        $this->assertFalse(media::is_name('../' . $name));
        $this->expectException(\moodle_exception::class);
        media::save($room, (int)$this->users['ann']->id, '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>');
    }

    public function test_version_is_kept_once_when_the_answer_was_lost(): void {
        global $DB;
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], 'Text');
        $names = fn() => array_values($DB->get_fieldset('collabspace_versions', 'name', ['roomid' => $room->id()]));
        $this->run_action($room, $this->users['ann'], 'version', 'First draft');
        $this->run_action($room, $this->users['ann'], 'version', ' First draft ');
        $this->assertSame(['First draft'], $names());
        // The same name of somebody else, or for a later state, is another version.
        $this->run_action($room, $this->users['ben'], 'version', 'First draft');
        $this->write($room, $this->users['ann'], 'More');
        $this->run_action($room, $this->users['ann'], 'version', 'First draft');
        $this->assertCount(3, $names());
    }

    public function test_group_phase_before_its_time_is_no_longer_announced(): void {
        global $DB;
        $end = time() + WEEKSECS;
        $space = $this->space(['jigsaw' => 1, 'phaseend' => $end]);
        $ann = (int)$this->users['ann']->id;
        $dates = function () use ($space, $ann): array {
            $cm = get_fast_modinfo($this->course, $ann)->get_cm($space->cm->id);
            return array_column(\core\activity_dates::get_dates_for_module($cm, $ann), 'timestamp');
        };
        $key = ['modulename' => 'collabspace', 'instance' => $space->id(), 'eventtype' => 'phaseend'];
        $this->assertEquals([$end], $dates());
        $this->assertTrue($DB->record_exists('event', $key));
        $this->run_action($this->room($space), $this->teacher, 'groupphase');
        $this->assertSame([], $dates());
        $this->assertFalse($DB->record_exists('event', $key));
    }
}
