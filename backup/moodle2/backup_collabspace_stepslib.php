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
 * Data of an activity in a backup.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_collabspace_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');
        $root = new backup_nested_element('collabspace', ['id'], ['name', 'intro', 'introformat', 'editormode', 'templateyjs',
            'workflowconfig', 'phase', 'phaseend', 'timelock', 'assigncmid', 'grade', 'completionedits', 'timecreated',
            'timemodified']);
        $rooms = new backup_nested_element('rooms');
        $room = new backup_nested_element('room', ['id'], ['phase', 'groupid', 'userid', 'baseyjsstate', 'statevector',
            'snapshotcontent', 'snapshotseq', 'lastseq', 'headseq', 'rolemap', 'frozen', 'bytes', 'timeedited', 'timecreated',
            'timemodified']);
        $root->add_child($rooms);
        $rooms->add_child($room);
        $children = [
            'delta' => ['userid', 'seqnum', 'deltablob', 'iskeyframe', 'timecreated'],
            'client' => ['clientid', 'userid', 'relayed', 'timecreated'],
            'forensic' => ['userid', 'charsadded', 'charsdeleted', 'edits', 'pasteflags', 'adjacentuserid', 'timecreated'],
            'version' => ['userid', 'name', 'seqnum', 'timecreated'],
            'card' => ['userid', 'content', 'timecreated'],
            'feedback' => ['userid', 'criterion', 'comment', 'anchor', 'quote', 'timecreated', 'timemodified'],
            'receipt' => ['userid', 'sha256', 'seqnum', 'content', 'detail', 'timecreated'],
        ];
        $tables = ['forensic' => 'forensics', 'feedback' => 'feedback'];
        foreach ($children as $name => $fields) {
            $group = new backup_nested_element($name . 'list');
            $element = new backup_nested_element($name, ['id'], $fields);
            $room->add_child($group);
            $group->add_child($element);
            $element->set_source_table('collabspace_' . ($tables[$name] ?? $name . 's'), ['roomid' => backup::VAR_PARENTID], 'id');
            $element->annotate_ids('user', 'userid');
            if ($name === 'forensic') {
                $element->annotate_ids('user', 'adjacentuserid');
            }
        }
        $grades = new backup_nested_element('grades');
        $grade = new backup_nested_element('grade', ['id'], ['userid', 'grade', 'feedback', 'feedbackformat', 'grader',
            'timecreated', 'timemodified']);
        $root->add_child($grades);
        $grades->add_child($grade);

        $root->set_source_table('collabspace', ['id' => backup::VAR_ACTIVITYID]);
        // The template belongs to the activity, everything else to the learners.
        $condition = $userinfo ? '' : ' AND phase = 0';
        $room->set_source_sql(
            "SELECT * FROM {collabspace_rooms} WHERE collabspaceid = ?{$condition} ORDER BY id",
            [backup::VAR_PARENTID]
        );
        if ($userinfo) {
            $grade->set_source_table('collabspace_grades', ['collabspaceid' => backup::VAR_PARENTID], 'id');
        }
        $room->annotate_ids('group', 'groupid');
        $room->annotate_ids('user', 'userid');
        $grade->annotate_ids('user', 'userid');
        $grade->annotate_ids('user', 'grader');
        $root->annotate_files('mod_collabspace', 'intro', null);
        $room->annotate_files('mod_collabspace', 'media', 'id');
        return $this->prepare_activity_structure($root);
    }
}
