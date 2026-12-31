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

namespace mod_collabspace;

/**
 * Dates shown on the course page and at the top of the activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dates extends \core\activity_dates {
    /**
     * Dates of the activity.
     *
     * @return array[]
     */
    protected function get_dates(): array {
        $now = local\space::now();
        $dates = [];
        foreach (['phaseend', 'timelock'] as $field) {
            $time = (int)($this->cm->customdata[$field] ?? 0);
            if ($time) {
                $dates[] = ['dataid' => $field, 'label' => get_string(
                    "date_{$field}" . ($time > $now ? '' : '_past'),
                    'mod_collabspace'
                ),
                    'timestamp' => $time];
            }
        }
        return $dates;
    }
}
