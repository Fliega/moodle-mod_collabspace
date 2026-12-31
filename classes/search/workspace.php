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

namespace mod_collabspace\search;

use mod_collabspace\local\access;
use mod_collabspace\local\room;
use mod_collabspace\local\render;
use mod_collabspace\local\space;

/**
 * Text of the workspaces in the search of the site.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workspace extends \core_search\base_mod {
    #[\Override]
    public function get_document_recordset($modifiedfrom = 0, ?\core\context $context = null) {
        global $DB;
        [$join, $params] = $this->get_context_restriction_sql($context, 'collabspace', 'c');
        if ($join === null) {
            return null;
        }
        $sql = "SELECT r.*, c.course FROM {collabspace_rooms} r JOIN {collabspace} c ON c.id = r.collabspaceid {$join}
                 WHERE r.phase > 0 AND r.timeedited > 0 AND r.timeedited >= ? ORDER BY r.timeedited, r.id";
        return $DB->get_recordset_sql($sql, array_merge($params, [$modifiedfrom]));
    }

    #[\Override]
    public function get_document($record, $options = []) {
        try {
            $space = space::from_id((int)$record->collabspaceid);
        } catch (\dml_missing_record_exception | \moodle_exception $error) {
            debugging('Workspace ' . $record->id . ' was not indexed: ' . $error->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
        $room = new room($space, $record);
        $document = \core_search\document_factory::instance($record->id, $this->componentname, $this->areaname);
        $document->set('title', $space->name() . ': ' . $room->name());
        $document->set('content', (new render($room))->plain());
        $document->set('contextid', $space->context->id);
        $document->set('courseid', $record->course);
        $document->set('owneruserid', \core_search\manager::NO_OWNER_ID);
        $document->set('modified', $record->timeedited);
        return $document;
    }

    #[\Override]
    public function check_access($id) {
        global $DB, $USER;
        $record = $DB->get_record('collabspace_rooms', ['id' => $id]);
        if (!$record) {
            return \core_search\manager::ACCESS_DELETED;
        }
        try {
            $space = space::from_id((int)$record->collabspaceid);
        } catch (\dml_missing_record_exception $error) {
            return \core_search\manager::ACCESS_DELETED;
        }
        return $space->cm->uservisible && (new access($space, (int)$USER->id))->can_view(new room($space, $record))
            ? \core_search\manager::ACCESS_GRANTED : \core_search\manager::ACCESS_DENIED;
    }

    #[\Override]
    public function get_doc_url(\core_search\document $doc) {
        return new \core\url('/mod/collabspace/view.php', ['id' => $this->cmid($doc), 'room' => $doc->get('itemid')]);
    }

    #[\Override]
    public function get_context_url(\core_search\document $doc) {
        return new \core\url('/mod/collabspace/view.php', ['id' => $this->cmid($doc)]);
    }

    /**
     * Activity of a found text.
     *
     * @param \core_search\document $doc the text
     * @return int course module id
     */
    private function cmid(\core_search\document $doc): int {
        return (int)\core\context::instance_by_id($doc->get('contextid'))->instanceid;
    }
}
