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
 * Ready-made templates for new activities.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presets {
    /** @var string[][] Names by kind of workspace. */
    public const NAMES = [
        'doc' => ['blank', 'labreport', 'review'],
        'board' => ['blank', 'mindmap', 'system'],
        'code' => ['blank', 'pair'],
    ];

    /**
     * Roles that belong to a preset.
     *
     * @param string $preset name of the preset
     * @return string[]
     */
    public static function roles(string $preset): array {
        return $preset === 'labreport'
            ? array_map(self::text(...), ['hypothesis', 'methodology', 'dataanalysis', 'conclusion'])
            : [];
    }

    /**
     * Text of a preset.
     *
     * @param string $name name of the text
     * @return string
     */
    private static function text(string $name): string {
        return get_string('preset_' . $name, 'mod_collabspace');
    }

    /**
     * State of a new template.
     *
     * @param string $mode kind of workspace
     * @param string $preset name of the preset
     * @param \stdClass $config settings of the activity
     * @return string base64 of the state
     */
    public static function build(string $mode, string $preset, \stdClass $config): string {
        $builder = new builder(builder::new_client());
        switch ($mode) {
            case 'doc':
                self::build_doc($builder, $preset, $config->roles);
                break;
            case 'code':
                self::build_code($builder, $preset, $config->language);
                break;
            default:
                self::build_board($builder, $preset);
        }
        return base64_encode($builder->update->encode());
    }

    /**
     * Documents. Each role gets a section of its own.
     *
     * @param builder $builder writes the content
     * @param string $preset name of the preset
     * @param string[] $roles names of the roles
     */
    private static function build_doc(builder $builder, string $preset, array $roles): void {
        $page = $builder->root('prosemirror');
        if ($preset === 'review') {
            $builder->element($page, 'heading', ['level' => 1], [self::text('reviewtitle')]);
            foreach (['source', 'question', 'method', 'findings', 'critique'] as $part) {
                $builder->element($page, 'heading', ['level' => 2], [self::text($part)]);
                $builder->element($page, 'paragraph');
            }
        } else if ($preset === 'labreport') {
            $builder->element($page, 'heading', ['level' => 1], [self::text('labtitle')]);
            $builder->element($page, 'paragraph');
        }
        foreach ($roles as $role) {
            $builder->element(
                $page,
                'zone',
                ['label' => $role, 'role' => $role],
                [['paragraph']]
            );
        }
        $builder->element($page, 'paragraph');
    }

    /**
     * Code.
     *
     * @param builder $builder writes the content
     * @param string $preset name of the preset
     * @param string $language language of the first file
     */
    private static function build_code(builder $builder, string $preset, string $language): void {
        $file = function (string $id, string $name, string $language, int $order, string $text) use ($builder): void {
            $builder->set($builder->root('files'), $id, (object)['name' => $name, 'language' => $language, 'order' => $order]);
            $builder->text($builder->root('codetext:' . $id), $text);
        };
        if ($preset === 'pair') {
            $file(
                'main',
                'main.py',
                'python',
                0,
                "def median(numbers):\n    \"\"\"" . self::text('pairtask') . "\"\"\"\n    pass\n"
            );
            $file('tests', 'test_main.py', 'python', 1, "import unittest\nfrom main import median\n\n\n"
                . "class TestMedian(unittest.TestCase):\n"
                . "    def test_odd_number_of_values(self):\n        self.assertEqual(median([3, 1, 2]), 2)\n\n"
                . "    def test_even_number_of_values(self):\n        self.assertEqual(median([4, 1, 3, 2]), 2.5)\n\n"
                . "    def test_input_stays_unchanged(self):\n        values = [3, 1, 2]\n        median(values)\n"
                . "        self.assertEqual(values, [3, 1, 2])\n\n    def test_empty_list(self):\n"
                . "        with self.assertRaises(ValueError):\n            median([])\n");
            return;
        }
        $ending = [
            'python' => 'py',
            'javascript' => 'js',
            'sql' => 'sql',
            'html' => 'html',
            'css' => 'css',
            'latex' => 'tex',
        ][$language]
            ?? 'txt';
        $file('main', 'main.' . $ending, $language, 0, '');
    }

    /**
     * Whiteboards.
     *
     * @param builder $builder writes the content
     * @param string $preset name of the preset
     */
    private static function build_board(builder $builder, string $preset): void {
        $number = 0;
        $box = function (string $type, int $x, int $y, string $text, string $colour) use ($builder, &$number): void {
            $id = 'p' . $number;
            $common = ['version' => 1, 'versionNonce' => 1, 'isDeleted' => false, 'angle' => 0, 'opacity' => 100, 'groupIds' => [],
                'frameId' => null, 'seed' => $number + 1, 'strokeColor' => '#1e1e1e', 'fillStyle' => 'solid',
                'strokeStyle' => 'solid',
                'strokeWidth' => 2, 'roughness' => 1, 'link' => null, 'locked' => false, 'updated' => 1];
            $builder->set($builder->root('elements'), $id, (object)($common + ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y,
                'width' => 200, 'height' => 90, 'backgroundColor' => $colour, 'roundness' => (object)['type' => 3],
                'boundElements' => [(object)['type' => 'text', 'id' => $id . 't']], 'index' => jigsaw::index($number++)]));
            $builder->set(
                $builder->root('elements'),
                $id . 't',
                (object)($common + ['id' => $id . 't', 'type' => 'text', 'x' => $x + 10,
                'y' => $y + 32, 'width' => 180, 'height' => 25, 'backgroundColor' => 'transparent', 'roundness' => null,
                'boundElements' => [],
                'text' => $text, 'originalText' => $text, 'fontSize' => 20, 'fontFamily' => 5, 'textAlign' => 'center',
                'verticalAlign' => 'middle', 'containerId' => $id, 'lineHeight' => 1.25, 'autoResize' => true,
                'index' => jigsaw::index($number++)])
            );
        };
        if ($preset === 'mindmap') {
            $box('ellipse', 0, 0, self::text('topic'), '#a5d8ff');
            foreach ([[-320, -170], [320, -170], [-320, 170], [320, 170]] as $place) {
                $box('rectangle', $place[0], $place[1], self::text('idea'), '#ffec99');
            }
        } else if ($preset === 'system') {
            foreach (
                ['client' => '#a5d8ff', 'gateway' => '#d0bfff', 'service' => '#b2f2bb',
                'database' => '#ffd8a8'] as $name => $colour
            ) {
                $box('rectangle', intdiv($number, 2) * 280, 0, self::text($name), $colour);
            }
        }
    }
}
