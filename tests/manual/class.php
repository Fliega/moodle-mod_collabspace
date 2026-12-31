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

/**
 * Fills a course with a class in groups, for the trial in docs/TEST_PLAN.md. For test sites only.
 *
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

use mod_collabspace\local\access;
use mod_collabspace\local\builder;
use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\local\sync;

$defaults = ['course' => '', 'learners' => 200, 'size' => 4, 'steps' => 5, 'password' => '', 'help' => false];
[$options] = cli_get_params($defaults, ['h' => 'help']);
if ($options['help'] || $options['course'] === '') {
    cli_writeln('php mod/collabspace/tests/manual/class.php --course=SHORTNAME');
    cli_writeln('    [--learners=200] [--size=4 people in a group] [--steps=5 texts of each person] [--password=...]');
    exit(0);
}
if (!debugging('', DEBUG_DEVELOPER)) {
    cli_error('This script creates invented people. It runs only on sites with developer debugging.');
}

$names = [
    ['Mia', 'Müller'], ['Jonas', 'Rossi'], ['Aylin', 'Çelik'], ['Chloé', 'Dubois'], ['Łukasz', 'Kowalski'], ['Tariq', 'Haddad'],
    ['Ann-Sophie', 'A & B'], ['Søren', 'Larsen'], ['Kwame', 'Mensah'], ['Priya', 'Sharma'], ['Yuki', 'Tanaka'], ['Diego', 'García'],
    ['Nadia', "O'Brien"], ['Felix', 'Weber'], ['Hanna', 'Novák'], ['Minh', 'Nguyen'], ['=1+1', 'Formula'],
];
$texts = [
    'The rate rises with the concentration until the enzyme is saturated.',
    'We measured each sample three times (p<0.05 & n = 12).',
    'Smith & Okoye report the opposite for low temperatures.', 'Größe und Temperatur wurden konstant gehalten.',
    'This paragraph needs a source.', 'The outlier in run 4 comes from a broken sensor.',
];

$CFG->noemailever = true;
mt_srand(7);
\core\session\manager::set_user(get_admin());
$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
$generator = new testing_data_generator();

$groups = [];
for ($i = 0; $i < (int)$options['learners']; $i++) {
    $number = intdiv($i, max(1, (int)$options['size'])) + 1;
    $name = 'Class group ' . $number;
    $groupid = groups_get_group_by_name($course->id, $name)
        ?: groups_create_group((object)['courseid' => $course->id, 'name' => $name]);
    $username = 'learner' . ($i + 1);
    [$first, $last] = $names[$i % count($names)];
    $user = $DB->get_record('user', ['username' => $username]) ?: $generator->create_user([
        'username' => $username, 'firstname' => $first, 'lastname' => $last, 'email' => $username . '@example.com',
    ] + ($options['password'] !== '' ? ['password' => $options['password']] : []));
    $generator->enrol_user($user->id, $course->id, 'student');
    groups_add_member($groupid, $user->id);
    $groups[$groupid][] = (int)$user->id;
}

$saved = 0;
foreach (get_coursemodules_in_course('collabspace', $course->id) as $module) {
    $space = space::from_cmid((int)$module->id);
    foreach ($space->phase() === space::TOGETHER ? $groups : [] as $groupid => $members) {
        $room = room::open($space, space::TOGETHER, $groupid, 0);
        foreach ($members as $userid) {
            $builder = new builder(builder::new_client());
            for ($step = 0; $step < (int)$options['steps']; $step++) {
                $text = $texts[mt_rand(0, count($texts) - 1)];
                if ($space->record->editormode === 'doc') {
                    $builder->element($builder->root('prosemirror'), 'paragraph', [], [$text]);
                } else if ($space->record->editormode === 'board') {
                    $id = 'e' . $builder->client . '_' . $step;
                    $builder->set($builder->root('elements'), $id, (object)['id' => $id, 'type' => 'text', 'text' => $text,
                        'x' => mt_rand(0, 2000), 'y' => mt_rand(0, 1200), 'width' => 300, 'height' => 25, 'fontSize' => 20]);
                }
            }
            if ($builder->update->structs) {
                $answer = (new sync($room, new access($space, $userid)))->push($builder->update->encode(), false, []);
                $saved += $answer['status'] === 'saved' ? 1 : 0;
            }
        }
    }
}
cli_writeln(count($groups) . ' groups with ' . (int)$options['learners'] . " learners, $saved changes saved.");
