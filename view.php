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
 * Workspace of a group or a person.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\event\course_module_viewed;
use mod_collabspace\local\room;
use mod_collabspace\local\space;
use mod_collabspace\output\page;
use mod_collabspace\output\workspace;

$roomid = optional_param('room', 0, PARAM_INT);
$embed = optional_param('embed', false, PARAM_BOOL);
[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'view', 'view');
$space = $page->space;

if ($roomid) {
    $page->open($roomid);
} else {
    $groupid = optional_param('group', 0, PARAM_INT);
    if ($groupid && $space->phase() === space::TOGETHER && isset($page->access->visible_groups()[$groupid])) {
        $page->room = room::open($space, space::TOGETHER, $groupid, 0);
        if (!$page->access->can_view($page->room)) {
            throw new required_capability_exception($space->context, 'mod/collabspace:view', 'nopermissions', '');
        }
    } else {
        $page->room = $page->access->own_room();
    }
    if (!$page->room && $page->access->facilitates()) {
        redirect($space->url('overview'));
    }
}

if (!$embed) {
    $event = course_module_viewed::create(['context' => $space->context, 'objectid' => $space->id()]);
    $event->add_record_snapshot('collabspace', $space->record);
    $event->trigger();
    (new completion_info($PAGE->course))->set_module_viewed($space->cm);
} else {
    $PAGE->set_pagelayout('embedded');
    if (method_exists($PAGE, 'set_show_navigation_footer')) {
        // From Moodle 5.3 on, the links to the next activity would stand below the workspace.
        $PAGE->set_show_navigation_footer(false);
    }
}

$output = $PAGE->get_renderer('core');
if (!$page->room) {
    echo $output->header();
    echo $output->notification(get_string('nogroup', 'mod_collabspace'), 'info', false);
    echo $output->footer();
    die();
}
$context = (new workspace($page->room, $page->access, $embed))->export_for_template($output);
$context['others'] = $embed ? [] : (new \mod_collabspace\output\switcher($page->room, $page->access))->export_for_template($output);
echo $output->header();
echo $output->render_from_template('mod_collabspace/workspace', $context);
echo $output->footer();
