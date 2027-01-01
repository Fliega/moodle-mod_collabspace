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

namespace mod_collabspace;

use mod_collabspace\local\access;
use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\dates::class)]
/**
 * Tests of the functions Moodle calls.
 *
 * @covers     ::collabspace_add_instance
 * @covers     ::collabspace_update_instance
 * @covers     ::collabspace_delete_instance
 * @covers     ::collabspace_reset_userdata
 * @covers     ::collabspace_refresh_events
 * @covers     ::mod_collabspace_core_calendar_provide_event_action
 * @covers     \mod_collabspace\dates
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lib_test extends workspace_testcase {
    public function test_settings_are_stored(): void {
        $space = $this->space(['editormode' => 'doc', 'preset_doc' => 'labreport', 'tutor' => 1, 'tutorhint' => 'Ask']);
        $this->assertCount(4, $space->config->roles);
        $this->assertSame([1, 'Ask'], [$space->config->tutor, $space->config->tutorhint]);
        $this->assertSame('doc', $this->space(['editormode' => 'unknown'])->record->editormode);
    }

    public function test_kind_stays_after_the_first_visit(): void {
        $space = $this->space();
        $change = function (array $values) use ($space): space {
            $data = clone $space->record;
            unset($data->workflowconfig, $data->templateyjs);
            $data->instance = $data->id;
            $data->coursemodule = $space->cm->id;
            foreach ($values as $name => $value) {
                $data->$name = $value;
            }
            collabspace_update_instance($data);
            return space::from_id($space->id());
        };
        $changed = $change(['editormode' => 'code', 'language' => 'javascript', 'preset_code' => 'blank']);
        $this->assertSame('code', $changed->record->editormode);
        $this->assertStringContainsString('main.js', json_encode($this->room($changed)->document()->root('files')->values()));
        $this->assertSame('code', $change(['editormode' => 'board'])->record->editormode);
        $this->assertSame(space::TOGETHER, $changed->phase());
    }

    public function test_deleting_removes_everything(): void {
        global $DB;
        $space = $this->space(['timelock' => time() + DAYSECS]);
        $room = $this->room($space);
        $this->write($room, $this->users['ann'], 'Text');
        $this->assertSame(1, $DB->count_records('event', ['modulename' => 'collabspace']));
        $this->delete_activity((int)$space->cm->id);
        foreach ($DB->get_tables() as $table) {
            if (str_starts_with($table, 'collabspace')) {
                $this->assertSame(0, $DB->count_records($table), $table);
            }
        }
        $this->assertSame(0, $DB->count_records('event', ['modulename' => 'collabspace']));
    }

    public function test_course_reset(): void {
        global $DB;
        $space = $this->space(['jigsaw' => 1, 'timelock' => 2000000000]);
        room::open($space, room::TEMPLATE, 0, 0);
        $this->write($this->room($space), $this->users['ann'], 'Old');
        $space->start_group_phase();
        $status = reset_course_userdata((object)['id' => $this->course->id, 'courseid' => $this->course->id,
            'reset_collabspace' => 1, 'reset_start_date' => 86400, 'reset_start_date_old' => 0, 'reset_end_date' => 0,
            'reset_end_date_old' => 0]);
        $this->assertNotEmpty(array_filter($status, fn($row) => $row['item'] === get_string('resetwork', 'mod_collabspace')));
        $this->assertSame(0, $DB->count_records_select('collabspace_rooms', 'phase > 0'));
        $this->assertSame(1, $DB->count_records('collabspace_rooms', ['phase' => 0]));
        $new = space::from_id($space->id());
        $this->assertSame(space::ALONE, $new->phase());
        $this->assertEquals(2000086400, $new->record->timelock);
    }

    public function test_dates_and_calendar(): void {
        global $DB;
        $end = time() + DAYSECS;
        $space = $this->space(['timelock' => $end]);
        $this->setUser($this->users['ann']);
        $cm = get_fast_modinfo($this->course)->get_cm($space->cm->id);
        $dates = \core\activity_dates::get_dates_for_module($cm, (int)$this->users['ann']->id);
        $this->assertEquals([$end], array_column($dates, 'timestamp'));
        $row = $DB->get_record('event', ['modulename' => 'collabspace', 'instance' => $space->id()], '*', MUST_EXIST);
        $factory = new \core_calendar\action_factory();
        $event = \calendar_event::load($row->id);
        $action = mod_collabspace_core_calendar_provide_event_action($event, $factory, (int)$this->users['ann']->id);
        $this->assertSame(get_string('openworkspace', 'mod_collabspace'), $action->get_name());
        $this->assertTrue($action->is_actionable());
    }

    public function test_pictures_are_only_for_people_who_see_the_workspace(): void {
        global $PAGE;
        $space = $this->space();
        $room = $this->room($space);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $name = local\media::save($room, (int)$this->users['ann']->id, $png);
        // Each request has a page of its own, the login would otherwise change one that is already set up.
        $PAGE = new \moodle_page();
        $this->setUser($this->users['cid']);
        $this->assertFalse((new access($space, (int)$this->users['cid']->id))->can_view($room));
        $args = [(string)$room->id(), $name];
        $cm = get_fast_modinfo($this->course)->get_cm($space->cm->id);
        $this->assertFalse(collabspace_pluginfile($this->course, $cm, $space->context, 'media', $args, false));
        $PAGE = new \moodle_page();
        $this->setUser($this->users['ann']);
        $cm = get_fast_modinfo($this->course)->get_cm($space->cm->id);
        $other = [(string)$room->id(), str_repeat('a', 40) . '.png'];
        $this->assertFalse(collabspace_pluginfile($this->course, $cm, $space->context, 'media', $other, false));
        $this->assertFalse(collabspace_pluginfile($this->course, $cm, $space->context, 'other', $args, false));
    }

    public function test_signs_of_mathematics_survive_the_settings_form(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/collabspace/mod_form.php');
        $this->setAdminUser();
        // The welcome message of the enrolment may have set up the theme already.
        $PAGE = new \moodle_page();
        $PAGE->set_course($this->course);
        $space = $this->space(['roles' => 'One', 'tutor' => 1]);
        [, , , $data] = get_moduleinfo_data($space->cm->get_course_module_record(true), $this->course);
        \mod_collabspace_mod_form::mock_submit(['roles' => "Proof p<0.05\nA & B", 'tutorhint' => 'Ask why p<0.05 matters',
            'tutor' => 1, 'name' => 'Task', 'editormode' => 'doc', 'grade' => ['modgrade_type' => 'none']] + (array)$data);
        $cm = $space->cm->get_course_module_record(true);
        $form = new \mod_collabspace_mod_form($data, $space->cm->sectionnum, $cm, $this->course);
        $values = $form->get_submitted_data();
        $this->assertSame(['Proof p<0.05', 'A & B'], preg_split('/\R/', $values->roles));
        $this->assertSame('Ask why p<0.05 matters', $values->tutorhint);
        $this->assertSame(['Proof p<0.05', 'A & B'], $this->space(['roles' => $values->roles])->config->roles);
    }
}
