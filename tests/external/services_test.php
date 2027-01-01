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

namespace mod_collabspace\external;

use core_external\external_api;
use mod_collabspace\local\builder;
use mod_collabspace\local\presence;
use mod_collabspace\local\room;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\overview::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\room_action::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\save_feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\upload_media::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\export_assign::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\external\ask_tutor::class)]
/**
 * Tests of the web services.
 *
 * @covers     \mod_collabspace\external\base
 * @covers     \mod_collabspace\external\sync
 * @covers     \mod_collabspace\external\history
 * @covers     \mod_collabspace\external\overview
 * @covers     \mod_collabspace\external\room_action
 * @covers     \mod_collabspace\external\save_feedback
 * @covers     \mod_collabspace\external\upload_media
 * @covers     \mod_collabspace\external\export_assign
 * @covers     \mod_collabspace\external\ask_tutor
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class services_test extends workspace_testcase {
    /**
     * Calls the sync service as somebody and checks the form of the answer.
     *
     * @param room $room the workspace
     * @param \stdClass $user the person
     * @param array $values changed parameters
     * @return array
     */
    private function sync(room $room, \stdClass $user, array $values = []): array {
        $this->setUser($user);
        $all = $values + ['roomid' => $room->id(), 'client' => 1, 'seq' => 0, 'update' => '', 'relay' => false, 'pastes' => [],
            'state' => '', 'messages' => [], 'owners' => 0, 'card' => 0, 'leave' => false];
        return external_api::clean_returnvalue(sync::execute_returns(), sync::execute(...$all));
    }

    public function test_two_people_work_together(): void {
        $room = $this->room($this->space());
        $builder = new builder(501);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Hello']);
        $messages = [['to' => 502, 'data' => 'offer']];
        $answer = $this->sync($room, $this->users['ann'], ['client' => 501, 'messages' => $messages, 'state' => 'cursor',
            'update' => base64_encode($builder->update->encode())]);
        $this->assertSame('saved', $answer['status']);
        $answer = $this->sync($room, $this->users['ben'], ['client' => 502]);
        $this->assertSame('none', $answer['status']);
        $this->assertCount(2, $answer['steps']);
        $this->assertSame([501], array_column($answer['peers'], 'client'));
        $this->assertSame('offer', $answer['peers'][0]['messages'][0]['data']);
        $this->assertContains('Ann Lee', array_column($answer['people'], 'name'));
        $this->assertTrue(json_decode($answer['info'])->edit);
        $this->sync($room, $this->users['ann'], ['client' => 501, 'leave' => true]);
        $this->assertSame([], $this->sync($room, $this->users['ben'], ['client' => 502])['peers']);
    }

    public function test_a_large_audience_stays_cheap(): void {
        $room = $this->room($this->space(['groupmode' => NOGROUPS]));
        $presence = new presence($room->id());
        for ($i = 1; $i <= 60; $i++) {
            $presence->announce(1000 + $i, ['user' => (int)$this->users['ben']->id, 'edit' => true, 'teacher' => $i === 60,
                'state' => '', 'out' => $i === 59 ? [['to' => 501, 'data' => 'offer']] : []]);
        }
        $clients = array_column($this->sync($room, $this->users['ann'], ['client' => 501])['peers'], 'client');
        $this->assertCount(40, $clients);
        $this->assertSame([1059, 1060], array_slice($clients, 0, 2));

        // Somebody who only watches gets the work, but is not in the list of the others.
        $room = $this->room($this->space(['groupmode' => VISIBLEGROUPS]), 'cid');
        $this->sync($room, $this->users['cid'], ['client' => 601]);
        $this->assertSame([601], array_column($this->sync($room, $this->users['ann'], ['client' => 501])['peers'], 'client'));
        $this->assertSame([], $this->sync($room, $this->users['cid'], ['client' => 601])['peers']);
    }

    /**
     * Calls of every service for a workspace.
     *
     * @param room $room the workspace
     * @return \Closure[]
     */
    private function calls(room $room): array {
        $id = $room->id();
        return [
            'sync' => fn() => sync::execute($id, 1, 0, '', false, [], '', [], 0, 0, false),
            'history' => fn() => history::execute($id, 0),
            'upload_media' => fn() => upload_media::execute($id, 'AAAA'),
            'room_action' => fn() => room_action::execute($id, 'version', 'x', 0),
            'ask_tutor' => fn() => ask_tutor::execute($id),
            'save_feedback' => fn() => save_feedback::execute($id, 0, 'x', '', '[]', ''),
            'export_assign' => fn() => export_assign::execute($id),
            'overview' => fn() => overview::execute((int)$room->space->cm->id),
        ];
    }

    public function test_other_groups_and_strangers_are_refused_everywhere(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], 'Private');
        $stranger = $this->getDataGenerator()->create_user();
        foreach ([$this->users['cid'], $this->users['dan'], $stranger] as $user) {
            foreach ($this->calls($room) as $name => $call) {
                $this->setUser($user);
                try {
                    $call();
                    $this->fail("{$name} answered");
                } catch (\moodle_exception $e) {
                    $this->assertContains($e->errorcode, ['nopermissions', 'requireloginerror'], $name);
                }
            }
        }
    }

    public function test_hidden_activity_is_refused(): void {
        $room = $this->room($this->space());
        set_coursemodule_visible($room->space->cm->id, 0);
        $this->setUser($this->users['ann']);
        $this->expectException(\require_login_exception::class);
        $this->calls($room)['sync']();
    }

    public function test_history_is_for_teachers(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], 'Text');
        $this->setUser($this->teacher);
        $events = $this->redirectEvents();
        $answer = external_api::clean_returnvalue(history::execute_returns(), history::execute($room->id(), 0));
        $this->assertCount(2, $answer['steps']);
        $this->assertFalse($answer['more']);
        $names = array_map(fn($event) => $event->eventname, $events->get_events());
        $this->assertContains('\mod_collabspace\event\replay_viewed', $names);
        $this->setUser($this->users['ann']);
        $this->expectException(\required_capability_exception::class);
        history::execute($room->id(), 0);
    }

    public function test_class_view(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], '<b>Bold</b>');
        $this->setUser($this->teacher);
        $answer = external_api::clean_returnvalue(overview::execute_returns(), overview::execute((int)$room->space->cm->id));
        $rooms = json_decode($answer['rooms']);
        $this->assertSame(['Group 0', 'Group 1'], array_column($rooms, 'name'));
        $this->assertStringContainsString('&lt;b&gt;Bold', $rooms[0]->preview);
        $this->assertSame('', $rooms[1]->preview);
    }

    public function test_feedback_belongs_to_its_author(): void {
        global $DB;
        $room = $this->room($this->space());
        $this->setUser($this->teacher);
        $id = save_feedback::execute($room->id(), 0, 'Why?', 'Depth', '[1]', 'quote')['id'];
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($tutor);
        try {
            save_feedback::execute($room->id(), (int)$id, 'Changed', '', '', '');
            $this->fail('A colleague changed it');
        } catch (\dml_missing_record_exception $e) {
            $this->assertSame('Why?', $DB->get_field('collabspace_feedback', 'comment', ['id' => $id]));
        }
        $this->setUser($this->teacher);
        save_feedback::execute($room->id(), (int)$id, '', '', '', '');
        $this->assertFalse($DB->record_exists('collabspace_feedback', ['id' => $id]));
    }

    public function test_hand_in(): void {
        $room = $this->room($this->space());
        $this->write($room, $this->users['ann'], 'Done');
        $this->setUser($this->users['ann']);
        $answer = external_api::clean_returnvalue(export_assign::execute_returns(), export_assign::execute($room->id()));
        $this->assertSame(64, strlen($answer['sha256']));
        // Nothing changes any more in a frozen workspace.
        $this->expectExceptionMessage(get_string('nopermissiontodo', 'mod_collabspace'));
        room_action::execute($room->id(), 'version', 'Late', 0);
    }

    public function test_repeated_comment_of_a_grader_is_saved_once(): void {
        global $DB;
        $room = $this->room($this->space());
        $this->setUser($this->teacher);
        $save = fn(string $text, string $place) => (int)save_feedback::execute($room->id(), 0, $text, '', $place, 'quote')['id'];
        $id = $save('p<0.05 & more?', '{"from":1}');
        $this->assertSame('p<0.05 & more?', $DB->get_field('collabspace_feedback', 'comment', ['id' => $id]));
        $this->assertSame($id, $save('p<0.05 & more?', '{"from":1}'));
        // The same words at another place are another comment.
        $this->assertNotSame($id, $save('p<0.05 & more?', '{"from":9}'));
        $this->assertSame(2, $DB->count_records('collabspace_feedback'));
    }

    public function test_handing_in_again_leads_to_the_same_receipt(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $room = $this->room($this->space(['assigncmid' => $assign->cmid]));
        $this->write($room, $this->users['ann'], 'Done');
        $this->setUser($this->users['ann']);
        $first = export_assign::execute($room->id());
        $this->assertEquals($first, export_assign::execute($room->id()));
        $this->assertSame(1, $DB->count_records('collabspace_receipts'));
        $this->assertCount(2, \core\task\manager::get_adhoc_tasks(\mod_collabspace\task\deliver_work::class));
        // For somebody else it is news that the work is handed in already.
        $this->setUser($this->users['ben']);
        $this->expectExceptionMessage(get_string('handinrefused', 'mod_collabspace'));
        export_assign::execute($room->id());
    }

    public function test_whoever_leaves_the_group_is_cut_off_at_once(): void {
        $room = $this->room($this->space());
        $builder = new builder(501);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Before']);
        $update = base64_encode($builder->update->encode());
        $this->assertSame('saved', $this->sync($room, $this->users['ann'], ['client' => 501, 'update' => $update])['status']);
        groups_remove_member($this->groups[0]->id, $this->users['ann']->id);
        $this->expectException(\required_capability_exception::class);
        $this->sync($room, $this->users['ann'], ['client' => 501]);
    }
}
