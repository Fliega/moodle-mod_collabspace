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
 * One activity with its settings.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class space {
    /** @var string[] The three kinds of workspace. */
    public const MODES = ['doc', 'board', 'code'];

    /** @var int Phase in which everybody works alone. */
    public const ALONE = 1;

    /** @var int Phase in which the group works together. */
    public const TOGETHER = 2;

    /** @var array Values of settings that are missing in the stored JSON. */
    private const DEFAULTS = ['jigsaw' => 0, 'roles' => [], 'tutor' => 0, 'tutorhint' => '', 'voice' => 1, 'language' => 'python',
        'autosubmit' => 0];

    /** @var \stdClass Settings of the course of work. */
    public readonly \stdClass $config;

    /** @var \core\context\module Context of the activity. */
    public readonly \core\context\module $context;

    /**
     * Constructor.
     *
     * @param \stdClass $record row of the activity
     * @param \cm_info $cm course module
     */
    public function __construct(
        /** @var \stdClass Row of the activity. */
        public readonly \stdClass $record,
        /** @var \cm_info Course module. */
        public readonly \cm_info $cm
    ) {
        $this->context = \core\context\module::instance($cm->id);
        $this->config = self::decode_config($record->workflowconfig);
    }

    /**
     * Reads the stored settings and leaves only what is known.
     *
     * @param string|null $json the stored text
     * @return \stdClass
     */
    public static function decode_config(?string $json): \stdClass {
        $stored = json_decode((string)$json, true);
        $config = self::DEFAULTS;
        foreach (is_array($stored) ? $stored : [] as $key => $value) {
            if (!isset($config[$key])) {
                continue;
            }
            if ($key === 'roles') {
                $config[$key] = self::clean_roles(is_array($value) ? $value : []);
            } else if (is_int($config[$key])) {
                $config[$key] = (int)(bool)$value;
            } else {
                $config[$key] = \core_text::substr(
                    clean_param((string)(is_scalar($value) ? $value : ''), PARAM_RAW_TRIMMED),
                    0,
                    2000
                );
            }
        }
        return (object)$config;
    }

    /**
     * Names of roles: no empty ones, no doubles, at most eight.
     *
     * @param array $names the names
     * @return string[]
     */
    public static function clean_roles(array $names): array {
        $clean = [];
        foreach ($names as $name) {
            $name = \core_text::substr(trim(is_scalar($name) ? (string)$name : ''), 0, 60);
            if ($name !== '' && !in_array($name, $clean, true)) {
                $clean[] = $name;
            }
        }
        return array_slice($clean, 0, 8);
    }

    /**
     * The activity of a course module.
     *
     * @param int $cmid id of the course module
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        global $DB;
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'collabspace');
        return new self($DB->get_record('collabspace', ['id' => $cm->instance], '*', MUST_EXIST), $cm);
    }

    /**
     * The activity with an id.
     *
     * @param int $id id of the activity
     * @return self
     */
    public static function from_id(int $id): self {
        global $DB;
        $record = $DB->get_record('collabspace', ['id' => $id], '*', MUST_EXIST);
        [, $cm] = get_course_and_cm_from_instance($record, 'collabspace');
        return new self($record, $cm);
    }

    /**
     * The time, which tests can set.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Id of the activity.
     *
     * @return int
     */
    public function id(): int {
        return (int)$this->record->id;
    }

    /**
     * Current phase. Without a first phase it is always the group phase.
     *
     * @return int
     */
    public function phase(): int {
        if (!$this->config->jigsaw || (int)$this->record->phase === self::TOGETHER) {
            return self::TOGETHER;
        }
        return $this->record->phaseend && $this->record->phaseend <= self::now() ? self::TOGETHER : self::ALONE;
    }

    /**
     * True once nobody may change anything any more.
     *
     * @return bool
     */
    public function closed(): bool {
        return $this->record->timelock && $this->record->timelock <= self::now();
    }

    /**
     * Group mode of the activity.
     *
     * @return int
     */
    public function groupmode(): int {
        return (int)groups_get_activity_groupmode($this->cm);
    }

    /**
     * Groups that take part, by id. Groups that are not for participation are left out.
     *
     * @return \stdClass[]
     */
    public function groups(): array {
        if ($this->groupmode() === NOGROUPS) {
            return [];
        }
        $groups = groups_get_all_groups($this->record->course, 0, $this->cm->groupingid, 'g.*', false, true) ?: [];
        // Group 2 comes before group 10.
        \core_collator::asort_objects_by_property($groups, 'name', \core_collator::SORT_NATURAL);
        return $groups;
    }

    /**
     * People who can work in a workspace of a group, active enrolments only.
     *
     * @param int $groupid the group, 0 for everybody
     * @return \stdClass[] with the fields for a name and a picture
     */
    public function people(int $groupid): array {
        $fields = \core_user\fields::for_userpic()->get_sql('u', false, '', '', false)->selects;
        $people = get_enrolled_users(
            $this->context,
            'mod/collabspace:edit',
            $groupid,
            $fields,
            'u.lastname, u.firstname, u.id',
            0,
            0,
            true
        );
        $teachers = get_enrolled_users($this->context, 'mod/collabspace:facilitate', $groupid, 'u.id', '', 0, 0, true);
        return array_diff_key($people, $teachers);
    }

    /**
     * Address of a page of the activity.
     *
     * @param string $page name of the file
     * @param array $params further parameters
     * @return \core\url
     */
    public function url(string $page = 'view', array $params = []): \core\url {
        return new \core\url("/mod/collabspace/{$page}.php", ['id' => $this->cm->id] + $params);
    }

    /**
     * Name of the activity for a page.
     *
     * @return string not escaped
     */
    public function name(): string {
        return format_string($this->record->name, true, ['context' => $this->context, 'escape' => false]);
    }

    /**
     * Starts the group phase.
     */
    public function start_group_phase(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/collabspace/lib.php');
        $this->record->phase = self::TOGETHER;
        $DB->update_record('collabspace', ['id' => $this->id(), 'phase' => self::TOGETHER, 'timemodified' => self::now()]);
        // A teacher can start earlier than planned. Course page and calendar must not go on announcing the planned time.
        collabspace_refresh_events(0, $this->record, (int)$this->cm->id);
        rebuild_course_cache((int)$this->record->course, true);
    }

    /**
     * Stores changed settings.
     *
     * @param array $values settings by name
     */
    public function set_config(array $values): void {
        global $DB;
        foreach ($values as $key => $value) {
            $this->config->$key = $value;
        }
        $this->record->workflowconfig = json_encode($this->config);
        $DB->set_field('collabspace', 'workflowconfig', $this->record->workflowconfig, ['id' => $this->id()]);
    }
}
