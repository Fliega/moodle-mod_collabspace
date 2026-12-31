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
 * How a workspace came about, step by step.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\output\figures;
use mod_collabspace\output\page;
use mod_collabspace\output\workspace;

[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'replay', 'replay');
$room = $page->open(required_param('room', PARAM_INT));
if ($room->phase() === \mod_collabspace\local\room::TEMPLATE) {
    redirect($page->space->url('template'));
}
$page->title(get_string('replay', 'mod_collabspace') . ': ' . $room->name());

$output = $PAGE->get_renderer('core');
$context = (new workspace($room, $page->access, false, 'replay'))->export_for_template($output);
$context['figures'] = (new figures($room, $page->access))->export_for_template($output);
$context['back'] = $page->space->url('view', ['room' => $room->id()])->out(false);
echo $output->header();
echo $output->render_from_template('mod_collabspace/replay', $context);
echo $output->footer();
