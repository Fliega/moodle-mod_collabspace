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

namespace mod_collabspace\backup;

use mod_collabspace\analytics\collaboration_graph;
use mod_collabspace\local\media;
use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\local\submission;
use mod_collabspace\tests\workspace_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\media::class)]
/**
 * Tests of backup, restore and duplicating.
 *
 * @covers     \mod_collabspace\local\media
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restore_test extends workspace_testcase {
    /**
     * Copies the course.
     *
     * @param bool $users true with the work of the learners
     * @return \stdClass the new course
     */
    private function copy_course(bool $users): \stdClass {
        global $CFG, $USER;
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $mode = $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT;
        $id = $this->course->id;
        $quiet = \backup::INTERACTIVE_NO;
        $backup = new \backup_controller(\backup::TYPE_1COURSE, $id, \backup::FORMAT_MOODLE, $quiet, $mode, $USER->id);
        $backup->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $backup->get_plan()->get_setting('users')->set_value($users);
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $file = $backup->get_results()['backup_destination'] ?? null;
        $backup->destroy();
        if ($file) {
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($id));
        }
        $new = \restore_dbops::create_new_course('Copy', 'COPY', $this->course->category);
        $restore = new \restore_controller($id, $new, $quiet, $mode, $USER->id, \backup::TARGET_NEW_COURSE);
        $restore->execute_precheck();
        $restore->execute_plan();
        $restore->destroy();
        return get_course($new);
    }

    public function test_work_comes_back_with_its_authors(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $space = $this->space(['assigncmid' => $assign->cmid, 'roles' => "One\nTwo", 'intro' => 'Task']);
        $room = $this->room($space);
        $room->roles();
        $this->write($room, $this->users['ann'], 'Text of Ann');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $picture = media::save($room, (int)$this->users['ann']->id, $png);
        submission::hand_in($room, (int)$this->users['ann']->id);
        $course = $this->copy_course(true);
        $new = space::from_id((int)$DB->get_field('collabspace', 'id', ['course' => $course->id], MUST_EXIST));
        $this->assertSame($space->config->roles, $new->config->roles);
        $linked = get_fast_modinfo($course)->get_cm($new->record->assigncmid);
        $this->assertSame('assign', $linked->modname);
        $group = $DB->get_field('groups', 'id', ['courseid' => $course->id, 'name' => 'Group 0'], MUST_EXIST);
        $row = $DB->get_record('collabspace_rooms', ['collabspaceid' => $new->id(), 'groupid' => $group], '*', MUST_EXIST);
        $copy = new room($new, $row);
        $this->assertStringContainsString('Text of Ann', $copy->snapshot());
        $this->assertSame($room->state(), $copy->state());
        $this->assertSame(11, (new collaboration_graph($copy))->people()[$this->users['ann']->id]['visible']);
        $files = get_file_storage();
        $this->assertTrue($files->file_exists($new->context->id, 'mod_collabspace', 'media', $copy->id(), '/', $picture));
        $receipt = $DB->get_record('collabspace_receipts', ['roomid' => $copy->id()], '*', MUST_EXIST);
        $this->assertTrue(submission::is_intact($receipt));
        $this->assertArrayHasKey($this->users['ann']->id, json_decode($receipt->detail, true));
    }

    public function test_copy_without_people_keeps_the_template(): void {
        global $DB;
        $space = $this->space(['jigsaw' => 1]);
        $this->write(room::open($space, room::TEMPLATE, 0, 0), $this->teacher, 'Our question');
        $this->write($this->room($space), $this->users['ann'], 'Private');
        $space->start_group_phase();
        $course = $this->copy_course(false);
        $new = space::from_id((int)$DB->get_field('collabspace', 'id', ['course' => $course->id], MUST_EXIST));
        $rows = $DB->get_records('collabspace_rooms', ['collabspaceid' => $new->id()]);
        $this->assertEquals([room::TEMPLATE], array_column($rows, 'phase'));
        $this->assertSame(space::ALONE, $new->phase());
        $this->assertStringNotContainsString('Private', base64_decode($new->record->templateyjs));
        $this->assertStringContainsString('Our question', room::open($new, 1, 0, (int)$this->users['ann']->id)->snapshot());
    }

    public function test_duplicating(): void {
        $this->setAdminUser();
        $space = $this->space(['roles' => "One\nTwo"]);
        $this->write($this->room($space), $this->users['ann'], 'Private');
        $cm = method_exists(\core_courseformat\local\cmactions::class, 'duplicate')
            ? \core_courseformat\formatactions::cm($this->course)->duplicate((int)$space->cm->id)
            : duplicate_module($this->course, $space->cm);
        $new = space::from_cmid((int)$cm->id);
        $this->assertSame(['One', 'Two'], $new->config->roles);
        $this->assertStringNotContainsString('Private', $this->room($new)->snapshot());
    }

    public function test_role_of_somebody_who_is_not_restored_goes_to_a_member(): void {
        global $DB;
        $room = $this->room($this->space(['roles' => "One\nTwo"]));
        $ben = (int)$this->users['ben']->id;
        $room->update(['rolemap' => json_encode(['One' => [99999999], 'Two' => [$ben]])]);
        $course = $this->copy_course(true);
        $new = space::from_id((int)$DB->get_field('collabspace', 'id', ['course' => $course->id], MUST_EXIST));
        $record = $DB->get_record('collabspace_rooms', ['collabspaceid' => $new->id()], '*', MUST_EXIST);
        $this->assertEquals(['Two' => [$ben]], json_decode($record->rolemap, true));
        $this->assertNotSame([], (new room($new, $record))->roles()['One']);
    }
}
