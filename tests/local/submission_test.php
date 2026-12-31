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

use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\submission::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\task\deliver_work::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\pdf::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\task\run_schedule::class)]
/**
 * Tests of handing in and passing on to an assignment.
 *
 * @covers     \mod_collabspace\local\submission
 * @covers     \mod_collabspace\task\deliver_work
 * @covers     \mod_collabspace\local\pdf
 * @covers     \mod_collabspace\task\run_schedule
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission_test extends workspace_testcase {
    /**
     * Assignment that takes a file and a text.
     *
     * @param array $values other settings
     * @return \stdClass
     */
    private function assign(array $values = []): \stdClass {
        return $this->getDataGenerator()->create_module('assign', $values + ['course' => $this->course->id,
            'assignsubmission_file_enabled' => 1, 'assignsubmission_file_maxfiles' => 2,
            'assignsubmission_file_maxsizebytes' => 5000000, 'assignsubmission_onlinetext_enabled' => 1]);
    }

    /**
     * What a person has handed in to an assignment.
     *
     * @param \stdClass $assign the assignment
     * @param string $user key of the person
     * @return array names of the files and the text
     */
    private function submitted(\stdClass $assign, string $user): array {
        global $DB;
        $key = ['assignment' => $assign->id, 'userid' => $this->users[$user]->id];
        $id = (int)$DB->get_field('assign_submission', 'id', $key);
        $files = get_file_storage()->get_area_files(
            \core\context\module::instance($assign->cmid)->id,
            'assignsubmission_file',
            'submission_files',
            $id ?: -1,
            'filename',
            false
        );
        $text = $DB->get_field('assignsubmission_onlinetext', 'onlinetext', ['submission' => $id]);
        return [array_values(array_map(fn($file) => $file->get_filename(), $files)), $text];
    }

    public function test_receipt_freezes_the_work(): void {
        global $DB;
        $room = $this->room($this->space());
        $this->assertNull(submission::hand_in($room, (int)$this->users['ann']->id), 'Nothing written yet');
        $this->write($room, $this->users['ann'], 'Final text');
        $events = $this->redirectEvents();
        $receipt = submission::hand_in($room, (int)$this->users['ann']->id);
        $names = array_map(fn($event) => $event->eventname, $events->get_events());
        $this->assertContains('\mod_collabspace\event\workspace_handed_in', $names);
        $this->assertSame(hash('sha256', $receipt->content), $receipt->sha256);
        $this->assertTrue(submission::is_intact($receipt));
        $this->assertFalse((new access($room->space, (int)$this->users['ben']->id))->can_edit($room));
        $this->assertNull(submission::hand_in($room, (int)$this->users['ben']->id), 'Only once');

        submission::reopen($room);
        $this->write($room, $this->users['ben'], 'One more');
        // The receipt keeps the state of the first time.
        $stored = $DB->get_record('collabspace_receipts', ['id' => $receipt->id]);
        $this->assertTrue(submission::is_intact($stored));
        $this->assertStringNotContainsString('One more', $stored->content);
        $stored->content .= ' ';
        $this->assertFalse(submission::is_intact($stored));
    }

    public function test_every_member_gets_the_file(): void {
        global $DB;
        $assign = $this->assign();
        $room = $this->room($this->space(['assigncmid' => $assign->cmid]));
        $this->write($room, $this->users['ann'], 'Our report');

        // Ben has written something into the assignment before. It must survive.
        $this->setUser($this->users['ben']);
        $instance = new \assign(\core\context\module::instance($assign->cmid), null, null);
        $notices = [];
        $instance->save_submission((object)['userid' => $this->users['ben']->id,
            'files_filemanager' => file_get_unused_draft_itemid(),
            'onlinetext_editor' => ['text' => 'My own words', 'format' => FORMAT_HTML,
            'itemid' => file_get_unused_draft_itemid()]], $notices);

        $receipt = submission::hand_in($room, (int)$this->users['ann']->id);
        $this->expectOutputRegex('/Passed on/');
        $this->runAdhocTasks();
        [$files, $text] = $this->submitted($assign, 'ann');
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.pdf', $files[0]);
        $this->assertSame($receipt->sha256, $text);
        [$files, $text] = $this->submitted($assign, 'ben');
        $this->assertCount(1, $files);
        $this->assertSame('My own words', $text);
        $this->assertSame([[], false], $this->submitted($assign, 'cid'));

        $stored = $DB->get_record('collabspace_receipts', ['id' => $receipt->id]);
        $this->assertSame(get_string('delivery_done', 'mod_collabspace', 2), submission::delivery_text($stored));
    }

    public function test_closed_assignment_is_reported(): void {
        global $DB;
        $assign = $this->assign(['cutoffdate' => time() - HOURSECS, 'duedate' => time() - DAYSECS]);
        $room = $this->room($this->space(['assigncmid' => $assign->cmid]));
        $this->write($room, $this->users['ann'], 'Too late');
        $receipt = submission::hand_in($room, (int)$this->users['ann']->id);
        $this->expectOutputRegex('/' . preg_quote(get_string('assignclosed', 'mod_collabspace'), '/') . '/');
        $this->runAdhocTasks();
        $this->assertSame([[], false], $this->submitted($assign, 'ann'));
        $stored = $DB->get_record('collabspace_receipts', ['id' => $receipt->id]);
        $this->assertStringContainsString(get_string('assignclosed', 'mod_collabspace'), submission::delivery_text($stored));
    }

    public function test_hidden_or_deleted_assignment_is_reported(): void {
        $assign = $this->assign(['visible' => 0]);
        $room = $this->room($this->space(['assigncmid' => $assign->cmid]));
        $this->write($room, $this->users['ann'], 'Text');
        $receipt = submission::hand_in($room, (int)$this->users['ann']->id);
        $this->setUser($this->users['ann']);
        $want = [get_string('assignunavailable', 'mod_collabspace')];
        $this->assertSame($want, submission::deliver($receipt, (int)$this->users['ann']->id));
        $this->delete_activity((int)$assign->cmid);
        $this->assertSame($want, submission::deliver($receipt, (int)$this->users['ann']->id));
    }

    public function test_closing_time_hands_in(): void {
        global $DB;
        $space = $this->space(['autosubmit' => 1, 'timelock' => time() + 100]);
        $this->write($this->room($space), $this->users['ann'], 'Before the end');
        $this->room($space, 'cid');
        $DB->set_field('collabspace', 'timelock', time() - 1, ['id' => $space->id()]);
        $this->expectOutputRegex('/was handed in/');
        (new \mod_collabspace\task\run_schedule())->execute();
        // Only the group that has written something.
        $this->assertSame(1, $DB->count_records('collabspace_receipts'));
        $this->assertTrue((bool)$this->room($space)->record->frozen);
    }

    /**
     * A PDF of each kind of work.
     *
     * @dataProvider modes
     * @param string $mode kind of work
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes')]
    public function test_pdf(string $mode): void {
        $room = $this->room($this->space(['editormode' => $mode, 'name' => 'A & B']));
        $this->write($room, $this->users['ann'], 'Grüße <b>p<0.05</b> 日本');
        $receipt = submission::hand_in($room, (int)$this->users['ann']->id);
        $bytes = (new pdf($room))->create($receipt);
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertGreaterThan(5000, strlen($bytes));
    }

    /**
     * A receipt from a changed backup must not make the server load files or addresses.
     *
     * @dataProvider contents
     * @param string $mode kind of work
     * @param string $content stored work
     * @param bool $good true if this plugin can have written it
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('contents')]
    public function test_foreign_receipts_are_not_drawn(string $mode, string $content, bool $good): void {
        $room = $this->room($this->space(['editormode' => $mode]));
        $check = new \ReflectionMethod(pdf::class, 'is_own');
        $this->assertSame($good, $check->invoke(new pdf($room), $content));
        $receipt = (object)['content' => $content, 'sha256' => hash('sha256', $content), 'detail' => '{}', 'timecreated' => 1];
        $this->assertStringStartsWith('%PDF-', (new pdf($room))->create($receipt));
    }

    /**
     * Stored works.
     *
     * @return array[]
     */
    public static function contents(): array {
        $picture = 'https://old.example/pluginfile.php/7/mod_collabspace/media/3/' . sha1('a') . '.png';
        return [
            'text' => ['doc', '<h2>A &amp; B</h2><p style="text-align: center">It&#039;s <strong>p&lt;0.05</strong></p>', true],
            'picture of the old site' => ['doc', '<img src="' . $picture . '" alt="It&#039;s src or url(x)">', true],
            'link' => ['doc', '<p><a href="https://example.org/?a=1&amp;b=../2" rel="noopener nofollow">x</a></p>', true],
            'table' => ['doc', '<table class="table table-bordered" border="1" cellpadding="4"><tr><td colspan="2"></td></tr></table>',
                true],
            'drawing' => ['board', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9" class="csp-svg"><g opacity="1">'
                . '<image width="5" height="5" href="' . $picture . '"/></g></svg>', true],
            'foreign address' => ['doc', '<img src="http://localhost/x.png" alt="">', false],
            'file of the server' => ['doc', '<img src="/etc/passwd" alt="">', false],
            'without quotes' => ['doc', '<img src=/etc/passwd>', false],
            'two addresses' => ['doc', '<img src="' . $picture . '" src="/etc/passwd">', false],
            'attached file' => ['doc', '<a href="*/etc/passwd">x</a>', false],
            'style sheet' => ['doc', '<link rel="stylesheet" href="http://localhost/x.css">', false],
            'style' => ['doc', '<p style="background: url(/etc/passwd)">x</p>', false],
            'unfinished tag' => ['doc', '<p>x</p><img src="/etc/passwd"', false],
            'picture in a drawing' => ['board', '<svg viewBox="0 0 9 9"><image xlink:href="/etc/passwd"/></svg>', false],
        ];
    }

    /**
     * Kinds of work.
     *
     * @return array[]
     */
    public static function modes(): array {
        return ['doc' => ['doc'], 'board' => ['board'], 'code' => ['code']];
    }
}
