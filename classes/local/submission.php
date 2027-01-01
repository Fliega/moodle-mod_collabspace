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

namespace mod_collabspace\local;

use mod_collabspace\analytics\collaboration_graph;

/**
 * Handing in: freezes a workspace, stores the work with its checksum and passes it to an assignment.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission {
    /**
     * Freezes a workspace and writes the receipt.
     *
     * @param room $room the workspace
     * @param int $userid who hands in, 0 for the scheduled task
     * @return \stdClass|null the receipt, null if there was nothing to hand in or it was handed in already
     */
    public static function hand_in(room $room, int $userid): ?\stdClass {
        global $DB;
        $lock = room::lock('room' . $room->id());
        try {
            $room->record = $DB->get_record('collabspace_rooms', ['id' => $room->id()], '*', MUST_EXIST);
            if ($room->record->frozen || !$room->record->timeedited || $room->phase() !== space::TOGETHER) {
                return null;
            }
            $transaction = $DB->start_delegated_transaction();
            $content = $room->snapshot();
            $room->update(['frozen' => 1, 'timemodified' => space::now()]);
            $receipt = (object)['roomid' => $room->id(), 'userid' => $userid, 'sha256' => hash('sha256', $content),
                'seqnum' => $room->record->headseq, 'content' => $content, 'detail' => json_encode(self::shares($room)),
                'assigncmid' => (int)$room->space->record->assigncmid, 'timecreated' => space::now()];
            $receipt->id = $DB->insert_record('collabspace_receipts', $receipt);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        \mod_collabspace\event\workspace_handed_in::create_from_room($room, $userid)->trigger();
        if ($receipt->assigncmid) {
            $shared = $room->groupid() || $room->space->groupmode() === NOGROUPS;
            foreach ($shared ? array_keys($room->space->people($room->groupid())) : [] as $member) {
                $task = new \mod_collabspace\task\deliver_work();
                $task->set_custom_data(['receiptid' => (int)$receipt->id, 'userid' => (int)$member]);
                $task->set_userid((int)$member);
                \core\task\manager::queue_adhoc_task($task);
            }
        }
        return $receipt;
    }

    /**
     * Receipt of a person who has just handed in. The browser asks again if the first answer was lost on the way.
     *
     * @param room $room the workspace
     * @param int $userid the person
     * @return \stdClass|null null if the workspace is open or somebody else has handed it in
     */
    public static function handed_in_by(room $room, int $userid): ?\stdClass {
        global $DB;
        $rows = $DB->get_records('collabspace_receipts', ['roomid' => $room->id()], 'id DESC', '*', 0, 1);
        $last = reset($rows);
        return $room->record->frozen && $last && (int)$last->userid === $userid ? $last : null;
    }

    /**
     * Opens a workspace again.
     *
     * @param room $room the workspace
     */
    public static function reopen(room $room): void {
        $room->update(['frozen' => 0, 'timemodified' => space::now()]);
    }

    /**
     * Share of each person for the receipt.
     *
     * @param room $room the workspace
     * @return array[] by user
     */
    private static function shares(room $room): array {
        $keep = array_flip(['visible', 'share', 'added', 'deleted', 'minutes']);
        return array_map(fn($person) => array_intersect_key($person, $keep), (new collaboration_graph($room))->people());
    }

    /**
     * True if the stored work still has the checksum of its receipt.
     *
     * @param \stdClass $receipt the receipt
     * @return bool
     */
    public static function is_intact(\stdClass $receipt): bool {
        return hash_equals($receipt->sha256, hash('sha256', (string)$receipt->content));
    }

    /**
     * What has arrived in the assignment.
     *
     * @param \stdClass $receipt the receipt
     * @return string empty without an assignment
     */
    public static function delivery_text(\stdClass $receipt): string {
        if (!$receipt->assigncmid) {
            return '';
        }
        $done = 0;
        $problems = [];
        foreach (json_decode((string)$receipt->detail, true) ?: [] as $person) {
            $state = $person['delivered'] ?? null;
            $done += $state === 1 ? 1 : 0;
            if (is_string($state)) {
                $problems[$state] = $state;
            }
        }
        if (!$done && !$problems) {
            return get_string('delivery_waiting', 'mod_collabspace');
        }
        return trim(get_string('delivery_done', 'mod_collabspace', $done) . ' ' . implode(' ', $problems));
    }

    /**
     * Name of the downloaded work.
     *
     * @param room $room the workspace
     * @param string $ending ending without the dot
     * @return string
     */
    public static function file_name(room $room, string $ending): string {
        $name = clean_filename($room->space->name() . ' - ' . $room->name());
        return \core_text::substr($name, 0, 120) . '.' . $ending;
    }

    /**
     * Passes the work to the assignment for one person.
     *
     * @param \stdClass $receipt the receipt
     * @param int $userid the person, who is also the current user
     * @return string[] reasons why it did not work, empty on success
     */
    public static function deliver(\stdClass $receipt, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $space = space::from_id((int)$DB->get_field('collabspace_rooms', 'collabspaceid', ['id' => $receipt->roomid], MUST_EXIST));
        $room = room::load($space, (int)$receipt->roomid);
        $modinfo = get_fast_modinfo($space->record->course, $userid);
        $cm = $modinfo->cms[$receipt->assigncmid] ?? null;
        // Rights and dates are those of this moment, not of the moment of handing in.
        if (!$cm || $cm->modname !== 'assign' || !$cm->uservisible || !(new access($space, $userid))->can('edit')) {
            return [get_string('assignunavailable', 'mod_collabspace')];
        }
        $context = \core\context\module::instance($cm->id);
        $assign = new \assign($context, $cm, $cm->get_course());
        $plugin = $assign->get_submission_plugin_by_type('file');
        if (!$plugin || !$plugin->is_enabled() || !has_capability('mod/assign:submit', $context, $userid)) {
            return [get_string('assignnofiles', 'mod_collabspace')];
        }
        if (!$assign->submissions_open($userid)) {
            return [get_string('assignclosed', 'mod_collabspace')];
        }
        $old = $assign->get_instance()->teamsubmission ? $assign->get_group_submission($userid, 0, false)
            : $assign->get_user_submission($userid, false);
        $draftid = 0;
        file_prepare_draft_area($draftid, $context->id, 'assignsubmission_file', ASSIGNSUBMISSION_FILE_FILEAREA, $old->id ?? null);
        $name = self::file_name($room, 'pdf');
        $storage = get_file_storage();
        $draft = ['contextid' => \core\context\user::instance($userid)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftid, 'filepath' => '/', 'filename' => $name, 'userid' => $userid];
        $same = $storage->get_file($draft['contextid'], 'user', 'draft', $draftid, '/', $name);
        if ($same) {
            $same->delete();
        }
        $files = $storage->get_area_files($draft['contextid'], 'user', 'draft', $draftid, 'id', false);
        if (count($files) >= max(1, (int)$plugin->get_config('maxfilesubmissions'))) {
            return [get_string('assignfull', 'mod_collabspace')];
        }
        $storage->create_file_from_string($draft, (new pdf($room))->create($receipt));
        $data = (object)['userid' => $userid, 'files_filemanager' => $draftid];
        $text = $assign->get_submission_plugin_by_type('onlinetext');
        if ($text && $text->is_enabled()) {
            $data->onlinetext_editor = self::online_text($context->id, (int)($old->id ?? 0), $receipt);
        }
        $notices = [];
        return $assign->save_submission($data, $notices) ? [] : array_map('strval', $notices);
    }

    /**
     * Text for an assignment that also takes online texts. What somebody has written there before stays, with its pictures. The
     * checksum only fills an empty field.
     *
     * @param int $contextid context of the assignment
     * @param int $submissionid what the person has submitted so far, or 0
     * @param \stdClass $receipt the receipt
     * @return array value of an editor field
     */
    private static function online_text(int $contextid, int $submissionid, \stdClass $receipt): array {
        global $DB;
        $written = $submissionid ? $DB->get_record('assignsubmission_onlinetext', ['submission' => $submissionid]) : null;
        $draftid = 0;
        $text = file_prepare_draft_area(
            $draftid,
            $contextid,
            'assignsubmission_onlinetext',
            ASSIGNSUBMISSION_ONLINETEXT_FILEAREA,
            $submissionid ?: null,
            ['subdirs' => true],
            $written->onlinetext ?? ''
        );
        $keep = trim((string)$text) !== '';
        return ['text' => $keep ? $text : s($receipt->sha256), 'format' => $keep ? $written->onlineformat : FORMAT_HTML,
            'itemid' => $draftid];
    }
}
