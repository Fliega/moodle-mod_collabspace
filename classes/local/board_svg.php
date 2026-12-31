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

use mod_collabspace\local\yjs\document;

/**
 * Draws a whiteboard as SVG on the server, for previews and grading.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class board_svg {
    /** @var int Shapes in one drawing. */
    private const MAXELEMENTS = 5000;

    /** @var string Address of pictures. */
    private string $mediabase;

    /** @var array Pictures by id, as stored in the document. */
    private array $files;

    /**
     * Constructor.
     *
     * @param room $room the workspace
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room
    ) {
        $this->mediabase = media::base($room);
        $this->files = $room->document()->root('files')->values();
    }

    /**
     * Shapes of a whiteboard from back to front, without deleted ones.
     *
     * @param document $document the state
     * @return \stdClass[] by id
     */
    public static function elements(document $document): array {
        $elements = [];
        foreach ($document->root('elements')->values() as $id => $element) {
            if ($element instanceof \stdClass && empty($element->isDeleted)) {
                $elements[$id] = $element;
            }
        }
        uasort($elements, fn($a, $b) => strcmp(render::scalar($a->index ?? ''), render::scalar($b->index ?? '')));
        return array_slice($elements, 0, self::MAXELEMENTS, true);
    }

    /**
     * A number that is safe inside of an attribute.
     *
     * @param mixed $value the value
     * @return float
     */
    private static function number(mixed $value): float {
        $number = is_numeric($value) ? (float)$value : 0.0;
        return is_finite($number) ? round(max(-1e7, min(1e7, $number)), 2) : 0.0;
    }

    /**
     * A colour that is safe inside of an attribute.
     *
     * @param mixed $value the value
     * @return string
     */
    private static function colour(mixed $value): string {
        $value = render::scalar($value);
        return preg_match('/^(#[0-9a-fA-F]{3,8}|[a-z]{3,20})$/', $value) && $value !== 'transparent' ? $value : 'none';
    }

    /**
     * The drawing.
     *
     * @return string SVG, empty if there is nothing on the board
     */
    public function draw(): string {
        $body = '';
        $box = null;
        foreach (self::elements($this->room->document()) as $element) {
            [$x, $y, $w, $h] = array_map(
                self::number(...),
                [$element->x ?? 0, $element->y ?? 0, $element->width ?? 0, $element->height ?? 0]
            );
            $points = [];
            foreach (array_slice(is_array($element->points ?? null) ? $element->points : [], 0, 20000) as $point) {
                if (is_array($point) && count($point) > 1) {
                    $points[] = [self::number($point[0]), self::number($point[1])];
                }
            }
            $shape = $this->shape($element, $w, $h, $points);
            if ($shape === '') {
                continue;
            }
            $xs = array_merge([$x, $x + $w], array_map(fn($point) => $x + $point[0], $points));
            $ys = array_merge([$y, $y + $h], array_map(fn($point) => $y + $point[1], $points));
            $box = self::grow($box, min($xs), min($ys), max($xs), max($ys));
            $angle = round(rad2deg(self::number($element->angle ?? 0)), 2);
            $turn = $angle ? " rotate({$angle} " . $w / 2 . ' ' . $h / 2 . ')' : '';
            $opacity = max(0, min(100, self::number($element->opacity ?? 100))) / 100;
            $body .= "<g transform=\"translate({$x} {$y}){$turn}\" opacity=\"{$opacity}\">{$shape}</g>";
        }
        if (!$box) {
            return '';
        }
        $view = implode(' ', [$box[0] - 20, $box[1] - 20, $box[2] - $box[0] + 40, $box[3] - $box[1] + 40]);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . $view . '" class="csp-svg">' . $body . '</svg>';
    }

    /**
     * Makes a box large enough for another one.
     *
     * @param float[]|null $box left, top, right and bottom
     * @param float $left left
     * @param float $top top
     * @param float $right right
     * @param float $bottom bottom
     * @return float[]
     */
    private static function grow(?array $box, float $left, float $top, float $right, float $bottom): array {
        return $box
            ? [min($box[0], $left), min($box[1], $top), max($box[2], $right), max($box[3], $bottom)]
            : [$left, $top, $right, $bottom];
    }

    /**
     * SVG of one shape, at the origin.
     *
     * @param \stdClass $element the shape
     * @param float $w width
     * @param float $h height
     * @param array $points points of a line
     * @return string
     */
    private function shape(\stdClass $element, float $w, float $h, array $points): string {
        $stroke = self::colour($element->strokeColor ?? '#1e1e1e');
        $fill = self::colour($element->backgroundColor ?? '');
        $width = max(0.5, min(50, self::number($element->strokeWidth ?? 1)));
        $dash = [
            'dashed' => ' stroke-dasharray="8 8"',
            'dotted' => ' stroke-dasharray="2 6"',
        ][render::scalar($element->strokeStyle ?? '')]
            ?? '';
        $pen = " stroke=\"{$stroke}\" stroke-width=\"{$width}\" stroke-linecap=\"round\" stroke-linejoin=\"round\"{$dash}";
        switch ($element->type ?? '') {
            case 'rectangle':
            case 'embeddable':
                $round = !empty($element->roundness) ? min(32, min(abs($w), abs($h)) / 4) : 0;
                return "<rect width=\"{$w}\" height=\"{$h}\" rx=\"{$round}\" fill=\"{$fill}\"{$pen}/>";
            case 'ellipse':
                [$a, $b] = [$w / 2, $h / 2];
                return "<ellipse cx=\"{$a}\" cy=\"{$b}\" rx=\"{$a}\" ry=\"{$b}\" fill=\"{$fill}\"{$pen}/>";
            case 'diamond':
                [$a, $b] = [$w / 2, $h / 2];
                return "<path d=\"M{$a} 0L{$w} {$b}L{$a} {$h}L0 {$b}Z\" fill=\"{$fill}\"{$pen}/>";
            case 'frame':
            case 'magicframe':
                $name = '<text x="0" y="-8" font-size="14" fill="#6c757d" font-family="sans-serif">'
                    . s(render::scalar($element->name ?? ''))
                    . '</text>';
                return $name
                    . "<rect width=\"{$w}\" height=\"{$h}\" rx=\"8\" fill=\"none\" stroke=\"#adb5bd\" stroke-width=\"2\"/>";
            case 'line':
            case 'arrow':
            case 'freedraw':
                return $this->line($element, $points, $pen, $fill, $width);
            case 'text':
                return $this->text($element, $w, $stroke);
            case 'image':
                $file = $this->files[render::scalar($element->fileId ?? '')] ?? null;
                $name = $file instanceof \stdClass ? $file->file ?? '' : '';
                return media::is_name($name)
                    ? "<image width=\"{$w}\" height=\"{$h}\" href=\"" . s($this->mediabase . $name) . '"/>'
                    : '';
        }
        return '';
    }

    /**
     * SVG of a line, an arrow or a drawing by hand.
     *
     * @param \stdClass $element the shape
     * @param array $points its points
     * @param string $pen attributes of the line
     * @param string $fill colour inside
     * @param float $width width of the line
     * @return string
     */
    private function line(\stdClass $element, array $points, string $pen, string $fill, float $width): string {
        if (!$points) {
            return '';
        }
        $path = 'M' . implode('L', array_map(fn($point) => $point[0] . ' ' . $point[1], $points));
        $closed = count($points) > 2 && $points[0] === end($points);
        $svg = "<path d=\"{$path}\" fill=\"" . ($closed ? $fill : 'none') . "\"{$pen}/>";
        foreach (['endArrowhead' => array_reverse($points), 'startArrowhead' => $points] as $end => $order) {
            if (empty($element->$end) || $element->type !== 'arrow' || count($order) < 2) {
                continue;
            }
            [$tip, $next] = $order;
            $angle = atan2($tip[1] - $next[1], $tip[0] - $next[0]);
            $size = 10 + 2 * $width;
            $marks = [];
            foreach ([0.45, -0.45] as $turn) {
                $marks[] = round($tip[0] - $size * cos($angle + $turn), 2) . ' ' . round($tip[1] - $size * sin($angle + $turn), 2);
            }
            $svg .= "<path d=\"M{$marks[0]}L{$tip[0]} {$tip[1]}L{$marks[1]}\" fill=\"none\"{$pen}/>";
        }
        return $svg;
    }

    /**
     * SVG of a text.
     *
     * @param \stdClass $element the text
     * @param float $w width of its box
     * @param string $colour its colour
     * @return string
     */
    private function text(\stdClass $element, float $w, string $colour): string {
        $size = max(4, min(400, self::number($element->fontSize ?? 20)));
        $align = render::scalar($element->textAlign ?? '');
        [$x, $anchor] = ['center' => [$w / 2, 'middle'], 'right' => [$w, 'end']][$align] ?? [0, 'start'];
        $svg = '';
        foreach (explode("\n", render::scalar($element->text ?? '')) as $number => $line) {
            $y = round($size * (0.95 + 1.25 * $number), 2);
            $svg .= "<text x=\"{$x}\" y=\"{$y}\" font-size=\"{$size}\" fill=\"{$colour}\" text-anchor=\"{$anchor}\" "
                . 'font-family="Excalifont, Segoe Print, sans-serif">' . s($line) . '</text>';
        }
        return $svg;
    }
}
