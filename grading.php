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
 * Grading: the list of people, and one person with the workspace beside the form.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\form\grade_form;
use mod_collabspace\local\grader;
use mod_collabspace\local\grades;
use mod_collabspace\local\space;
use mod_collabspace\output\figures;
use mod_collabspace\output\grading_list;
use mod_collabspace\output\page;

$userid = optional_param('userid', 0, PARAM_INT);
$roomid = optional_param('room', 0, PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'grading', 'grade');
$space = $page->space;
$grader = new grader($page->access);
$people = $grader->people();
$output = $PAGE->get_renderer('core');

if (!$userid) {
    $page->title(get_string('grading', 'mod_collabspace'));
    $list = (new grading_list($grader, $page->access, $people))->export_for_template($output);
    echo $output->header();
    echo $output->render_from_template('mod_collabspace/grading', $list);
    echo $output->footer();
    die();
}

if (!isset($people[$userid])) {
    throw new moodle_exception('nopermissiontodo', 'mod_collabspace');
}
$page->title(get_string('grading', 'mod_collabspace') . ': ' . fullname($people[$userid]));
$rooms = $grader->rooms($userid);
$room = $rooms[0] ?? null;
foreach ($rooms as $candidate) {
    $room = $candidate->id() === $roomid ? $candidate : $room;
}
// The form goes back to the workspace that is shown, and a whole group is the one of that workspace.
$here = ['userid' => $userid] + ($room ? ['room' => $room->id()] : []);
$PAGE->set_url($space->url('grading', $here));
$group = $room && $room->phase() === space::TOGETHER ? count($space->people($room->groupid())) : 0;
$form = new grade_form(
    $PAGE->url->out(false),
    ['space' => $space, 'instance' => $grader->instance($userid), 'group' => $group > 1 ? $group : 0]
);
$row = grades::row($space, $userid);
$grade = $row->grade ?? null;
$form->set_data([
    'userid' => $userid,
    'grade' => $grade === null ? ((int)$space->record->grade < 0 ? -1 : '') : format_float((float)$grade, -1),
    'feedback' => ['text' => $row->feedback ?? '', 'format' => $row->feedbackformat ?? FORMAT_HTML],
]);
$order = array_keys($people);
$place = array_search($userid, $order);
$next = $order[$place + 1] ?? 0;
if ($data = $form->get_data()) {
    $count = $grader->save($data, $userid, $room);
    $target = isset($data->savenext) && $next ? ['userid' => $next] : (isset($data->savenext) ? [] : $here);
    redirect(
        $space->url('grading', $target),
        $count > 1 ? get_string('gradesaved', 'mod_collabspace', $count) : get_string('changessaved'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$links = [];
foreach ($rooms as $candidate) {
    $links[] = ['name' => $candidate->phase() === space::ALONE ? get_string(
        'draftof',
        'mod_collabspace',
        $candidate->name()
    ) : $candidate->name(),
        'url' => $space->url('grading', ['userid' => $userid, 'room' => $candidate->id()])->out(false),
        'current' => $candidate === $room];
}
echo $output->header();
echo $output->render_from_template('mod_collabspace/grade', [
    'name' => fullname($people[$userid]),
    'position' => get_string('personof', 'mod_collabspace', ['number' => $place + 1, 'total' => count($order)]),
    'list' => $space->url('grading')->out(false),
    'previous' => $place ? $space->url('grading', ['userid' => $order[$place - 1]])->out(false) : '',
    'next' => $next ? $space->url('grading', ['userid' => $next])->out(false) : '',
    'rooms' => count($links) > 1 ? $links : [],
    'frame' => $room ? $space->url('view', ['room' => $room->id(), 'embed' => 1])->out(false) : '',
    'replay' => $room && $page->access->can('replay') ? $space->url('replay', ['room' => $room->id()])->out(false) : '',
    'figures' => $room ? (new figures($room, $page->access))->export_for_template($output) : null,
    'form' => $form->render(),
]);
echo $output->footer();
