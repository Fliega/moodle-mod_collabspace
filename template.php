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
 * Editor for the content every new workspace starts with.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\local\room;
use mod_collabspace\output\page;
use mod_collabspace\output\workspace;

[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'template', 'facilitate');
require_capability('moodle/course:manageactivities', $page->space->context);
$page->title(get_string('template', 'mod_collabspace'));
$room = room::open($page->space, room::TEMPLATE, 0, 0);
$started = $DB->record_exists_select('collabspace_rooms', 'collabspaceid = ? AND phase > 0', [$page->space->id()]);

$output = $PAGE->get_renderer('core');
echo $output->header();
echo $output->notification(
    get_string($started ? 'template_started' : 'template_text', 'mod_collabspace'),
    $started ? 'warning' : 'info',
    false
);
echo $output->render_from_template(
    'mod_collabspace/workspace',
    (new workspace($room, $page->access))->export_for_template($output)
);
echo $output->footer();
