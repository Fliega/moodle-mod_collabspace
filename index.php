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
 * All activities of this kind in a course.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\local\space;

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_course_login($course, true);
$context = \core\context\course::instance($course->id);

$event = \mod_collabspace\event\course_module_instance_list_viewed::create(['context' => $context]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$title = get_string('modulenameplural', 'mod_collabspace');
$PAGE->set_url('/mod/collabspace/index.php', ['id' => $course->id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($course->shortname . ': ' . $title);
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add($title);

$table = new \core_table\output\html_table();
$table->attributes['class'] = 'generaltable w-100';
$table->head = [get_string('name'), get_string('editormode', 'mod_collabspace'), get_string('timelock', 'mod_collabspace')];
$table->align = ['start', 'start', 'start'];
foreach (get_fast_modinfo($course)->get_instances_of('collabspace') as $cm) {
    if (!$cm->uservisible || !has_capability('mod/collabspace:view', $cm->context)) {
        continue;
    }
    $space = space::from_cmid((int)$cm->id);
    $link = \core\output\html_writer::link($cm->url, $cm->get_formatted_name(), $cm->visible ? [] : ['class' => 'dimmed']);
    $table->data[] = [$link, get_string('mode_' . $space->record->editormode, 'mod_collabspace'),
        $space->record->timelock ? userdate($space->record->timelock) : '-'];
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $table->data ? \core\output\html_writer::div(\core\output\html_writer::table($table), 'table-responsive')
    : $OUTPUT->notification(get_string('thereareno', 'moodle', $title), 'info', false);
echo $OUTPUT->footer();
