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

namespace mod_collabspace\task;

use mod_collabspace\local\submission;

/**
 * Passes handed in work to the assignment, once for each member of the group.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deliver_work extends \core\task\adhoc_task {
    /**
     * Name for people.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_deliver', 'mod_collabspace');
    }

    /**
     * Runs the task.
     */
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $receipt = $DB->get_record('collabspace_receipts', ['id' => $data->receiptid]);
        if (!$receipt) {
            return;
        }
        $problems = submission::deliver($receipt, (int)$data->userid);
        mtrace($problems ? '  ' . implode(' ', $problems) : '  Passed on');
        $lock = \mod_collabspace\local\room::lock('receipt' . $receipt->id);
        try {
            // Teachers see on the receipt page what has arrived.
            $detail = json_decode((string)$DB->get_field('collabspace_receipts', 'detail', ['id' => $receipt->id]), true) ?: [];
            $detail[$data->userid]['delivered'] = $problems ? implode(' ', $problems) : 1;
            $DB->set_field('collabspace_receipts', 'detail', json_encode($detail), ['id' => $receipt->id]);
        } finally {
            $lock->release();
        }
    }
}
