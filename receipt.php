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
 * Receipt of handed in work: checksum, shares and state of the delivery.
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

$id = required_param('receipt', PARAM_INT);
$download = optional_param('download', false, PARAM_BOOL);
[$course, $cm] = get_course_and_cm_from_cmid(required_param('id', PARAM_INT), 'collabspace');
require_login($course, true, $cm);
$page = new page($cm, 'receipt', 'view');
$space = $page->space;
$receipt = $DB->get_record('collabspace_receipts', ['id' => $id], '*', MUST_EXIST);
$room = $page->open((int)$receipt->roomid);
if (!$page->access->belongs_to($room) && !$page->access->facilitates()) {
    throw new required_capability_exception($space->context, 'mod/collabspace:facilitate', 'nopermissions', '');
}
$url = $space->url('receipt', ['receipt' => $receipt->id]);
$PAGE->set_url($url);
if ($download) {
    \core\session\manager::write_close();
    send_file((new pdf($room))->create($receipt), submission::file_name($room, 'pdf'), 0, 0, true, true, 'application/pdf');
}
$page->title(get_string('receipt', 'mod_collabspace'));

$people = [];
foreach (json_decode((string)$receipt->detail, true) ?: [] as $userid => $person) {
    $user = core_user::get_user($userid);
    $people[] = ['name' => $user && $page->access->sees_person((int)$userid) ? fullname($user) : get_string(
        'deleteduser',
        'mod_collabspace'
    ),
        'share' => (int)($person['share'] ?? 0), 'added' => (int)($person['added'] ?? 0),
        'deleted' => (int)($person['deleted'] ?? 0),
        'minutes' => (int)($person['minutes'] ?? 0)];
}
usort($people, fn($a, $b) => $b['share'] <=> $a['share']);
$author = $receipt->userid ? core_user::get_user($receipt->userid) : null;
$output = $PAGE->get_renderer('core');
echo $output->header();
echo $output->render_from_template('mod_collabspace/receipt', [
    'room' => $room->name(),
    'when' => userdate($receipt->timecreated),
    'who' => $author ? fullname($author) : get_string('schedule', 'mod_collabspace'),
    'sha256' => $receipt->sha256,
    'intact' => submission::is_intact($receipt),
    'delivery' => submission::delivery_text($receipt),
    'people' => $people,
    'download' => (new \core\url($url, ['download' => 1]))->out(false),
    'back' => $space->url('view', ['room' => $room->id()])->out(false),
]);
echo $output->footer();
