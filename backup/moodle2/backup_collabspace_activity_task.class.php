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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/collabspace/backup/moodle2/backup_collabspace_stepslib.php');

/**
 * Backup of an activity.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_collabspace_activity_task extends backup_activity_task {
    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
        $this->add_step(new backup_collabspace_activity_structure_step('collabspace_structure', 'collabspace.xml'));
    }

    /**
     * Makes links to this activity independent of the site.
     *
     * @param string $content
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot . '/mod/collabspace/', '/');
        $content = preg_replace("/{$base}index\.php\?id=(\d+)/", '$@COLLABSPACEINDEX*$1@$', $content);
        return preg_replace("/{$base}view\.php\?id=(\d+)/", '$@COLLABSPACEVIEWBYID*$1@$', $content);
    }
}
