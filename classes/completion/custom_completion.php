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

namespace mod_collabspace\completion;

/**
 * Completion by amount of own work.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends \core_completion\activity_custom_completion {
    /**
     * State of a rule.
     *
     * @param string $rule name of the rule
     * @return int
     */
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        $need = (int)$this->cm->customdata['customcompletionrules']['completionedits'];
        $added = \mod_collabspace\local\completion::added((int)$this->cm->instance, $this->userid);
        return $added >= $need ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Names of the rules.
     *
     * @return string[]
     */
    public static function get_defined_custom_rules(): array {
        return ['completionedits'];
    }

    /**
     * Texts for people.
     *
     * @return string[]
     */
    public function get_custom_rule_descriptions(): array {
        $need = $this->cm->customdata['customcompletionrules']['completionedits'] ?? 0;
        return ['completionedits' => get_string('completiondetail_edits', 'mod_collabspace', $need)];
    }

    /**
     * Order of all conditions.
     *
     * @return string[]
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionedits', 'completionusegrade', 'completionpassgrade'];
    }
}
