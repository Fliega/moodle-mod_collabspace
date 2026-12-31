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

use mod_collabspace\local\yjs\item;
use mod_collabspace\local\yjs\shared_type;
use mod_collabspace\local\yjs\update;

/**
 * Joins the work of the first phase in the workspace of the group.
 *
 * Texts keep their Yjs structs and client ids. Only the place they belong to changes, from the page itself to a section with the
 * name of the person. So it stays visible who has written what, also after the group has changed the texts.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jigsaw {
    /** @var int People whose work is joined. */
    private const MAXPEOPLE = 50;

    /** @var int Space between two parts of a whiteboard. */
    private const GAP = 160;

    /** @var array[] What the group workspace knows about client ids: user by id. */
    private array $owners = [];

    /** @var bool[] Client ids that are used already. */
    private array $taken = [];

    /**
     * Constructor.
     *
     * @param room $target the new workspace
     */
    private function __construct(
        /** @var room The new workspace. */
        private readonly room $target
    ) {
    }

    /**
     * The first state of a workspace of the group phase.
     *
     * @param room $target the new workspace
     * @return update|null
     */
    public static function merge(room $target): ?update {
        global $DB;
        $people = $target->space->people($target->groupid());
        $sources = [];
        foreach (array_slice($people, 0, self::MAXPEOPLE, true) as $userid => $user) {
            $key = ['collabspaceid' => $target->space->id(), 'phase' => space::ALONE, 'groupid' => 0, 'userid' => $userid];
            $record = $DB->get_record('collabspace_rooms', $key);
            if ($record && $record->timeedited) {
                $sources[fullname($user)] = new room($target->space, $record);
            }
        }
        $jigsaw = new self($target);
        $method = 'join_' . $target->space->record->editormode;
        $update = $jigsaw->$method($sources);
        foreach ($sources as $source) {
            media::copy($target->space, $source->id(), $target->id());
        }
        foreach ($jigsaw->owners as $client => $userid) {
            $DB->insert_record('collabspace_clients', ['roomid' => $target->id(), 'clientid' => $client, 'userid' => $userid,
                'relayed' => 0,
                'timecreated' => space::now()]);
        }
        return $update;
    }

    /**
     * State of a source with client ids that are free in the target.
     *
     * @param room $source workspace of one person
     * @param update $target what was joined so far
     * @return update
     */
    private function read(room $source, update $target): update {
        $update = $source->document()->to_update();
        $names = [];
        foreach (array_keys($update->structs) as $client) {
            // Two people with the same random number are unlikely, but it would mix their texts.
            $names[$client] = isset($target->structs[$client]) || isset($this->taken[$client]) ? builder::new_client() : $client;
            $this->taken[$names[$client]] = true;
        }
        if (array_keys($names) !== array_values($names)) {
            $update = update::decode($update->encode());
            $update->rename_clients(fn(int $client): int => $names[$client] ?? $client);
        }
        foreach ($source->owners() as $client => $userid) {
            if (isset($names[$client])) {
                $this->owners[$names[$client]] = $userid;
            }
        }
        return $update;
    }

    /**
     * Adds structs of a source.
     *
     * @param update $target gets the structs
     * @param update $part structs of the source
     */
    private static function add(update $target, update $part): void {
        $target->structs += $part->structs;
        $target->deletes += $part->deletes;
    }

    /**
     * Name of the root type an item belongs to directly.
     *
     * @param item $item the item
     * @return string|null
     */
    private static function root_of(item $item): ?string {
        if ($item->parent) {
            return $item->parent->item ? null : $item->parent->name;
        }
        return $item->root;
    }

    /**
     * Documents: one section for each person, below an empty part for the common text.
     *
     * @param room[] $sources workspaces by name of the person
     * @return update
     */
    private function join_doc(array $sources): update {
        $builder = new builder(builder::new_client());
        $page = $builder->root('prosemirror');
        $builder->element($page, 'heading', ['level' => 1], [get_string('synthesis', 'mod_collabspace')]);
        $builder->element($page, 'paragraph');
        $parts = [];
        foreach ($sources as $name => $source) {
            $section = $builder->element($page, 'zone', ['label' => get_string('draftof', 'mod_collabspace', $name), 'role' => '']);
            $parts[] = [$this->read($source, $builder->update), $section];
        }
        $builder->element($page, 'paragraph');
        foreach ($parts as [$part, $section]) {
            foreach ($part->structs as $structs) {
                foreach ($structs as $item) {
                    if (self::root_of($item) === 'prosemirror') {
                        $item->parent = $section;
                        $item->root = null;
                    }
                    if ($item->key === 'role' && $item->kind === item::ANY) {
                        // Sections of roles inside of a draft would lock parts of it for the others.
                        $item->content = array_fill(0, $item->length, '');
                    }
                }
            }
            self::add($builder->update, $part);
        }
        return $builder->update;
    }

    /**
     * Code: the files of everybody side by side, with the name of the person in front.
     *
     * @param room[] $sources workspaces by name of the person
     * @return update
     */
    private function join_code(array $sources): update {
        $builder = new builder(builder::new_client());
        $files = $builder->root('files');
        $order = 0;
        $new = new \stdClass();
        [$new->name, $new->language, $new->order] = ['main.' . ($this->target->space->config->language === 'python' ? 'py' : 'txt'),
            $this->target->space->config->language, $order++];
        $builder->set($files, 'main', $new);
        foreach ($sources as $name => $source) {
            $names = [];
            foreach ((new render($source))->files() as $file) {
                $id = 'u' . $source->userid() . '_' . \core_text::substr($file['id'], 0, 20);
                $names['codetext:' . $file['id']] = new shared_type(-1, 'codetext:' . $id);
                $short = \core_text::strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '_', $name));
                $builder->set($files, $id, (object)['name' => render::file_name($short . '_' . $file['name']),
                    'language' => $file['language'], 'order' => $order++]);
            }
            $part = $this->read($source, $builder->update);
            foreach ($part->structs as $client => $structs) {
                foreach ($structs as $number => $item) {
                    $root = self::root_of($item);
                    if ($root !== null && isset($names[$root])) {
                        $item->parent = $names[$root];
                    } else if ($root === 'files') {
                        // The list of files is new. Only the numbers of the old entries stay.
                        $part->structs[$client][$number] = new item($item->client, $item->clock, $item->length, item::GC);
                    }
                }
            }
            self::add($builder->update, $part);
        }
        return $builder->update;
    }

    /**
     * Whiteboards: one frame for each person, side by side.
     *
     * @param room[] $sources workspaces by name of the person
     * @return update
     */
    private function join_board(array $sources): update {
        $builder = new builder(builder::new_client());
        $left = 0.0;
        $number = 0;
        foreach ($sources as $name => $source) {
            $shapes = board_svg::elements($source->document());
            if (!$shapes) {
                continue;
            }
            // Each person gets a client id, so that the shapes keep their author.
            $builder->client = builder::new_client();
            $this->owners[$builder->client] = $source->userid();
            $value = fn($shape, $key) => is_numeric($shape->$key ?? null) ? (float)$shape->$key : 0.0;
            $x = min(array_map(fn($shape) => $value($shape, 'x'), $shapes));
            $y = min(array_map(fn($shape) => $value($shape, 'y'), $shapes));
            $right = max(array_map(fn($shape) => $value($shape, 'x') + $value($shape, 'width'), $shapes));
            $bottom = max(array_map(fn($shape) => $value($shape, 'y') + $value($shape, 'height'), $shapes));
            $frame = 'frame' . $source->userid();
            foreach ($shapes as $id => $shape) {
                $shape = clone $shape;
                $shape->x = $value($shape, 'x') - $x + $left + 40;
                $shape->y = $value($shape, 'y') - $y + 40;
                $shape->index = self::index($number++);
                $shape->frameId = render::scalar($shape->frameId ?? '') ?: $frame;
                $builder->set($builder->root('elements'), (string)$id, $shape);
            }
            $builder->set($builder->root('elements'), $frame, (object)['id' => $frame, 'type' => 'frame', 'x' => $left, 'y' => 0,
                'width' => $right - $x + 80, 'height' => $bottom - $y + 80, 'name' => get_string(
                    'draftof',
                    'mod_collabspace',
                    $name
                ),
                'index' => self::index($number++), 'version' => 1, 'versionNonce' => 1, 'isDeleted' => false,
                'strokeColor' => '#bbb',
                'backgroundColor' => 'transparent', 'opacity' => 100, 'angle' => 0, 'groupIds' => [], 'frameId' => null,
                'seed' => 1]);
            foreach ($source->document()->root('files')->values() as $id => $file) {
                $builder->set($builder->root('files'), (string)$id, $file);
            }
            $left += $right - $x + 80 + self::GAP;
        }
        return $builder->update;
    }

    /**
     * Text that Excalidraw sorts shapes by.
     *
     * @param int $number position from the back
     * @return string
     */
    public static function index(int $number): string {
        $digits = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        for ($size = 1; $number >= 62 ** $size; $size++) {
            $number -= 62 ** $size;
        }
        $text = '';
        for ($i = 0; $i < $size; $i++) {
            $text = $digits[$number % 62] . $text;
            $number = intdiv($number, 62);
        }
        return chr(ord('a') + $size - 1) . $text;
    }
}
