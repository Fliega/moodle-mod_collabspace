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
 * Download of a workspace.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_collabspace\local\pdf;
use mod_collabspace\local\submission;
use mod_collabspace\output\page;

$roomid = required_param('room', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'export', 'view');
$room = $page->open($roomid);
// A workspace in the spotlight can be read by everybody, but not taken away.
if (!$page->access->belongs_to($room) && !$page->access->facilitates()) {
    throw new required_capability_exception($page->space->context, 'mod/collabspace:facilitate', 'nopermissions', '');
}
\core\session\manager::write_close();
$pdf = new pdf($room);
if ($format === 'pdf') {
    send_file($pdf->create(), submission::file_name($room, 'pdf'), 0, 0, true, true, 'application/pdf');
}
send_file($pdf->html(), submission::file_name($room, 'html'), 0, 0, true, true, 'text/html');
