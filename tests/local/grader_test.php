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

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\grader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\event\work_graded::class)]
/**
 * Tests of grades and feedback.
 *
 * @covers     \mod_collabspace\local\grader
 * @covers     \mod_collabspace\local\grades
 * @covers     \mod_collabspace\event\work_graded
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grader_test extends workspace_testcase {
    /**
     * Values of the grading form.
     *
     * @param string $grade the grade
     * @param bool $group true for the whole group
     * @return \stdClass
     */
    private static function form(string $grade, bool $group = false): \stdClass {
        return (object)['grade' => $grade, 'feedback' => ['text' => '<p>Well argued, p&lt;0.05</p>', 'format' => FORMAT_HTML],
            'wholegroup' => $group];
    }

    /**
     * Grade of a person in the gradebook.
     *
     * @param space $space the activity
     * @param string $user key of the person
     * @return float|null
     */
    private function gradebook(space $space, string $user): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $userid = $this->users[$user]->id;
        $grade = grade_get_grades($this->course->id, 'mod', 'collabspace', $space->id(), $userid)->items[0]->grades[$userid]->grade;
        return $grade === null ? null : (float)$grade;
    }

    public function test_grade_for_one_and_for_all(): void {
        $this->setUser($this->teacher);
        $space = $this->space();
        $room = $this->room($space);
        $grader = new grader(new access($space, (int)$this->teacher->id));
        $this->assertSame(1, $grader->save(self::form('71.5'), (int)$this->users['ann']->id, $room));
        $this->assertSame([71.5, null], [$this->gradebook($space, 'ann'), $this->gradebook($space, 'ben')]);
        $this->assertSame(2, $grader->save(self::form('80', true), (int)$this->users['ann']->id, $room));
        $grades = array_map(fn($user) => $this->gradebook($space, $user), ['ann', 'ben', 'cid']);
        $this->assertSame([80.0, 80.0, null], $grades);
        $grader->save(self::form(''), (int)$this->users['ann']->id, $room);
        $this->assertNull($this->gradebook($space, 'ann'));
        $figures = $grader->figures([(int)$this->users['ben']->id]);
        $this->assertSame(80.0, $figures[$this->users['ben']->id]->grade);
    }

    public function test_rubric(): void {
        $this->setUser($this->teacher);
        $space = $this->space();
        $room = $this->room($space);
        $rubrics = $this->getDataGenerator()->get_plugin_generator('gradingform_rubric');
        $controller = $rubrics->get_test_rubric($space->context, 'mod_collabspace', 'workspace');
        $access = new access($space, (int)$this->teacher->id);
        $grader = new grader($access);
        $this->assertCount(2, grades::criteria($space));
        $ann = (int)$this->users['ann']->id;
        $row = grades::row($space, $ann, (int)$this->teacher->id);
        $data = self::form('', true);
        $data->advancedgrading = $rubrics->get_test_form_data($controller, (int)$row->id, 1, 'Good', 1, 'Fine');
        $this->assertSame(2, $grader->save($data, $ann, $room));
        $this->assertGreaterThan(0, $this->gradebook($space, 'ann'));
        $this->assertSame($this->gradebook($space, 'ann'), $this->gradebook($space, 'ben'));
        grades::delete_fillings($space->id(), $space->context);
        $this->assertSame([], $controller->get_active_instances($row->id));
    }

    public function test_feedback_comes_with_the_grade(): void {
        global $DB;
        $this->setUser($this->teacher);
        $space = $this->space();
        $room = $this->room($space);
        $DB->insert_record('collabspace_feedback', ['roomid' => $room->id(), 'userid' => $this->teacher->id, 'criterion' => '',
            'comment' => 'Which source?', 'anchor' => '[]', 'quote' => 'x', 'timecreated' => 1, 'timemodified' => 1]);
        $seen = fn(string $user) => count(grades::feedback($room, new access($space, (int)$this->users[$user]->id)));
        $this->assertSame(0, $seen('ann'));
        $this->assertCount(1, grades::feedback($room, new access($space, (int)$this->teacher->id)));
        $grader = new grader(new access($space, (int)$this->teacher->id));
        $grader->save(self::form('50', true), (int)$this->users['ann']->id, $room);
        $this->assertSame(1, $seen('ann'));
        $this->assertSame(0, $seen('cid'));
        $result = fn(string $user) => grades::result($space, (int)$this->users[$user]->id);
        $this->assertStringContainsString('50', $result('ann')['grade']);
        $this->assertNull($result('cid'));
        // Hidden in the gradebook means hidden here.
        $item = \grade_item::fetch(
            ['itemmodule' => 'collabspace', 'iteminstance' => $space->id(), 'courseid' => $this->course->id]
        );
        $item->set_hidden(1);
        $this->assertSame(0, $seen('ann'));
        $this->assertNull($result('ann'));
    }

    public function test_scale(): void {
        $this->setUser($this->teacher);
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Weak,Fair,Good']);
        $space = $this->space(['grade' => -$scale->id]);
        $grader = new grader(new access($space, (int)$this->teacher->id));
        $grader->save(self::form('3'), (int)$this->users['ann']->id, $this->room($space));
        $this->assertSame(3.0, $this->gradebook($space, 'ann'));
        $grader->save(self::form('-1'), (int)$this->users['ann']->id, $this->room($space));
        $this->assertNull($this->gradebook($space, 'ann'));
    }

    public function test_people_in_the_list(): void {
        $space = $this->space();
        $room = $this->room($space);
        $grader = new grader(new access($space, (int)$this->teacher->id));
        $this->assertCount(4, $grader->people());
        $this->assertSame([$room->id()], array_map(fn($one) => $one->id(), $grader->rooms((int)$this->users['ben']->id)));
        $this->assertSame([], $grader->rooms((int)$this->users['dan']->id));
    }
}
