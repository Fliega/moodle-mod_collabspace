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

use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\update;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\room::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\zones::class)]
/**
 * Tests of saving and handing out changes.
 *
 * @covers     \mod_collabspace\local\sync
 * @covers     \mod_collabspace\local\room
 * @covers     \mod_collabspace\local\zones
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sync_test extends workspace_testcase {
    public function test_everybody_gets_the_text_of_the_others(): void {
        $space = $this->space();
        $room = $this->room($space);
        $this->write($room, $this->users['ann'], 'Written by Ann');
        $this->write($room, $this->users['ben'], 'Written by Ben');
        $content = $this->room($space, 'ben')->snapshot();
        $this->assertStringContainsString('Written by Ann', $content);
        $this->assertStringContainsString('Written by Ben', $content);
        $answer = (new sync($room, new access($space, (int)$this->users['ben']->id)))->pull(0);
        $this->assertCount((int)$room->record->headseq, $answer['steps']);
        $this->assertFalse($answer['more']);
        $merged = update::merge(array_map('base64_decode', $answer['steps']));
        $document = new yjs\document();
        $document->apply($merged);
        $this->assertEquals($room->document()->state(), $document->state());
    }

    public function test_repeated_request_is_saved_once(): void {
        $room = $this->room($this->space());
        $builder = $this->write($room, $this->users['ann'], 'Once');
        $head = $room->record->headseq;
        $this->assertSame('saved', $this->push($room, $this->users['ann'], $builder)['status']);
        $this->assertEquals($head, $room->record->headseq);
    }

    public function test_gap_is_reported_and_nothing_is_saved(): void {
        $room = $this->room($this->space());
        $builder = new builder(77);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['First']);
        $whole = $builder->update->structs[77];
        $builder->update->structs[77] = array_slice($whole, 1);
        $head = $room->record->headseq;
        $answer = $this->push($room, $this->users['ann'], $builder);
        $this->assertSame(['status' => 'missing', 'missing' => [77 => 0]], $answer);
        $this->assertEquals($head, $room->record->headseq);
        $builder->update->structs[77] = $whole;
        $this->assertSame('saved', $this->push($room, $this->users['ann'], $builder)['status']);
    }

    public function test_deletion_of_unknown_text_is_reported(): void {
        $room = $this->room($this->space());
        $builder = new builder(77);
        $builder->update->deletes[99] = [[0, 5]];
        $this->assertSame([99 => 0], $this->push($room, $this->users['ann'], $builder)['missing']);
    }

    public function test_nobody_writes_in_the_name_of_somebody_else(): void {
        global $DB;
        $room = $this->room($this->space());
        $builder = $this->write($room, $this->users['ann'], 'By Ann');
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Invented']);
        $this->assertSame('refused', $this->push($room, $this->users['ben'], $builder)['status']);
        $this->assertStringNotContainsString('Invented', $room->snapshot());

        // With the part marked as passed on, it is saved, and the row says that Ann did not send it herself.
        $this->assertSame('saved', $this->push($room, $this->users['ben'], $builder, true)['status']);
        $key = ['roomid' => $room->id(), 'clientid' => $builder->client];
        $row = $DB->get_record('collabspace_clients', $key, '*', MUST_EXIST);
        $this->assertEquals($this->users['ann']->id, $row->userid);
        $this->assertEquals(1, $row->relayed);
    }

    public function test_client_of_somebody_present_is_not_taken(): void {
        $room = $this->room($this->space());
        (new presence($room->id()))->announce(4711, ['user' => (int)$this->users['ann']->id, 'edit' => true, 'teacher' => false,
            'state' => '', 'out' => []]);
        $builder = new builder(4711);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Under the number of Ann']);
        $this->assertSame('refused', $this->push($room, $this->users['ben'], $builder)['status']);
    }

    public function test_other_groups_closed_and_frozen_workspaces_refuse(): void {
        global $DB;
        $space = $this->space();
        $room = $this->room($space);
        $builder = new builder(5);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Text']);
        $this->assertSame('refused', $this->push($room, $this->users['cid'], $builder)['status']);
        $this->assertSame('refused', $this->push($room, $this->users['dan'], $builder)['status']);

        $room->update(['frozen' => 1]);
        $this->assertSame('refused', $this->push($room, $this->users['ann'], $builder)['status']);
        $room->update(['frozen' => 0]);
        $DB->set_field('collabspace', 'timelock', time() - 5, ['id' => $space->id()]);
        $closed = $this->room($space);
        $this->assertSame('refused', $this->push($closed, $this->users['ann'], $builder)['status']);
        $this->assertSame('refused', $this->push($closed, $this->teacher, $builder)['status']);
    }

    public function test_unknown_roots_and_broken_data_are_refused(): void {
        $room = $this->room($this->space());
        $builder = new builder(5);
        $builder->set($builder->root('settings'), 'x', 1);
        $this->assertSame('refused', $this->push($room, $this->users['ann'], $builder)['status']);
        $this->expectException(\moodle_exception::class);
        (new sync($room, new access($room->space, (int)$this->users['ann']->id)))->push("\x01\x02\x03", false, []);
    }

    public function test_size_limit(): void {
        set_config('maxroomsize', 1, 'mod_collabspace');
        $room = $this->room($this->space());
        $room->update(['bytes' => 1048570]);
        $builder = new builder(5);
        $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Too much']);
        $this->expectExceptionMessage(get_string('toolarge', 'mod_collabspace'));
        $this->push($room, $this->users['ann'], $builder);
    }

    public function test_template_is_the_start_of_each_workspace(): void {
        $space = $this->space();
        $template = room::open($space, room::TEMPLATE, 0, 0);
        $builder = new builder(5);
        $builder->element($builder->root('prosemirror'), 'heading', ['level' => 1], ['Our question']);
        $this->assertSame('refused', $this->push($template, $this->users['ann'], $builder)['status']);
        $this->assertSame('saved', $this->push($template, $this->teacher, $builder)['status']);
        $first = $this->room($space);
        $second = $this->room($space, 'cid');
        $this->assertStringContainsString('Our question', $first->snapshot());
        $this->assertStringContainsString('Our question', $second->snapshot());
        $this->assertEmpty(array_intersect_key($first->state(), $second->state()));
    }

    public function test_sections_are_open_to_their_roles_only(): void {
        $space = $this->space(['roles' => "Methods\nResults"]);
        $room = $this->room($space);
        [$ann, $ben] = [(int)$this->users['ann']->id, (int)$this->users['ben']->id];
        $room->update(['rolemap' => json_encode(['Methods' => [$ann], 'Results' => [$ben]])]);
        $methods = $this->section($room, 'Methods');
        $this->assertSame('refused', $this->write_after($room, $this->users['ben'], $methods, 'By Ben'));
        $this->assertSame('saved', $this->write_after($room, $this->users['ann'], $methods, 'By Ann'));
        $this->assertSame('saved', $this->write_after($room, $this->teacher, $this->section($room, 'Methods'), 'By Tess'));
        $this->assertStringContainsString('By Ann', $room->snapshot());

        // Deleting foreign sections or giving them another role is refused as well.
        $builder = new builder(900);
        $builder->update->deletes[$methods->client] = [[$methods->clock, 1]];
        $this->assertSame('refused', $this->push($room, $this->users['ben'], $builder)['status']);
        $builder = new builder(901);
        $item = $this->nested($builder, $methods);
        $item->key = 'role';
        $item->content = ['Results'];
        $this->assertSame('refused', $this->push($room, $this->users['ben'], $builder)['status']);
        // Text outside of the sections is open to everybody.
        $this->write($room, $this->users['ben'], 'Outside');
    }

    /**
     * Item of a section.
     *
     * @param room $room the workspace
     * @param string $role role of the section
     * @return item
     */
    private function section(room $room, string $role): item {
        foreach ($room->document()->root('prosemirror')->items() as $item) {
            if ($item->kind === item::TYPE && $item->content->name === 'zone' && $item->content->get('role') === $role) {
                return $item;
            }
        }
        $this->fail('No section ' . $role);
    }

    /**
     * New item inside of an existing element.
     *
     * @param builder $builder the browser
     * @param item $parent item of the element
     * @return item
     */
    private function nested(builder $builder, item $parent): item {
        $item = new item($builder->client, count($builder->update->structs[$builder->client] ?? []), 1, item::ANY);
        $item->parentid = [$parent->client, $parent->clock];
        $builder->update->structs[$builder->client][] = $item;
        return $item;
    }

    /**
     * Writes a paragraph at the start of a section.
     *
     * @param room $room the workspace
     * @param \stdClass $user the person
     * @param item $section the section
     * @param string $text the text
     * @return string status
     */
    private function write_after(room $room, \stdClass $user, item $section, string $text): string {
        $builder = new builder(builder::new_client());
        $builder->element($builder->root('prosemirror'), 'paragraph', [], [$text]);
        $first = $builder->update->structs[$builder->client][0];
        $first->parent = null;
        $first->root = null;
        $first->parentid = [$section->client, $section->clock];
        return $this->push($room, $user, $builder)['status'];
    }

    public function test_long_history_is_answered_with_the_merged_state(): void {
        $room = $this->room($this->space());
        $builder = new builder(9);
        for ($i = 0; $i < 160; $i++) {
            $builder->text($builder->root('codetext:main'), 'x');
            $this->push($room, $this->users['ann'], $builder);
        }
        $this->assertGreaterThan(0, $room->record->lastseq);
        $sync = new sync($room, new access($room->space, (int)$this->users['ben']->id));
        $answer = $sync->pull(0);
        $this->assertLessThan(20, count($answer['steps']));
        $this->assertEquals($room->record->headseq, $answer['seq']);
        $document = new yjs\document();
        array_map(fn($step) => $document->apply(base64_decode($step)), $answer['steps']);
        $this->assertSame(160, $document->state()[9]);
        $this->assertSame([], $sync->pull((int)$room->record->headseq)['steps']);
    }
}
