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
 * Pictures inside of workspaces.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class media {
    /** @var string File area. The item id is the workspace. */
    public const AREA = 'media';

    /** @var int Largest picture. */
    public const MAXBYTES = 3145728;

    /** @var int Pictures in one workspace. */
    private const MAXFILES = 200;

    /** @var string[] Ending by type. SVG is not allowed, because it can hold scripts. */
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /**
     * Saves a picture.
     *
     * @param room $room the workspace
     * @param int $userid who uploads it
     * @param string $bytes content of the file
     * @return string name of the file
     */
    public static function save(room $room, int $userid, string $bytes): string {
        $size = strlen($bytes) <= self::MAXBYTES ? @getimagesizefromstring($bytes) : false;
        $ending = self::TYPES[$size['mime'] ?? ''] ?? null;
        if (!$ending || $size[0] * $size[1] > 50000000) {
            throw new \moodle_exception('picturerefused', 'mod_collabspace', '', display_size(self::MAXBYTES));
        }
        $storage = get_file_storage();
        $contextid = $room->space->context->id;
        $name = sha1($bytes) . '.' . $ending;
        if (!$storage->file_exists($contextid, 'mod_collabspace', self::AREA, $room->id(), '/', $name)) {
            if (
                count($storage->get_area_files(
                    $contextid,
                    'mod_collabspace',
                    self::AREA,
                    $room->id(),
                    'id',
                    false
                )) >= self::MAXFILES
            ) {
                throw new \moodle_exception('toomanypictures', 'mod_collabspace', '', self::MAXFILES);
            }
            $storage->create_file_from_string(['contextid' => $contextid, 'component' => 'mod_collabspace',
                'filearea' => self::AREA,
                'itemid' => $room->id(), 'filepath' => '/', 'filename' => $name, 'userid' => $userid], $bytes);
        }
        return $name;
    }

    /**
     * True for a name that this class has given.
     *
     * @param mixed $name the name
     * @return bool
     */
    public static function is_name(mixed $name): bool {
        return is_string($name) && preg_match('/^[0-9a-f]{40}\.(png|jpg|gif|webp)$/', $name);
    }

    /**
     * Address of the pictures of a workspace, without the name.
     *
     * @param room $room the workspace
     * @return string
     */
    public static function base(room $room): string {
        $url = \core\url::make_pluginfile_url($room->space->context->id, 'mod_collabspace', self::AREA, $room->id(), '/', '');
        return $url->out(false);
    }

    /**
     * Copies all pictures of a workspace to another one.
     *
     * @param space $space the activity
     * @param int $from id of the workspace
     * @param int $to id of the other workspace
     */
    public static function copy(space $space, int $from, int $to): void {
        $storage = get_file_storage();
        foreach ($storage->get_area_files($space->context->id, 'mod_collabspace', self::AREA, $from, 'id', false) as $file) {
            if (!$storage->file_exists($space->context->id, 'mod_collabspace', self::AREA, $to, '/', $file->get_filename())) {
                $storage->create_file_from_storedfile(['itemid' => $to], $file);
            }
        }
    }
}
