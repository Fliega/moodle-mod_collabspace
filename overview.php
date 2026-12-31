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
 * All workspaces of the class at a glance.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\local\classview;
use mod_collabspace\local\space;
use mod_collabspace\output\page;
use mod_collabspace\output\workspace;

[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'overview', 'facilitate');
$space = $page->space;
$page->title(get_string('overview', 'mod_collabspace'));

$config = workspace::library() + [
    'cmid' => (int)$space->cm->id,
    'mode' => $space->record->editormode,
    'alone' => $space->phase() === space::ALONE,
    'phaseend' => (int)$space->record->phaseend,
    'starts' => $page->access->edits_template(),
    'spotlights' => $page->access->all_groups(),
    'groups' => $space->groupmode() !== NOGROUPS,
    'urls' => [
        'view' => $space->url()->out(false),
        'replay' => $page->access->can('replay') ? $space->url('replay')->out(false) : '',
    ],
    'rooms' => (new classview($page->access))->rooms(),
    'texts' => workspace::texts(),
];
$output = $PAGE->get_renderer('core');
echo $output->header();
echo $output->render_from_template('mod_collabspace/overview', ['config' => json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP)]);
echo $output->footer();
