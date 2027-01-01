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

use mod_collabspace\local\room;
use mod_collabspace\local\space;

/**
 * Restores the data of an activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_collabspace_activity_structure_step extends restore_activity_structure_step {
    /** @var string[] Tables of the parts of a workspace. */
    private const TABLES = ['delta' => 'deltas', 'client' => 'clients', 'forensic' => 'forensics', 'version' => 'versions',
        'card' => 'cards', 'feedback' => 'feedback', 'receipt' => 'receipts'];

    #[\Override]
    protected function define_structure() {
        $paths = [new restore_path_element('collabspace', '/activity/collabspace'),
            new restore_path_element('collabspace_room', '/activity/collabspace/rooms/room')];
        foreach (array_keys(self::TABLES) as $name) {
            $paths[] = new restore_path_element('collabspace_' . $name, "/activity/collabspace/rooms/room/{$name}list/{$name}");
        }
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('collabspace_grade', '/activity/collabspace/grades/grade');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the activity.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace($data): void {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        $data->editormode = in_array($data->editormode, space::MODES, true) ? $data->editormode : 'doc';
        $data->workflowconfig = json_encode(space::decode_config($data->workflowconfig));
        $data->phaseend = $this->apply_date_offset($data->phaseend);
        $data->timelock = $this->apply_date_offset($data->timelock);
        if (!$this->get_setting_value('userinfo') && space::decode_config($data->workflowconfig)->jigsaw) {
            $data->phase = space::ALONE;
        }
        if ($data->grade < 0) {
            $data->grade = -$this->get_mappingid('scale', abs($data->grade));
        }
        $data->spotlightroomid = 0;
        $this->apply_activity_instance($DB->insert_record('collabspace', $data));
    }

    /**
     * Restores a workspace.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_room($data): void {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $template = (int)$data->phase === room::TEMPLATE;
        if (!$template && !$this->get_setting_value('userinfo')) {
            $this->set_mapping('collabspace_room', $oldid, 0);
            return;
        }
        $groupid = $data->groupid ? (int)$this->get_mappingid('group', $data->groupid) : 0;
        $userid = $data->userid ? (int)$this->get_mappingid('user', $data->userid) : 0;
        if (($data->groupid && !$groupid) || ($data->userid && !$userid)) {
            // Without its group or its person nobody could open the workspace.
            $this->set_mapping('collabspace_room', $oldid, 0);
            return;
        }
        $data->groupid = $groupid;
        $data->userid = $userid;
        $data->collabspaceid = $this->get_new_parentid('collabspace');
        $roles = json_decode((string)$data->rolemap, true);
        foreach (is_array($roles) ? $roles : [] as $name => $people) {
            $roles[$name] = array_values(array_filter(array_map($this->user(...), (array)$people)));
            if ($people && !$roles[$name]) {
                // Nobody of them was restored. Without an entry the role goes to a member of the group.
                unset($roles[$name]);
            }
        }
        $data->rolemap = $roles ? json_encode($roles) : null;
        // The content is drawn anew from the workspace, so that nothing foreign comes in with a changed backup.
        $data->snapshotcontent = null;
        $data->snapshotseq = 0;
        $this->set_mapping('collabspace_room', $oldid, $DB->insert_record('collabspace_rooms', $data), true);
    }

    /**
     * New id of a person, 0 if the person was not restored.
     *
     * @param mixed $userid old id
     * @return int
     */
    private function user(mixed $userid): int {
        return $userid ? (int)$this->get_mappingid('user', (int)$userid) : 0;
    }

    /**
     * Restores a part of a workspace.
     *
     * @param string $name name of the part
     * @param array $data values of the backup
     */
    private function part(string $name, array $data): void {
        global $DB;
        $data = (object)$data;
        $data->roomid = $this->get_new_parentid('collabspace_room');
        if (!$data->roomid) {
            return;
        }
        $data->userid = $this->user($data->userid);
        if ($name === 'forensic') {
            $data->adjacentuserid = $this->user($data->adjacentuserid);
        } else if ($name === 'feedback') {
            $data->anchor = is_array(json_decode((string)$data->anchor, true)) ? $data->anchor : null;
        } else if ($name === 'receipt') {
            $detail = [];
            foreach (json_decode((string)$data->detail, true) ?: [] as $userid => $figures) {
                $detail[$this->user($userid)] = $figures;
            }
            unset($detail[0]);
            $data->detail = json_encode((object)$detail);
            $data->assigncmid = 0;
        }
        $DB->insert_record('collabspace_' . self::TABLES[$name], $data);
    }

    /**
     * Restores a step.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_delta($data): void {
        $this->part('delta', $data);
    }

    /**
     * Restores a browser session.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_client($data): void {
        $this->part('client', $data);
    }

    /**
     * Restores the work of one minute.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_forensic($data): void {
        $this->part('forensic', $data);
    }

    /**
     * Restores a named version.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_version($data): void {
        $this->part('version', $data);
    }

    /**
     * Restores a question of the tutor.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_card($data): void {
        $this->part('card', $data);
    }

    /**
     * Restores a comment of a grader.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_feedback($data): void {
        $this->part('feedback', $data);
    }

    /**
     * Restores a receipt.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_receipt($data): void {
        $this->part('receipt', $data);
    }

    /**
     * Restores a grade.
     *
     * @param array $data values of the backup
     */
    protected function process_collabspace_grade($data): void {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->collabspaceid = $this->get_new_parentid('collabspace');
        $data->userid = $this->user($data->userid);
        $data->grader = $this->user($data->grader);
        if (!$data->userid) {
            return;
        }
        $newid = $DB->insert_record('collabspace_grades', $data);
        $this->set_mapping(restore_gradingform_plugin::itemid_mapping('workspace'), $oldid, $newid);
    }

    #[\Override]
    protected function after_execute() {
        $this->add_related_files('mod_collabspace', 'intro', null);
        $this->add_related_files('mod_collabspace', 'media', 'collabspace_room');
    }

    #[\Override]
    protected function after_restore() {
        global $DB;
        // The assignment can come after this activity in the backup, so its new number is known only now.
        $record = $DB->get_record('collabspace', ['id' => $this->task->get_activityid()], '*', MUST_EXIST);
        if ($record->assigncmid) {
            $cmid = (int)$this->get_mappingid('course_module', $record->assigncmid);
            $DB->set_field('collabspace', 'assigncmid', $cmid, ['id' => $record->id]);
        }
        collabspace_refresh_events(0, $record, $this->task->get_moduleid());
    }
}
