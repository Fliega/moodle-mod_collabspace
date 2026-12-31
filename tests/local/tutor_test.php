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

use core_ai\aiactions\generate_text;
use core_ai\aiactions\responses\response_generate_text;
use core_ai\manager;
use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\tutor::class)]
/**
 * Tests of the questions of the tutor.
 *
 * @covers     \mod_collabspace\local\tutor
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tutor_test extends workspace_testcase {
    /**
     * Replaces the AI service by one that always gives the same answer.
     *
     * @param string $answer the answer, empty for a failure
     */
    private function answer(string $answer): void {
        // Moodle 5 has one text more: errorcode, error and errormessage.
        $response = $answer !== '' ? new response_generate_text(true) : new response_generate_text(false, 500, 'Down', 'Down');
        if ($answer !== '') {
            $response->set_response_data(['generatedcontent' => $answer]);
        }
        \core\di::set(manager::class, $this->manager($response));
    }

    /**
     * AI service with a fixed answer. Moodle 4.5 asks for the providers in a static function, later versions in an object.
     *
     * @param response_generate_text $response the answer
     * @return manager
     */
    private function manager(response_generate_text $response): manager {
        if ((new \ReflectionMethod(manager::class, 'get_providers_for_actions'))->isStatic()) {
            require_once(__DIR__ . '/../fixtures/ai_manager_405.php');
            return new \mod_collabspace\ai_manager_405($response);
        }
        $manager = $this->getMockBuilder(manager::class)->disableOriginalConstructor()
            ->onlyMethods(['get_providers_for_actions', 'process_action'])->getMock();
        $manager->method('get_providers_for_actions')->willReturn([generate_text::class => ['provider']]);
        $manager->method('process_action')->willReturn($response);
        return $manager;
    }

    public function test_question_is_kept_for_the_group(): void {
        set_config('tutorlimit', 2, 'mod_collabspace');
        $room = $this->room($this->space(['tutor' => 1]));
        $ann = (int)$this->users['ann']->id;
        $this->setUser($this->users['ann']);
        $this->answer('What would change with a larger sample?');
        manager::user_policy_accepted($ann, $room->space->context->id);
        $card = tutor::ask($room, $ann);
        $cards = (new session($room, new access($room->space, (int)$this->users['ben']->id)))->cards(0);
        $this->assertSame([$card->content], array_column($cards, 'content'));
        tutor::ask($room, $ann);
        $this->expectExceptionMessage(get_string('tutorlimitreached', 'mod_collabspace', 2));
        tutor::ask($room, $ann);
    }

    public function test_failure_does_not_count(): void {
        global $DB;
        set_config('tutorlimit', 1, 'mod_collabspace');
        $room = $this->room($this->space(['tutor' => 1]));
        $this->answer('');
        $this->setUser($this->users['ann']);
        manager::user_policy_accepted((int)$this->users['ann']->id, $room->space->context->id);
        try {
            tutor::ask($room, (int)$this->users['ann']->id);
            $this->fail('No error');
        } catch (\moodle_exception $e) {
            $this->assertSame('tutorfailed', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('collabspace_cards'));
    }

    public function test_policy_and_switch(): void {
        $this->answer('Question?');
        $this->assertFalse(tutor::available($this->space(['tutor' => 0])));
        $room = $this->room($this->space(['tutor' => 1]));
        $this->setUser($this->users['ann']);
        $this->expectExceptionMessage(get_string('tutorpolicy', 'mod_collabspace'));
        tutor::ask($room, (int)$this->users['ann']->id);
    }

    public function test_prompt_holds_the_task_and_the_work_but_no_names(): void {
        $room = $this->room($this->space(['tutor' => 1, 'intro' => 'Compare two studies', 'tutorhint' => 'Ask for sources']));
        $this->write($room, $this->users['ann'], 'Study A is better.');
        $prompt = tutor::prompt($room);
        foreach (['Compare two studies', 'Ask for sources', 'Study A is better.'] as $part) {
            $this->assertStringContainsString($part, $prompt);
        }
        $this->assertStringNotContainsString('Lee', $prompt);
    }
}
