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

namespace mod_collabspace\search;

use mod_collabspace\tests\workspace_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/search/tests/fixtures/testable_core_search.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\search\workspace::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\search\activity::class)]
/**
 * Tests of finding workspaces in the search.
 *
 * @covers     \mod_collabspace\search\workspace
 * @covers     \mod_collabspace\search\activity
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class search_test extends workspace_testcase {
    public function test_text_is_found_by_the_group_only(): void {
        set_config('enableglobalsearch', true);
        \testable_core_search::instance();
        $area = \core_search\manager::get_search_area('mod_collabspace-workspace');
        $this->assertInstanceOf(workspace::class, $area);
        $this->assertInstanceOf(activity::class, \core_search\manager::get_search_area('mod_collabspace-activity'));
        $room = $this->room($this->space(['name' => 'A & B']));
        $this->room($this->space(), 'cid');
        $this->write($room, $this->users['ann'], 'Enzyme kinetics');
        $rows = iterator_to_array($area->get_document_recordset());
        $this->assertCount(1, $rows);
        $document = $area->get_document(reset($rows));
        $this->assertStringContainsString('Enzyme kinetics', $document->get('content'));
        $this->assertSame('A & B: Group 0', $document->get('title'));
        $this->assertStringContainsString('room=' . $room->id(), $area->get_doc_url($document)->out(false));
        $granted = [\core_search\manager::ACCESS_DENIED, \core_search\manager::ACCESS_GRANTED];
        foreach (['ann' => 1, 'ben' => 1, 'cid' => 0, 'dan' => 0] as $user => $sees) {
            $this->setUser($this->users[$user]);
            $this->assertSame($granted[$sees], $area->check_access($room->id()), $user);
        }
        $this->assertSame(\core_search\manager::ACCESS_DELETED, $area->check_access(0));
    }
}
