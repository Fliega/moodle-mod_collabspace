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

namespace mod_collabspace\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\local\submission;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\privacy\provider::class)]
/**
 * Tests of the export and deletion of personal data.
 *
 * @covers     \mod_collabspace\privacy\provider
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends workspace_testcase {
    /**
     * Workspace in which Ann and Ben have written, with a receipt, a version and a grade.
     *
     * @return room
     */
    private function work(): room {
        global $DB;
        $space = $this->space(['roles' => "One\nTwo"]);
        $room = $this->room($space);
        $room->roles();
        $this->write($room, $this->users['ann'], 'Text of Ann');
        $this->write($room, $this->users['ben'], 'Text of Ben');
        submission::hand_in($room, (int)$this->users['ann']->id);
        $DB->insert_record('collabspace_versions', ['roomid' => $room->id(), 'userid' => $this->users['ann']->id, 'name' => 'Mine',
            'seqnum' => 1, 'timecreated' => time()]);
        $this->setUser($this->teacher);
        [$ann, $teacher] = [(int)$this->users['ann']->id, (int)$this->teacher->id];
        \mod_collabspace\local\grades::save($space, $ann, $teacher, 60.0, 'Good', FORMAT_HTML);
        return $room;
    }

    public function test_every_column_with_personal_data_is_explained(): void {
        global $DB;
        $items = provider::get_metadata(new collection('mod_collabspace'))->get_collection();
        $manager = get_string_manager();
        foreach ($items as $item) {
            $this->assertTrue($manager->string_exists($item->get_summary(), 'mod_collabspace'), $item->get_summary());
            foreach ($item->get_privacy_fields() ?? [] as $field => $text) {
                $this->assertTrue($manager->string_exists($text, 'mod_collabspace'), $text);
                if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                    $this->assertArrayHasKey($field, $DB->get_columns($item->get_name()), $item->get_name());
                }
            }
        }
    }

    public function test_contexts_and_people(): void {
        $room = $this->work();
        $context = $room->space->context;
        $contexts = fn(\stdClass $user) => array_map('intval', provider::get_contexts_for_userid((int)$user->id)->get_contextids());
        $this->assertSame([$context->id], $contexts($this->users['ann']));
        $this->assertSame([$context->id], $contexts($this->teacher));
        $this->assertSame([], $contexts($this->users['cid']));
        $list = new userlist($context, 'mod_collabspace');
        provider::get_users_in_context($list);
        $want = [(int)$this->users['ann']->id, (int)$this->users['ben']->id, (int)$this->teacher->id];
        $this->assertEqualsCanonicalizing($want, array_map('intval', $list->get_userids()));
    }

    public function test_export(): void {
        $room = $this->work();
        $context = $room->space->context;
        provider::export_user_data(new approved_contextlist($this->users['ann'], 'mod_collabspace', [$context->id]));
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $this->assertEquals(60, $writer->get_data([])->grade);
        $path = [get_string('workspace', 'mod_collabspace') . ' Group 0 (' . $room->id() . ')'];
        $data = $writer->get_data($path);
        $this->assertCount(1, $data->deltas);
        $this->assertSame('Mine', $data->versions[0]->name);
        $this->assertStringContainsString('Text of Ann', $writer->get_custom_file($path, 'workspace.html'));
        // Figures of the others are not part of it.
        $this->assertStringNotContainsString((string)$this->users['ben']->id . '"', json_encode($data->receipts));
    }

    public function test_deleting_a_person_keeps_the_common_work(): void {
        global $DB;
        $room = $this->work();
        $list = new approved_userlist($room->space->context, 'mod_collabspace', [(int)$this->users['ann']->id]);
        provider::delete_data_for_users($list);
        $new = room::load(space::from_id($room->space->id()), $room->id());
        $this->assertStringContainsString('Text of Ann', $new->snapshot());
        foreach (['deltas', 'clients', 'forensics', 'versions', 'receipts', 'grades'] as $table) {
            $key = ['userid' => $this->users['ann']->id];
            $this->assertSame(0, $DB->count_records('collabspace_' . $table, $key), $table);
        }
        $this->assertStringNotContainsString((string)$this->users['ann']->id, $new->record->rolemap);
        $this->assertNotContains((int)$this->users['ann']->id, $new->owners());
        $this->assertGreaterThan(0, $DB->count_records('collabspace_deltas', ['userid' => $this->users['ben']->id]));
        $contexts = provider::get_contexts_for_userid((int)$this->users['ann']->id)->get_contextids();
        $this->assertSame([], $contexts);
    }

    public function test_deleting_a_person_removes_the_own_draft(): void {
        global $DB;
        $space = $this->space(['jigsaw' => 1]);
        $this->write($this->room($space), $this->users['ann'], 'Draft');
        $this->write($this->room($space, 'ben'), $this->users['ben'], 'Draft');
        provider::delete_data_for_user(new approved_contextlist($this->users['ann'], 'mod_collabspace', [$space->context->id]));
        $owners = $DB->get_fieldset_select('collabspace_rooms', 'userid', 'phase = 1');
        $this->assertEquals([$this->users['ben']->id], $owners);
        provider::delete_data_for_all_users_in_context($space->context);
        $this->assertSame(0, $DB->count_records('collabspace_rooms'));
        $this->assertSame(0, $DB->count_records('collabspace_deltas'));
    }

    public function test_section_of_a_deleted_person_stays_open(): void {
        $room = $this->work();
        [$ann, $ben] = [(int)$this->users['ann']->id, (int)$this->users['ben']->id];
        $room->update(['rolemap' => json_encode(['One' => [$ann], 'Two' => [$ben]])]);
        groups_remove_member($this->groups[0]->id, $ann);
        provider::delete_data_for_users(new approved_userlist($room->space->context, 'mod_collabspace', [$ann]));
        $new = room::load(space::from_id($room->space->id()), $room->id());
        $this->assertStringNotContainsString((string)$ann, $new->record->rolemap);
        $this->assertSame(['One' => [$ben], 'Two' => [$ben]], $new->roles());
    }
}
