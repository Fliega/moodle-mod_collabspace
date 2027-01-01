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

/**
 * Callbacks of CollabSpace.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_collabspace\local\access;
use mod_collabspace\local\grades;
use mod_collabspace\local\media;
use mod_collabspace\local\presets;
use mod_collabspace\local\room;
use mod_collabspace\local\space;

/**
 * What the activity supports.
 *
 * @param string $feature name of the feature
 * @return bool|string|null null if it is unknown
 */
function collabspace_supports(string $feature): bool|string|null {
    return match ($feature) {
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES, FEATURE_GRADE_HAS_GRADE, FEATURE_ADVANCED_GRADING => true,
        FEATURE_GRADE_OUTCOMES => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_COLLABORATION,
        default => null,
    };
}

/**
 * Areas with advanced grading.
 *
 * @return string[]
 */
function collabspace_grading_areas_list(): array {
    return ['workspace' => get_string('gradingarea', 'mod_collabspace')];
}

/**
 * Settings of the form in the shape of the table.
 *
 * @param \stdClass $data what the form has sent
 * @return \stdClass
 */
function collabspace_prepare(\stdClass $data): \stdClass {
    if (!in_array($data->editormode ?? '', space::MODES, true)) {
        $data->editormode = 'doc';
    }
    if (!isset($data->workflowconfig)) {
        $config = [];
        foreach (['jigsaw', 'tutor', 'tutorhint', 'voice', 'language', 'autosubmit'] as $name) {
            if (isset($data->$name)) {
                $config[$name] = $data->$name;
            }
        }
        $config['roles'] = preg_split('/\R/u', (string)($data->roles ?? ''));
        $data->workflowconfig = json_encode(space::decode_config(json_encode($config)));
    }
    foreach (['phaseend', 'timelock', 'assigncmid', 'completionedits', 'grade'] as $name) {
        $data->$name = (int)($data->$name ?? 0);
    }
    $data->timemodified = space::now();
    return $data;
}

/**
 * Adds an activity.
 *
 * @param \stdClass $data settings
 * @param \mod_collabspace_mod_form|null $mform the form
 * @return int id
 */
function collabspace_add_instance(\stdClass $data, $mform = null): int {
    global $DB;
    $data = collabspace_prepare($data);
    $config = space::decode_config($data->workflowconfig);
    $preset = (string)($data->{'preset_' . $data->editormode} ?? 'blank');
    $preset = in_array($preset, presets::NAMES[$data->editormode], true) ? $preset : 'blank';
    if ($data->editormode === 'doc' && !$config->roles) {
        $config->roles = presets::roles($preset);
        $data->workflowconfig = json_encode($config);
    }
    $data->phase = $config->jigsaw ? space::ALONE : space::TOGETHER;
    $data->templateyjs = presets::build($data->editormode, $preset, $config);
    $data->timecreated = $data->timemodified;
    $data->id = $DB->insert_record('collabspace', $data);
    collabspace_grade_item_update($data);
    collabspace_refresh_events(0, $data, $data->coursemodule ?? null);
    return $data->id;
}

/**
 * Changes an activity.
 *
 * @param \stdClass $data settings
 * @param \mod_collabspace_mod_form|null $mform the form
 * @return bool
 */
function collabspace_update_instance(\stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $old = $DB->get_record('collabspace', ['id' => $data->id], '*', MUST_EXIST);
    if (!isset($data->editormode) || $DB->record_exists('collabspace_rooms', ['collabspaceid' => $old->id])) {
        // Text cannot become a drawing, so the kind stays once somebody has opened the activity.
        $data->editormode = $old->editormode;
    }
    $data = collabspace_prepare($data);
    $config = space::decode_config($data->workflowconfig);
    $before = space::decode_config($old->workflowconfig);
    if ($data->editormode !== $old->editormode) {
        $data->templateyjs = presets::build(
            $data->editormode,
            (string)($data->{'preset_' . $data->editormode} ?? 'blank'),
            $config
        );
    } else if (
        $data->editormode === 'doc' && $config->roles !== $before->roles
        && !$DB->record_exists('collabspace_rooms', ['collabspaceid' => $old->id])
    ) {
        $data->templateyjs = presets::build('doc', 'blank', $config);
    }
    if (!$config->jigsaw) {
        $data->phase = space::TOGETHER;
    } else if (!$before->jigsaw && !$DB->record_exists_select('collabspace_rooms', 'collabspaceid = ? AND phase > 0', [$old->id])) {
        $data->phase = space::ALONE;
    } else {
        $data->phase = $old->phase;
    }
    $DB->update_record('collabspace', $data);
    $record = $DB->get_record('collabspace', ['id' => $data->id], '*', MUST_EXIST);
    $record->cmidnumber = $data->cmidnumber ?? null;
    collabspace_grade_item_update($record);
    collabspace_refresh_events(0, $record, $data->coursemodule ?? null);
    return true;
}

/**
 * Deletes an activity with all workspaces.
 *
 * @param int $id id of the activity
 * @return bool
 */
function collabspace_delete_instance(int $id): bool {
    global $DB;
    $record = $DB->get_record('collabspace', ['id' => $id]);
    if (!$record) {
        return false;
    }
    collabspace_delete_work($id);
    $DB->delete_records('collabspace_rooms', ['collabspaceid' => $id]);
    $DB->delete_records('event', ['modulename' => 'collabspace', 'instance' => $id]);
    collabspace_grade_item_delete($record);
    $DB->delete_records('collabspace', ['id' => $id]);
    return true;
}

/**
 * Deletes the work of all people. The template stays.
 *
 * @param int $id id of the activity
 */
function collabspace_delete_work(int $id): void {
    global $DB;
    $rooms = 'roomid IN (SELECT id FROM {collabspace_rooms} WHERE collabspaceid = ? AND phase > 0)';
    foreach (['deltas', 'clients', 'forensics', 'versions', 'cards', 'feedback', 'receipts'] as $table) {
        $DB->delete_records_select('collabspace_' . $table, $rooms, [$id]);
    }
    $cm = get_coursemodule_from_instance('collabspace', $id);
    if ($cm) {
        $context = \core\context\module::instance($cm->id);
        foreach ($DB->get_fieldset_select('collabspace_rooms', 'id', 'collabspaceid = ? AND phase > 0', [$id]) as $roomid) {
            get_file_storage()->delete_area_files($context->id, 'mod_collabspace', media::AREA, $roomid);
        }
        grades::delete_fillings($id, $context);
    }
    $DB->delete_records('collabspace_grades', ['collabspaceid' => $id]);
    $DB->delete_records_select('collabspace_rooms', 'collabspaceid = ? AND phase > 0', [$id]);
    $DB->set_field('collabspace', 'spotlightroomid', 0, ['id' => $id]);
}

/**
 * Data for the course page and for completion.
 *
 * @param \stdClass $coursemodule row of the course module
 * @return \cached_cm_info|false
 */
function collabspace_get_coursemodule_info(\stdClass $coursemodule): \cached_cm_info|false {
    global $DB;
    $fields = 'id, name, intro, introformat, completionedits, timelock, phaseend, phase, workflowconfig';
    $record = $DB->get_record('collabspace', ['id' => $coursemodule->instance], $fields);
    if (!$record) {
        return false;
    }
    $info = new \cached_cm_info();
    $info->name = $record->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('collabspace', $record, $coursemodule->id, false);
    }
    if ((int)$coursemodule->completion === COMPLETION_TRACKING_AUTOMATIC && $record->completionedits) {
        $info->customdata['customcompletionrules']['completionedits'] = (int)$record->completionedits;
    }
    $info->customdata['timelock'] = (int)$record->timelock;
    $info->customdata['phaseend'] = space::decode_config($record->workflowconfig)->jigsaw && (int)$record->phase === space::ALONE
        ? (int)$record->phaseend : 0;
    return $info;
}

/**
 * Creates or changes the grade item, and stores grades.
 *
 * @param \stdClass $record row of the activity
 * @param array|string|null $grades grades by user, or "reset"
 * @return int result of the gradebook
 */
function collabspace_grade_item_update(\stdClass $record, $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $item = ['itemname' => $record->name];
    if (isset($record->cmidnumber)) {
        $item['idnumber'] = $record->cmidnumber;
    }
    $grade = (int)($record->grade ?? 0);
    if ($grade > 0) {
        $item += ['gradetype' => GRADE_TYPE_VALUE, 'grademax' => $grade, 'grademin' => 0];
    } else if ($grade < 0) {
        $item += ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => -$grade];
    } else {
        $item += ['gradetype' => GRADE_TYPE_NONE];
    }
    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/collabspace', $record->course, 'mod', 'collabspace', $record->id, 0, $grades, $item);
}

/**
 * Deletes the grade item.
 *
 * @param \stdClass $record row of the activity
 * @return int result of the gradebook
 */
function collabspace_grade_item_delete(\stdClass $record): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/collabspace', $record->course, 'mod', 'collabspace', $record->id, 0, null, ['deleted' => 1]);
}

/**
 * Sends the grades of one person or of everybody to the gradebook.
 *
 * @param \stdClass $record row of the activity
 * @param int $userid the person, 0 for everybody
 * @param bool $nullifnone true if a person without a result gets an empty grade
 */
function collabspace_update_grades(\stdClass $record, int $userid = 0, bool $nullifnone = true): void {
    $grades = grades::for_gradebook((int)$record->id, $userid);
    if (!$grades && $userid && $nullifnone) {
        $grades = [$userid => (object)['userid' => $userid, 'rawgrade' => null]];
    }
    collabspace_grade_item_update($record, $grades ?: null);
}

/**
 * Writes the dates into the calendar.
 *
 * @param int $courseid the course, 0 for all
 * @param int|\stdClass|null $instance one activity
 * @param int|\stdClass|null $cm its course module
 * @return bool
 */
function collabspace_refresh_events(int $courseid = 0, $instance = null, $cm = null): bool {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/calendar/lib.php');
    $records = $instance ? [is_object($instance) ? $instance : $DB->get_record('collabspace', ['id' => $instance], '*', MUST_EXIST)]
        : $DB->get_records('collabspace', $courseid ? ['course' => $courseid] : []);
    foreach ($records as $record) {
        $cmid = is_object($cm)
            ? $cm->id
            : ($cm ?: get_coursemodule_from_instance('collabspace', $record->id, $record->course)->id ?? 0);
        $early = (int)$record->phase === space::TOGETHER && $record->phaseend > space::now();
        $dates = [
            'timelock' => $record->timelock,
            'phaseend' => space::decode_config($record->workflowconfig)->jigsaw && !$early ? $record->phaseend : 0,
        ];
        foreach ($dates as $type => $time) {
            $key = ['modulename' => 'collabspace', 'instance' => $record->id, 'eventtype' => $type];
            $id = $DB->get_field('event', 'id', $key);
            if (!$time || !$cmid) {
                if ($id) {
                    \calendar_event::load($id)->delete();
                }
                continue;
            }
            $event = (object)($key + [
                'name' => get_string('calendar_' . $type, 'mod_collabspace', $record->name),
                'description' => format_module_intro('collabspace', $record, $cmid, false),
                'format' => FORMAT_HTML,
                'courseid' => $record->course,
                'groupid' => 0,
                'userid' => 0,
                'type' => CALENDAR_EVENT_TYPE_ACTION,
                'timestart' => $time,
                'timesort' => $time,
                'timeduration' => 0,
                'visible' => instance_is_visible('collabspace', $record),
            ]);
            if ($id) {
                \calendar_event::load($id)->update($event, false);
            } else {
                \calendar_event::create($event, false);
            }
        }
    }
    return true;
}

/**
 * Button of a date in the timeline of a person.
 *
 * @param \calendar_event $event the date
 * @param \core_calendar\action_factory $factory makes the button
 * @param int $userid the person, 0 for the current one
 * @return \core_calendar\local\event\entities\action_interface|null
 */
function mod_collabspace_core_calendar_provide_event_action(
    \calendar_event $event,
    \core_calendar\action_factory $factory,
    int $userid = 0
): ?\core_calendar\local\event\entities\action_interface {
    global $USER;
    $userid = $userid ?: (int)$USER->id;
    $cm = get_fast_modinfo($event->courseid, $userid)->instances['collabspace'][$event->instance] ?? null;
    if (!$cm || !$cm->uservisible || !has_capability('mod/collabspace:edit', $cm->context, $userid)) {
        return null;
    }
    $completion = new \completion_info($cm->get_course());
    if ($completion->is_enabled($cm) && $completion->get_data($cm, false, $userid)->completionstate != COMPLETION_INCOMPLETE) {
        return null;
    }
    $open = $event->timestart > space::now();
    return $factory->create_instance(get_string('openworkspace', 'mod_collabspace'), $cm->url, 1, $open);
}

/**
 * Pages of the activity in its menu.
 *
 * @param \settings_navigation $settings the menu
 * @param \navigation_node $node node of the activity
 */
function collabspace_extend_settings_navigation(\settings_navigation $settings, \navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if (!$cm) {
        return;
    }
    $may = fn(string $name): bool => has_capability('mod/collabspace:' . $name, $cm->context);
    $pages = ['overview' => $may('facilitate'), 'grading' => $may('grade'),
        'template' => $may('facilitate') && has_capability('moodle/course:manageactivities', $cm->context)];
    foreach (array_keys(array_filter($pages)) as $page) {
        $url = new \core\url("/mod/collabspace/{$page}.php", ['id' => $cm->id]);
        $node->add(get_string($page, 'mod_collabspace'), $url, \navigation_node::TYPE_SETTING, null, 'mod_collabspace_' . $page);
    }
}

/**
 * Sends a picture of a workspace.
 *
 * @param \stdClass $course the course
 * @param \stdClass $cm the course module
 * @param \core\context $context context of the module
 * @param string $filearea file area
 * @param array $args workspace and name
 * @param bool $forcedownload whether to download
 * @param array $options further options
 * @return bool false if there is no such file
 */
function collabspace_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $DB, $USER;
    if ($context->contextlevel !== CONTEXT_MODULE || $filearea !== media::AREA || count($args) !== 2) {
        return false;
    }
    require_course_login($course, true, $cm);
    [$roomid, $name] = $args;
    $space = space::from_cmid((int)$cm->id);
    $record = $DB->get_record('collabspace_rooms', ['id' => (int)$roomid, 'collabspaceid' => $space->id()]);
    if (!$record || !media::is_name($name) || !(new access($space, (int)$USER->id))->can_view(new room($space, $record))) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'mod_collabspace', $filearea, (int)$roomid, '/', $name);
    if (!$file) {
        return false;
    }
    send_stored_file($file, DAYSECS, 0, $forcedownload, ['cacheability' => 'private', 'immutable' => true] + $options);
}

/**
 * Fields for the course reset.
 *
 * @param \MoodleQuickForm $mform the form
 */
function collabspace_reset_course_form_definition(\MoodleQuickForm $mform): void {
    $mform->addElement('header', 'collabspaceheader', get_string('modulenameplural', 'mod_collabspace'));
    $mform->addElement('advcheckbox', 'reset_collabspace', get_string('resetwork', 'mod_collabspace'));
}

/**
 * Defaults for the course reset.
 *
 * @param \stdClass $course the course
 * @return array
 */
function collabspace_reset_course_form_defaults(\stdClass $course): array {
    return ['reset_collabspace' => 1];
}

/**
 * Deletes the work of students and moves the dates.
 *
 * @param \stdClass $data what the form has sent
 * @return array[] what was done
 */
function collabspace_reset_userdata(\stdClass $data): array {
    global $DB;
    $status = [];
    $name = get_string('modulenameplural', 'mod_collabspace');
    if (!empty($data->reset_collabspace)) {
        foreach ($DB->get_records('collabspace', ['course' => $data->courseid]) as $record) {
            collabspace_delete_work((int)$record->id);
            if (space::decode_config($record->workflowconfig)->jigsaw) {
                $DB->set_field('collabspace', 'phase', space::ALONE, ['id' => $record->id]);
            }
            if (empty($data->reset_gradebook_grades)) {
                collabspace_grade_item_update($record, 'reset');
            }
        }
        collabspace_refresh_events((int)$data->courseid);
        $status[] = ['component' => $name, 'item' => get_string('resetwork', 'mod_collabspace'), 'error' => false];
    }
    if ($data->timeshift) {
        shift_course_mod_dates('collabspace', ['phaseend', 'timelock'], $data->timeshift, $data->courseid);
        $status[] = ['component' => $name, 'item' => get_string('date'), 'error' => false];
    }
    return $status;
}
