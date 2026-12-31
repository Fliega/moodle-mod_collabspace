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
 * Settings of the site.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $text = fn(string $name): \core\lang_string => new \core\lang_string($name, 'mod_collabspace');
    $add = function (string $class, string $name, mixed $default, mixed ...$more) use ($settings, $text): void {
        $settings->add(new $class("mod_collabspace/{$name}", $text("set_{$name}"), $text("set_{$name}_desc"), $default, ...$more));
    };
    $settings->add(new admin_setting_heading('mod_collabspace/connection', $text('set_connection'), $text('set_connection_desc')));
    $add(admin_setting_configcheckbox::class, 'webrtc', 1);
    $add(admin_setting_configselect::class, 'iceserver', 'none', [
        'none' => $text('ice_none'),
        'stun:stun.cloudflare.com:3478' => 'stun.cloudflare.com',
        'stun:stun.l.google.com:19302' => 'stun.l.google.com',
        'own' => $text('ice_own'),
    ]);
    $add(admin_setting_configtext::class, 'iceurl', '', '/^$|^(stun|turn)s?:[^\s,]+(,\s*(stun|turn)s?:[^\s,]+)*$/', 60);
    $add(admin_setting_configtext::class, 'iceuser', '', PARAM_RAW_TRIMMED);
    $add(admin_setting_configpasswordunmask::class, 'icesecret', '');
    foreach (['iceurl', 'iceuser', 'icesecret'] as $name) {
        $settings->hide_if("mod_collabspace/{$name}", 'mod_collabspace/iceserver', 'neq', 'own');
    }
    $add(admin_setting_configcheckbox::class, 'voice', 1);
    $add(admin_setting_configselect::class, 'interval', 2, [1 => 1, 2 => 2, 3 => 3, 5 => 5, 10 => 10]);

    $settings->add(new admin_setting_heading('mod_collabspace/limits', $text('set_limits'), ''));
    $add(admin_setting_configcheckbox::class, 'python', 1);
    $add(admin_setting_configtext::class, 'maxroomsize', 25, PARAM_INT, 6);
    $add(admin_setting_configtext::class, 'historydays', 0, PARAM_INT, 6);
    $add(admin_setting_configtext::class, 'tutorlimit', 10, PARAM_INT, 6);
}
