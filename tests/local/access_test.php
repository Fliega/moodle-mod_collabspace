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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\space::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\session::class)]
/**
 * Tests of who may see and change what.
 *
 * @covers     \mod_collabspace\local\access
 * @covers     \mod_collabspace\local\space
 * @covers     \mod_collabspace\local\session
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access_test extends workspace_testcase {
    /**
     * Rights of a person in the activity.
     *
     * @param space $space the activity
     * @param \stdClass $user the person
     * @return access
     */
    private function access(space $space, \stdClass $user): access {
        return new access(space::from_id($space->id()), (int)$user->id);
    }

    public function test_separate_groups(): void {
        $space = $this->space();
        $room = $this->room($space);
        $this->assertTrue($this->access($space, $this->users['ben'])->can_edit($room));
        $this->assertFalse($this->access($space, $this->users['cid'])->can_view($room));
        // Somebody without a group sees nothing, not everything.
        $dan = $this->access($space, $this->users['dan']);
        $this->assertFalse($dan->can_view($room));
        $this->assertNull($dan->own_room());
        $this->assertSame([], $dan->visible_groups());
        $this->assertFalse($dan->sees_person((int)$this->users['ann']->id));
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertTrue($dan->sees_person((int)$teacher->id));
        $this->assertTrue($this->access($space, $this->teacher)->can_edit($room));
    }

    public function test_teacher_without_access_to_all_groups(): void {
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groups[1]->id, 'userid' => $tutor->id]);
        $space = $this->space();
        [$first, $second] = [$this->room($space), $this->room($space, 'cid')];
        $access = $this->access($space, $tutor);
        $this->assertFalse($access->can_view($first));
        $this->assertTrue($access->can_view($second));
        $this->assertSame(['Group 1'], array_column((new classview($access))->rooms(), 'name'));
        $this->assertSame([(int)$this->users['cid']->id], array_map('intval', array_keys((new grader($access))->people())));
    }

    public function test_visible_groups_can_look_but_not_write(): void {
        $space = $this->space(['groupmode' => VISIBLEGROUPS]);
        $room = $this->room($space);
        $cid = $this->access($space, $this->users['cid']);
        $this->assertTrue($cid->can_view($room));
        $this->assertFalse($cid->can_edit($room));
    }

    public function test_drafts_of_the_first_phase_are_private(): void {
        $space = $this->space(['jigsaw' => 1]);
        $room = $this->room($space);
        $this->assertSame(space::ALONE, $room->phase());
        $this->assertFalse($this->access($space, $this->users['ben'])->can_view($room));
        $teacher = $this->access($space, $this->teacher);
        $this->assertTrue($teacher->can_view($room));
        $this->assertFalse($teacher->can_edit($room));
        $this->assertTrue($this->access($space, $this->users['ann'])->can_edit($room));
        $space->start_group_phase();
        // The own draft can still be read, but not changed.
        $this->assertTrue($this->access($space, $this->users['ann'])->can_view($room));
        $this->assertFalse($this->access($space, $this->users['ann'])->can_edit($room));
    }

    public function test_spotlight_shows_work_without_names(): void {
        global $DB;
        $space = $this->space();
        $room = $this->room($space);
        $this->write($room, $this->users['ann'], 'Shown to all');
        $DB->set_field('collabspace', 'spotlightroomid', $room->id(), ['id' => $space->id()]);
        $cid = $this->access($space, $this->users['cid']);
        $room = room::load($cid->space, $room->id());
        $this->assertTrue($cid->can_view($room));
        $this->assertFalse($cid->can_edit($room));
        $people = array_column((new session($room, $cid))->others(1)['people'], 'name', 'id');
        $this->assertStringNotContainsString('Ann', $people[$this->users['ann']->id]);
        $info = (new session($this->room($space, 'cid'), $cid))->info();
        $this->assertSame($room->id(), $info['spotlight']['room']);
    }

    public function test_room_of_another_activity_is_refused(): void {
        $room = $this->room($this->space());
        $this->assertFalse($this->access($this->space(), $this->teacher)->can_view($room));
    }

    public function test_template_is_for_teachers_who_edit_the_course(): void {
        $space = $this->space();
        $template = room::open($space, room::TEMPLATE, 0, 0);
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->assertFalse($this->access($space, $tutor)->can_view($template));
        $this->assertFalse($this->access($space, $this->users['ann'])->can_view($template));
        $this->assertTrue($this->access($space, $this->teacher)->can_edit($template));
    }

    public function test_foreign_settings_are_cleaned(): void {
        $config = space::decode_config(json_encode(['jigsaw' => 'yes', 'roles' => [' A ', 'A', '', ['x'], str_repeat('b', 90)],
            'unknown' => 1, 'tutorhint' => ['x']]));
        $this->assertSame(1, $config->jigsaw);
        $this->assertSame(['A', str_repeat('b', 60)], $config->roles);
        $this->assertObjectNotHasProperty('unknown', $config);
        $this->assertSame('', $config->tutorhint);
        $this->assertSame([], space::decode_config('broken')->roles);
    }

    public function test_roles_reach_everybody_and_every_section(): void {
        $room = $this->room($this->space(['roles' => "One\nTwo\nThree"]));
        $roles = $room->roles();
        $this->assertSame(['One', 'Two', 'Three'], array_keys($roles));
        $this->assertNotContains([], $roles);
        $everybody = array_unique(array_merge(...array_values($roles)));
        $this->assertEqualsCanonicalizing([(int)$this->users['ann']->id, (int)$this->users['ben']->id], $everybody);
    }

    public function test_role_of_somebody_who_left_goes_to_a_member(): void {
        $space = $this->space(['roles' => "Methods\nResults"]);
        [$ann, $ben] = [(int)$this->users['ann']->id, (int)$this->users['ben']->id];
        $room = $this->room($space);
        $room->update(['rolemap' => json_encode(['Methods' => [$ann], 'Results' => [$ben]])]);
        groups_remove_member($this->groups[0]->id, $ann);
        $this->assertSame(['Methods' => [$ben], 'Results' => [$ben]], $this->room($space, 'ben')->roles());
        // A role that a teacher has taken from everybody stays empty.
        $room->update(['rolemap' => json_encode(['Methods' => [], 'Results' => [$ben]])]);
        $this->assertSame([], $this->room($space, 'ben')->roles()['Methods']);
    }
}
