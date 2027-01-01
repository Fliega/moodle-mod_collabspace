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

/**
 * Actions of people in a workspace, besides changes of its content.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class actions {
    /** @var int Named versions of one workspace. */
    private const MAXVERSIONS = 100;

    /**
     * Constructor.
     *
     * @param room $room the workspace, which the person may see
     * @param access $access rights of the person
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room,
        /** @var access Rights of the person. */
        private readonly access $access
    ) {
    }

    /**
     * Does something, if the person may.
     *
     * @param string $action name of the action
     * @param string $text role or name
     * @param int $number user, version, or 1 for on
     */
    public function run(string $action, string $text, int $number): void {
        $allowed = match ($action) {
            'role', 'reopen', 'spotlight' => $this->access->facilitates(),
            'version' => $this->access->can_edit($this->room),
            'unversion', 'mention' => $this->access->can_edit($this->room),
            'groupphase' => $this->access->edits_template(),
            default => throw new \invalid_parameter_exception('Unknown action'),
        };
        if (!$allowed) {
            throw new \moodle_exception('nopermissiontodo', 'mod_collabspace');
        }
        $this->$action($text, $number);
    }

    /**
     * Gives somebody a role or takes it away.
     *
     * @param string $text the role
     * @param int $number the user
     */
    private function role(string $text, int $number): void {
        $lock = room::lock('room' . $this->room->id());
        try {
            $this->room->record = room::load($this->room->space, $this->room->id())->record;
            $roles = $this->room->roles();
            if (!isset($roles[$text]) || !isset($this->room->space->people($this->room->groupid())[$number])) {
                throw new \invalid_parameter_exception('Unknown role or person');
            }
            if (in_array($number, $roles[$text], true)) {
                if (count(array_filter($roles, fn($people) => in_array($number, $people, true))) === 1) {
                    throw new \moodle_exception('lastrole', 'mod_collabspace');
                }
                $roles[$text] = array_values(array_diff($roles[$text], [$number]));
            } else {
                $roles[$text][] = $number;
            }
            $this->room->update(['rolemap' => json_encode($roles)]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Gives the present state a name.
     *
     * @param string $text the name
     * @param int $number not used
     */
    private function version(string $text, int $number): void {
        global $DB;
        $name = \core_text::substr(trim(fix_utf8($text)), 0, 100);
        $key = ['roomid' => $this->room->id(), 'userid' => $this->access->userid, 'seqnum' => $this->room->record->headseq];
        if ($name !== '' && in_array($name, $DB->get_fieldset('collabspace_versions', 'name', $key), true)) {
            // The browser asks again if the first answer was lost on the way.
            return;
        }
        if ($name === '' || $DB->count_records('collabspace_versions', ['roomid' => $this->room->id()]) >= self::MAXVERSIONS) {
            throw new \moodle_exception('versionrefused', 'mod_collabspace', '', self::MAXVERSIONS);
        }
        $DB->insert_record('collabspace_versions', ['roomid' => $this->room->id(), 'userid' => $this->access->userid,
            'name' => $name,
            'seqnum' => $this->room->record->headseq, 'timecreated' => space::now()]);
    }

    /**
     * Deletes a named version. Students delete only their own.
     *
     * @param string $text not used
     * @param int $number the version
     */
    private function unversion(string $text, int $number): void {
        global $DB;
        $key = ['id' => $number, 'roomid' => $this->room->id()] + (
            $this->access->facilitates() ? [] : ['userid' => $this->access->userid]
        );
        $DB->delete_records('collabspace_versions', $key);
    }

    /**
     * Opens handed in work again.
     *
     * @param string $text not used
     * @param int $number not used
     */
    private function reopen(string $text, int $number): void {
        submission::reopen($this->room);
    }

    /**
     * Shows a workspace on the screens of everybody, or ends that.
     *
     * @param string $text not used
     * @param int $number 1 to show
     */
    private function spotlight(string $text, int $number): void {
        global $DB;
        if ($this->room->phase() === room::TEMPLATE || !$this->access->all_groups()) {
            throw new \moodle_exception('nopermissiontodo', 'mod_collabspace');
        }
        $id = $number ? $this->room->id() : 0;
        $DB->set_field('collabspace', 'spotlightroomid', $id, ['id' => $this->room->space->id()]);
        $this->room->space->record->spotlightroomid = $id;
    }

    /**
     * Starts the group phase now.
     *
     * @param string $text not used
     * @param int $number not used
     */
    private function groupphase(string $text, int $number): void {
        $this->room->space->start_group_phase();
    }

    /**
     * Tells somebody that the name was mentioned, at most once in ten minutes.
     *
     * @param string $text not used
     * @param int $number the person
     */
    private function mention(string $text, int $number): void {
        $space = $this->room->space;
        if ($this->room->phase() !== space::TOGETHER || !isset($space->people($this->room->groupid())[$number])) {
            throw new \invalid_parameter_exception('Unknown person');
        }
        $cache = \cache::make('mod_collabspace', 'mentions');
        $key = "{$this->room->id()}_{$this->access->userid}_{$number}";
        if ($number === $this->access->userid || $cache->get($key) > space::now() - 600) {
            return;
        }
        $cache->set($key, space::now());
        $from = \core_user::get_user($this->access->userid);
        $to = \core_user::get_user($number);
        $url = $space->url('view', ['room' => $this->room->id()]);
        $values = ['name' => fullname($from), 'activity' => $space->name()];
        $message = new \core\message\message();
        $message->component = 'mod_collabspace';
        $message->name = 'mention';
        $message->userfrom = $from;
        $message->userto = $to;
        $message->courseid = $space->record->course;
        $message->subject = get_string('mention_subject', 'mod_collabspace', $values);
        $message->fullmessage = get_string('mention_text', 'mod_collabspace', $values) . "\n\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '<p>' . s(get_string('mention_text', 'mod_collabspace', $values)) . '</p><p><a href="'
            . $url->out() . '">'
            . s($space->name()) . '</a></p>';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $space->name();
        message_send($message);
    }
}
