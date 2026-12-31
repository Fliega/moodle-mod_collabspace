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

namespace mod_collabspace;

use core_ai\aiactions\base;
use core_ai\aiactions\generate_text;
use core_ai\aiactions\responses\response_base;

/**
 * AI service with a fixed answer, for Moodle 4.5, where the providers are asked for in a static function.
 *
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_manager_405 extends \core_ai\manager {
    /**
     * Constructor.
     *
     * @param response_base $answer the answer
     */
    public function __construct(
        /** @var response_base The answer. */
        private readonly response_base $answer
    ) {
    }

    #[\Override]
    public static function get_providers_for_actions(array $actions, bool $enabledonly = false): array {
        return [generate_text::class => ['provider']];
    }

    #[\Override]
    public function process_action(base $action): response_base {
        return $this->answer;
    }
}
