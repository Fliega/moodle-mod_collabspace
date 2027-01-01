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

declare(strict_types=1);

namespace mod_collabspace\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_collabspace\local\access;
use mod_collabspace\local\grades;
use mod_collabspace\local\render;
use mod_collabspace\local\room;
use mod_collabspace\local\space;

/**
 * Personal data of the activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables with a person for each row of a workspace. */
    private const PARTS = ['deltas', 'clients', 'forensics', 'versions', 'cards', 'feedback', 'receipts'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'rooms' => ['userid', 'rolemap'],
            'deltas' => ['userid', 'deltablob', 'timecreated'],
            'clients' => ['clientid', 'userid', 'timecreated'],
            'forensics' => ['userid', 'charsadded', 'charsdeleted', 'pasteflags', 'adjacentuserid', 'timecreated'],
            'versions' => ['userid', 'name', 'timecreated'],
            'cards' => ['userid', 'content', 'timecreated'],
            'feedback' => ['userid', 'comment', 'quote', 'timecreated', 'timemodified'],
            'grades' => ['userid', 'grade', 'feedback', 'grader', 'timecreated', 'timemodified'],
            'receipts' => ['userid', 'content', 'detail', 'timecreated'],
        ];
        $shared = ['userid', 'timecreated', 'timemodified'];
        foreach ($tables as $table => $fields) {
            $texts = [];
            foreach ($fields as $field) {
                $texts[$field] = 'privacy:metadata:' . (in_array($field, $shared, true) ? $field : "collabspace_{$table}:{$field}");
            }
            $collection->add_database_table('collabspace_' . $table, $texts, 'privacy:metadata:collabspace_' . $table);
        }
        foreach (['core_files', 'core_grading', 'core_message', 'core_ai'] as $subsystem) {
            $collection->add_subsystem_link($subsystem, [], 'privacy:metadata:' . $subsystem);
        }
        $collection->add_plugintype_link('mod', [], 'privacy:metadata:mod_assign');
        $collection->add_external_location_link('peers', [
            'address' => 'privacy:metadata:peers:address',
            'content' => 'privacy:metadata:peers:content',
        ], 'privacy:metadata:peers');
        $collection->add_external_location_link('stun', ['address' => 'privacy:metadata:stun:address'], 'privacy:metadata:stun');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $from = "SELECT ctx.id FROM {context} ctx JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'collabspace' ";
        $params = ['level' => CONTEXT_MODULE, 'userid' => $userid];
        foreach (self::PARTS as $table) {
            $list->add_from_sql($from . "JOIN {collabspace_rooms} r ON r.collabspaceid = cm.instance
                JOIN {collabspace_{$table}} t ON t.roomid = r.id WHERE t.userid = :userid", $params);
        }
        $list->add_from_sql(
            $from . "JOIN {collabspace_rooms} r ON r.collabspaceid = cm.instance WHERE r.userid = :userid",
            $params
        );
        $list->add_from_sql($from . "JOIN {collabspace_grades} g ON g.collabspaceid = cm.instance
            WHERE g.userid = :userid OR g.grader = :grader", $params + ['grader' => $userid]);
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \core\context\module) {
            return;
        }
        $from = "FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module AND m.name = 'collabspace' ";
        $where = ' WHERE cm.id = :cmid';
        $params = ['cmid' => $context->instanceid];
        foreach (self::PARTS as $table) {
            $userlist->add_from_sql('userid', "SELECT t.userid {$from} JOIN {collabspace_rooms} r ON r.collabspaceid = cm.instance
                JOIN {collabspace_{$table}} t ON t.roomid = r.id {$where} AND t.userid > 0", $params);
        }
        $rooms = "SELECT r.userid {$from} JOIN {collabspace_rooms} r ON r.collabspaceid = cm.instance {$where} AND r.userid > 0";
        $userlist->add_from_sql('userid', $rooms, $params);
        foreach (['userid', 'grader'] as $field) {
            $userlist->add_from_sql($field, "SELECT g.{$field} {$from} JOIN {collabspace_grades} g ON g.collabspaceid = cm.instance
                {$where} AND g.{$field} > 0", $params);
        }
    }

    /**
     * Activity of a context.
     *
     * @param \core\context $context the context
     * @return space|null
     */
    private static function space(\core\context $context): ?space {
        $cm = $context instanceof \core\context\module ? get_coursemodule_from_id('collabspace', $context->instanceid) : null;
        return $cm ? space::from_cmid((int)$cm->id) : null;
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $space = self::space($context);
            if (!$space) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            $writer = writer::with_context($context);
            $writer->export_data([], (object)array_merge((array)$data, self::export_grade($space, (int)$user->id)));
            helper::export_context_files($context, $user);
            self::export_rooms($space, (int)$user->id);
        }
    }

    /**
     * Grade of a person.
     *
     * @param space $space the activity
     * @param int $userid the person
     * @return array
     */
    private static function export_grade(space $space, int $userid): array {
        $row = grades::row($space, $userid);
        if (!$row) {
            return [];
        }
        \core_grading\privacy\provider::export_item_data($space->context, (int)$row->id, []);
        return ['grade' => $row->grade, 'feedback' => format_text((string)$row->feedback, $row->feedbackformat),
            'timemodified' => transform::datetime($row->timemodified)];
    }

    /**
     * Exports the workspaces in which a person has worked.
     *
     * @param space $space the activity
     * @param int $userid the person
     */
    private static function export_rooms(space $space, int $userid): void {
        global $DB;
        $access = new access($space, $userid);
        foreach ($DB->get_records('collabspace_rooms', ['collabspaceid' => $space->id()], 'id') as $record) {
            $data = [];
            foreach (self::PARTS as $table) {
                $rows = $DB->get_records('collabspace_' . $table, ['roomid' => $record->id, 'userid' => $userid], 'id');
                foreach ($rows as $row) {
                    $row->timecreated = transform::datetime($row->timecreated);
                    unset($row->id, $row->roomid, $row->userid, $row->adjacentuserid, $row->content, $row->detail);
                    $data[$table][] = $row;
                }
            }
            $own = (int)$record->userid === $userid;
            if (!$data && !$own) {
                continue;
            }
            $room = new room($space, $record);
            foreach ($own || $access->belongs_to($room) ? $room->roles() : [] as $role => $people) {
                if (in_array($userid, $people, true)) {
                    $data['roles'][] = $role;
                }
            }
            $path = [get_string('workspace', 'mod_collabspace') . ' ' . $room->name() . ' (' . $record->id . ')'];
            $writer = writer::with_context($space->context);
            $writer->export_data($path, (object)$data);
            if (isset($data['clients']) || $own) {
                $writer->export_custom_file($path, 'workspace.html', (new render($room))->html());
                $writer->export_area_files($path, 'mod_collabspace', 'media', $record->id);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\core\context $context) {
        global $CFG;
        require_once($CFG->dirroot . '/mod/collabspace/lib.php');
        $space = self::space($context);
        if ($space) {
            collabspace_delete_work($space->id());
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            $space = self::space($context);
            if ($space) {
                self::delete_people($space, [(int)$contextlist->get_user()->id]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        $space = self::space($userlist->get_context());
        if ($space) {
            self::delete_people($space, array_map('intval', $userlist->get_userids()));
        }
    }

    /**
     * Removes people from an activity. Common work stays, because it belongs to the others as well, but nobody can see any more who
     * has written it.
     *
     * @param space $space the activity
     * @param int[] $userids the people
     */
    private static function delete_people(space $space, array $userids): void {
        global $DB;
        foreach ($userids as $userid) {
            grades::delete_fillings($space->id(), $space->context, $userid);
            $DB->delete_records('collabspace_grades', ['collabspaceid' => $space->id(), 'userid' => $userid]);
            $DB->set_field('collabspace_grades', 'grader', 0, ['collabspaceid' => $space->id(), 'grader' => $userid]);
            foreach ($DB->get_records('collabspace_rooms', ['collabspaceid' => $space->id()]) as $record) {
                $room = new room($space, $record);
                if ($room->userid() === $userid) {
                    $room->delete();
                    continue;
                }
                $key = ['roomid' => $record->id, 'userid' => $userid];
                $DB->delete_records('collabspace_forensics', $key);
                foreach (['deltas', 'clients', 'versions', 'cards', 'feedback', 'receipts'] as $table) {
                    $DB->set_field('collabspace_' . $table, 'userid', 0, $key);
                }
                $DB->set_field(
                    'collabspace_forensics',
                    'adjacentuserid',
                    0,
                    ['roomid' => $record->id, 'adjacentuserid' => $userid]
                );
                self::forget_in_lists($room, $userid);
            }
        }
    }

    /**
     * Removes a person from the lists of roles and shares.
     *
     * @param room $room the workspace
     * @param int $userid the person
     */
    private static function forget_in_lists(room $room, int $userid): void {
        global $DB;
        $roles = json_decode((string)$room->record->rolemap, true) ?: [];
        if (in_array($userid, array_merge([], ...array_values($roles)), true)) {
            // A role without an entry goes to another member. An empty entry would close the section for everybody.
            $roles = array_filter($roles, fn($people) => $people !== [$userid]);
            $roles = array_map(fn($people) => array_values(array_diff($people, [$userid])), $roles);
            $room->update(['rolemap' => json_encode($roles)]);
        }
        foreach ($DB->get_records('collabspace_receipts', ['roomid' => $room->id()], '', 'id, detail') as $receipt) {
            $detail = json_decode((string)$receipt->detail, true) ?: [];
            if (isset($detail[$userid])) {
                unset($detail[$userid]);
                $DB->set_field('collabspace_receipts', 'detail', json_encode((object)$detail), ['id' => $receipt->id]);
            }
        }
    }
}
