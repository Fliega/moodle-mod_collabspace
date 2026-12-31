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

namespace mod_collabspace\output;

use mod_collabspace\local\access;
use mod_collabspace\local\grader;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\output\workspace::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\output\figures::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\output\grading_list::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\output\switcher::class)]
/**
 * Tests of the data for the pages.
 *
 * @covers     \mod_collabspace\output\workspace
 * @covers     \mod_collabspace\output\figures
 * @covers     \mod_collabspace\output\grading_list
 * @covers     \mod_collabspace\output\switcher
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pages_test extends workspace_testcase {
    public function test_names_are_escaped_once(): void {
        global $DB, $PAGE;
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $this->users['ann']->id]);
        $space = $this->space(['name' => 'A & B']);
        $room = $this->room($space);
        $this->write($room, $this->users['ann'], 'Text');
        $this->write($room, $this->users['ben'], 'Text');
        $this->setUser($this->teacher);
        $PAGE->set_url('/mod/collabspace/view.php');
        $PAGE->set_context($space->context);
        $renderer = $PAGE->get_renderer('core');
        $access = new access($space, (int)$this->teacher->id);
        $grader = new grader($access);
        $pages = ['figures' => new figures($room, $access), 'grading' => new grading_list($grader, $access, $grader->people()),
            'workspace' => new workspace($room, $access)];
        $others = (new switcher($room, $access))->export_for_template($renderer);
        foreach ($pages as $name => $page) {
            $data = $page->export_for_template($renderer) + ['others' => $others];
            $html = $renderer->render_from_template('mod_collabspace/' . $name, $data);
            $this->assertStringNotContainsString('<b>Ann', $html, $name);
            $this->assertStringNotContainsString('&amp;amp;', $html, $name);
            $this->assertStringNotContainsString('[[', $html, $name);
        }
    }
}
