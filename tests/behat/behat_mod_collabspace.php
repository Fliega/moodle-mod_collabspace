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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps for what happens to people while a workspace is open.
 *
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_collabspace extends behat_base {
    /**
     * Ends the session of a user, as after a long break.
     *
     * @When the session of :username ends for the workspace
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Takes somebody out of a group while the page is open.
     *
     * @When :username is taken out of the group :idnumber of the workspace
     * @param string $username
     * @param string $idnumber
     */
    public function is_taken_out_of_the_group(string $username, string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        groups_remove_member(
            $DB->get_field('groups', 'id', ['idnumber' => $idnumber], MUST_EXIST),
            $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST)
        );
    }

    /**
     * Replaces the program in the open file of the code lab.
     *
     * @When I replace the open program with :code
     * @param string $code
     */
    public function i_replace_the_open_program_with(string $code): void {
        $this->execute('behat_general::i_click_on', ['.cm-content', 'css_element']);
        $this->execute_script("window.getSelection().selectAllChildren(document.querySelector('.cm-content'));");
        $this->execute('behat_general::i_type', [$code]);
    }
}
