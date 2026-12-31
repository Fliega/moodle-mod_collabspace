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

use mod_collabspace\tests\workspace_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\render::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\board_svg::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\presets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_collabspace\local\builder::class)]
/**
 * Tests of the pages, drawings and files made from a workspace.
 *
 * @covers     \mod_collabspace\local\render
 * @covers     \mod_collabspace\local\board_svg
 * @covers     \mod_collabspace\local\presets
 * @covers     \mod_collabspace\local\builder
 * @package    mod_collabspace
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class render_test extends workspace_testcase {
    /**
     * Each start content can be opened, shown and counted.
     *
     * @dataProvider presets
     * @param string $mode kind of work
     * @param string $preset name of the start content
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('presets')]
    public function test_start_content(string $mode, string $preset): void {
        $room = $this->room($this->space(['editormode' => $mode, 'preset_' . $mode => $preset]));
        $this->assertFalse($room->document()->incomplete());
        $content = $room->snapshot();
        if ($preset !== 'blank') {
            $this->assertNotSame('', trim(strip_tags($content)));
        }
        $this->assertSame($preset === 'labreport' ? 4 : 0, count($room->roles()));
        $this->assertStringNotContainsString('[[', $content);
    }

    /**
     * All start contents.
     *
     * @return array[]
     */
    public static function presets(): array {
        $cases = [];
        foreach (presets::NAMES as $mode => $names) {
            foreach ($names as $name) {
                $cases["{$mode} {$name}"] = [$mode, $name];
            }
        }
        return $cases;
    }

    public function test_foreign_markup_is_only_text(): void {
        $room = $this->room($this->space());
        $evil = '<script>alert(1)</script><img src=x onerror=alert(1)>';
        $builder = $this->write($room, $this->users['ann'], $evil);
        $page = $builder->root('prosemirror');
        $builder->element($page, 'script', ['src' => 'https://example.com/x.js'], ['alert(2)']);
        $builder->element($page, 'heading', ['level' => '1"><script>', 'textAlign' => 'left;background:url(x)'], ['Head']);
        $builder->element($page, 'image', ['src' => 'https://example.com/spy.png', 'file' => '../../config.php', 'alt' => '"><b>']);
        $builder->element($page, 'zone', ['label' => '<i>Label</i>', 'role' => 'x'], [['paragraph', [], ['In']]]);
        $this->assertSame('saved', $this->push($room, $this->users['ann'], $builder)['status']);
        foreach ([$room->snapshot(), (new render($room))->html()] as $html) {
            $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
            foreach (['<script', '<img src=x', 'example.com/x.js', 'spy.png', 'config.php', 'background', '<i>'] as $bad) {
                $this->assertStringNotContainsString($bad, $html);
            }
        }
    }

    public function test_links_only_to_web_pages(): void {
        $room = $this->room($this->space());
        $builder = new builder(6);
        $paragraph = $builder->element($builder->root('prosemirror'), 'paragraph', [], ['']);
        $this->assertNotNull($paragraph);
        foreach (['javascript:alert(1)', 'https://example.com/?a=1&b="2"'] as $number => $address) {
            $builder->element($builder->root('prosemirror'), 'paragraph', [], ['Link ' . $number . ' ' . $address]);
        }
        $this->push($room, $this->users['ann'], $builder);
        $this->assertStringNotContainsString('href="javascript', $room->snapshot());
    }

    public function test_drawing_is_clean(): void {
        $room = $this->room($this->space(['editormode' => 'board']));
        $builder = new builder(6);
        $common = ['x' => 10, 'y' => 20, 'width' => 100, 'height' => 50, 'isDeleted' => false];
        $shapes = [
            [
                'type' => 'rectangle',
                'strokeColor' => '"/><script>alert(1)</script>',
                'backgroundColor' => 'url(https://example.com)',
            ],
            ['type' => 'text', 'text' => "<b>Two</b>\nlines & more", 'fontSize' => 'NaN'],
            ['type' => 'arrow', 'points' => [[0, 0], ['x', INF], [50, 40]]],
            ['type' => 'freedraw', 'points' => [[0, 0], [1, 2], [3, 5]]],
            ['type' => 'image', 'fileId' => 'nothing'],
            ['type' => 'unknown'],
            ['type' => ['x'], 'width' => 'broken', 'points' => 'broken'],
            ['type' => 'ellipse', 'isDeleted' => true],
        ];
        foreach ($shapes as $number => $shape) {
            $shape = json_decode(json_encode($shape + $common, JSON_PARTIAL_OUTPUT_ON_ERROR));
            $builder->set($builder->root('elements'), 's' . $number, $shape);
        }
        $this->assertSame('saved', $this->push($room, $this->users['ann'], $builder)['status']);
        $svg = $room->snapshot();
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringNotContainsString('example.com', $svg);
        $this->assertStringContainsString('&lt;b&gt;Two&lt;/b&gt;', $svg);
        $this->assertStringNotContainsString('<ellipse', $svg);
        $this->assertNotFalse(simplexml_load_string($svg));
        $this->assertStringContainsString('lines & more', (new render($room))->plain());
    }

    public function test_names_of_files(): void {
        $this->assertSame('file.txt', render::file_name(['x']));
        $this->assertStringNotContainsString('/', render::file_name('../../etc/passwd'));
        $this->assertSame(60, \core_text::strlen(render::file_name(str_repeat('ä', 100))));
    }
}
