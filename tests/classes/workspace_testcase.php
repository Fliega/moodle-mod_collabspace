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

namespace mod_collabspace\tests;

use mod_collabspace\local\access;
use mod_collabspace\local\builder;
use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\local\sync;

/**
 * Course with two groups, a teacher and an activity, and short ways to write into a workspace.
 *
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class workspace_testcase extends \advanced_testcase {
    /** @var \stdClass Course with two groups. */
    protected \stdClass $course;

    /** @var \stdClass Teacher who may change the course. */
    protected \stdClass $teacher;

    /** @var \stdClass[] Learners: ann and ben are in the first group, cid is in the second, dan in none. */
    protected array $users = [];

    /** @var \stdClass[] The two groups. */
    protected array $groups = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $this->teacher = $generator->create_and_enrol(
            $this->course,
            'editingteacher',
            ['firstname' => 'Tess', 'lastname' => 'Ott']
        );
        foreach (['ann' => 'Ann', 'ben' => 'Ben', 'cid' => 'Cid', 'dan' => 'Dan'] as $key => $name) {
            $this->users[$key] = $generator->create_and_enrol(
                $this->course,
                'student',
                ['firstname' => $name, 'lastname' => 'Lee']
            );
        }
        foreach (['ann' => 0, 'ben' => 0, 'cid' => 1] as $key => $number) {
            $this->groups[$number] ??= $generator->create_group(['courseid' => $this->course->id, 'name' => "Group {$number}"]);
            $generator->create_group_member(['groupid' => $this->groups[$number]->id, 'userid' => $this->users[$key]->id]);
        }
    }

    /**
     * Creates an activity with separate groups.
     *
     * @param array $values other settings
     * @return space
     */
    protected function space(array $values = []): space {
        $module = $this->getDataGenerator()->create_module('collabspace', $values + ['course' => $this->course->id,
            'groupmode' => SEPARATEGROUPS, 'editormode' => 'doc']);
        return space::from_id((int)$module->id);
    }

    /**
     * Deletes an activity, in Moodle 4.5 as well as in 5.2 and later.
     *
     * @param int $cmid course module id
     */
    protected function delete_activity(int $cmid): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }

    /**
     * Workspace of a person, read anew.
     *
     * @param space $space the activity
     * @param string $user key of the person
     * @return room
     */
    protected function room(space $space, string $user = 'ann'): room {
        return (new access(space::from_id($space->id()), (int)$this->users[$user]->id))->own_room();
    }

    /**
     * Saves an update for a person.
     *
     * @param room $room the workspace
     * @param \stdClass $user the person
     * @param builder $builder what the browser has written so far
     * @param bool $relay true if parts of others are inside
     * @param array $pastes large insertions the browser has noticed
     * @return array answer of the server
     */
    protected function push(room $room, \stdClass $user, builder $builder, bool $relay = false, array $pastes = []): array {
        $access = new access($room->space, (int)$user->id);
        return (new sync($room, $access))->push($builder->update->encode(), $relay, $pastes);
    }

    /**
     * Writes a paragraph at the start of a document, or a file or shape in the other modes.
     *
     * @param room $room the workspace
     * @param \stdClass $user the person
     * @param string $text the text
     * @return builder the browser of the person, to go on with
     */
    protected function write(room $room, \stdClass $user, string $text): builder {
        $builder = new builder(builder::new_client());
        switch ($room->space->record->editormode) {
            case 'code':
                $builder->text($builder->root('codetext:main'), $text);
                break;
            case 'board':
                $builder->set($builder->root('elements'), 'e' . $builder->client, (object)['id' => 'e' . $builder->client,
                    'type' => 'text', 'text' => $text, 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 25, 'fontSize' => 20]);
                break;
            default:
                $builder->element($builder->root('prosemirror'), 'paragraph', [], [$text]);
        }
        $this->assertSame('saved', $this->push($room, $user, $builder)['status']);
        return $builder;
    }
}
