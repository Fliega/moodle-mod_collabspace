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

namespace mod_collabspace\output;

use mod_collabspace\local\access;
use mod_collabspace\local\grades;
use mod_collabspace\local\media;
use mod_collabspace\local\room;
use mod_collabspace\local\session;
use mod_collabspace\local\space;
use mod_collabspace\local\tutor;

/**
 * Everything the scripts of a workspace need to start.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class workspace implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param room $room the workspace
     * @param access $access rights of the current user
     * @param bool $embed true inside of another page
     * @param string $view edit or replay
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room,
        /** @var access Rights of the current user. */
        private readonly access $access,
        /** @var bool True inside of another page. */
        private readonly bool $embed = false,
        /** @var string Kind of the page, edit or replay. */
        private readonly string $view = 'edit'
    ) {
    }

    /**
     * Data for the template.
     *
     * @param \core\output\renderer_base $output not used
     * @return array
     */
    public function export_for_template(\core\output\renderer_base $output): array {
        return [
            'config' => json_encode($this->config(), JSON_HEX_TAG | JSON_HEX_AMP),
            'mode' => $this->room->space->record->editormode,
            'embed' => $this->embed,
            'name' => $this->room->name(),
            'result' => $this->embed ? null : grades::result($this->room->space, $this->access->userid),
        ];
    }

    /**
     * Texts of the scripts, so that they are there without another request.
     *
     * @return string[]
     */
    public static function texts(): array {
        $texts = [];
        foreach (get_string_manager()->load_component_strings('mod_collabspace', current_language()) as $key => $text) {
            if (str_starts_with($key, 'ui_')) {
                $texts[substr($key, 3)] = $text;
            }
        }
        return $texts;
    }

    /**
     * Address of the folder with the libraries, and their version.
     *
     * @return array
     */
    public static function library(): array {
        global $CFG;
        return ['lib' => $CFG->wwwroot . '/mod/collabspace/thirdparty/build/',
            'version' => (string)(get_config('mod_collabspace', 'version') ?: 1)];
    }

    /**
     * Values for the scripts.
     *
     * @return array
     */
    public function config(): array {
        global $USER;
        $space = $this->room->space;
        $room = $this->room;
        $session = new session($room, $this->access);
        $facilitates = $this->access->facilitates();
        $owner = $this->access->belongs_to($room) || $facilitates;
        $links = [];
        if ($owner) {
            foreach (['pdf', 'html'] as $format) {
                $links[$format] = $space->url('export', ['room' => $room->id(), 'format' => $format])->out(false);
            }
        }
        if ($this->access->can('replay') && $room->phase() !== room::TEMPLATE) {
            $links['replay'] = $space->url('replay', ['room' => $room->id()])->out(false);
        }
        $links['login'] = (new \core\url('/login/index.php'))->out(false);
        return self::library() + [
            'cmid' => (int)$space->cm->id,
            'contextid' => $space->context->id,
            'room' => $room->id(),
            'name' => $room->name(),
            'mode' => $space->record->editormode,
            'view' => $this->view,
            'embed' => $this->embed,
            'user' => (int)$USER->id,
            'template' => $room->phase() === room::TEMPLATE,
            'facilitates' => $facilitates,
            'grades' => $this->access->can('grade') && $room->phase() !== room::TEMPLATE,
            'spotlights' => $facilitates && $this->access->all_groups() && $room->phase() === space::TOGETHER,
            'starts' => $facilitates
                && has_capability('moodle/course:manageactivities', $space->context)
                && $space->phase() === space::ALONE,
            'owner' => $owner,
            'handin' => $room->phase() === space::TOGETHER,
            'assign' => (bool)$space->record->assigncmid,
            'jigsaw' => (bool)$space->config->jigsaw,
            'language' => $space->config->language,
            'rolenames' => $space->config->roles,
            'tutor' => $room->phase() !== room::TEMPLATE && tutor::available($space),
            'tutorready' => (bool)$space->config->tutor && class_exists(\core_ai\manager::class)
                && \core_ai\manager::get_user_policy_status((int)$USER->id),
            'python' => (bool)get_config('mod_collabspace', 'python'),
            'media' => media::base($room),
            'maxpicture' => media::MAXBYTES,
            'interval' => max(1, (int)get_config('mod_collabspace', 'interval')) * 1000,
            'rtc' => $this->rtc(),
            'info' => $session->info(),
            'people' => $session->others(0)['people'],
            'members' => $this->members($session),
            'owners' => $this->view === 'replay' ? array_map(null, array_keys($room->owners()), array_values($room->owners())) : [],
            'policy' => $space->config->tutor ? get_string('userpolicy', 'core_ai') : '',
            'feedback' => $this->feedback(),
            'criteria' => $this->access->can('grade') ? array_values(grades::criteria($space)) : [],
            'versions' => $this->versions(),
            'links' => $links,
            'lang' => str_replace('_', '-', current_language()),
            'texts' => self::texts(),
        ];
    }

    /**
     * People who belong to the workspace.
     *
     * @param session $session gives names and colours
     * @return array[]
     */
    private function members(session $session): array {
        if ($this->room->phase() !== space::TOGETHER || !$this->access->belongs_to($this->room) && !$this->access->facilitates()) {
            return [];
        }
        $ids = array_map('intval', array_keys($this->room->space->people($this->room->groupid())));
        // The colours of the people who have worked here already come first, so that everybody has the same one everywhere.
        $people = $session->people(array_merge($this->room->owners(), array_slice($ids, 0, 200)));
        return array_values(array_filter($people, fn($person) => in_array($person['id'], $ids, true)));
    }

    /**
     * Settings for direct connections between browsers.
     *
     * @return array|null null if they are switched off
     */
    private function rtc(): ?array {
        $config = get_config('mod_collabspace');
        if (empty($config->webrtc) || $this->room->phase() === room::TEMPLATE || $this->embed || $this->view !== 'edit') {
            return null;
        }
        $servers = [];
        $choice = $config->iceserver ?? 'none';
        if ($choice === 'own' && trim((string)$config->iceurl) !== '') {
            $server = ['urls' => array_map('trim', explode(',', $config->iceurl))];
            if ((string)$config->iceuser !== '') {
                $server += ['username' => $config->iceuser, 'credential' => (string)$config->icesecret];
            }
            $servers[] = $server;
        } else if (str_starts_with($choice, 'stun:')) {
            $servers[] = ['urls' => [$choice]];
        }
        return ['servers' => $servers, 'voice' => !empty($config->voice) && $this->room->space->config->voice];
    }

    /**
     * Comments of graders the person may read.
     *
     * @return array[]
     */
    private function feedback(): array {
        $rows = [];
        foreach (grades::feedback($this->room, $this->access) as $row) {
            $user = \core_user::get_user($row->userid);
            $rows[] = ['id' => (int)$row->id, 'own' => (int)$row->userid === $this->access->userid,
                'name' => $user
                    ? fullname($user)
                    : get_string('deleteduser', 'mod_collabspace'), 'criterion' => (string)$row->criterion,
                'text' => $row->comment, 'anchor' => json_decode($row->anchor), 'quote' => (string)$row->quote,
                'time' => (int)$row->timecreated];
        }
        return $rows;
    }

    /**
     * Named versions.
     *
     * @return array[]
     */
    private function versions(): array {
        global $DB;
        $rows = [];
        foreach ($DB->get_records('collabspace_versions', ['roomid' => $this->room->id()], 'seqnum DESC, id DESC') as $row) {
            $rows[] = ['id' => (int)$row->id, 'name' => $row->name, 'user' => (int)$row->userid, 'time' => (int)$row->timecreated,
                'seq' => (int)$row->seqnum];
        }
        return $rows;
    }
}
