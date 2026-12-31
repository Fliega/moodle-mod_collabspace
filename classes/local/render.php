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

/**
 * Turns the state of a workspace into HTML, SVG, source code or plain text.
 *
 * Everything is written new from the values, so nothing that a browser has sent reaches the page as markup.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class render {
    /** @var string[] HTML element of each simple node. */
    private const NODES = ['paragraph' => 'p', 'bulletList' => 'ul', 'orderedList' => 'ol', 'listItem' => 'li', 'taskList' => 'ul',
        'blockquote' => 'blockquote', 'tableRow' => 'tr', 'tableCell' => 'td', 'tableHeader' => 'th'];

    /** @var string[] HTML element of each text format. */
    private const MARKS = ['bold' => 'strong', 'italic' => 'em', 'strike' => 's', 'underline' => 'u', 'code' => 'code',
        'highlight' => 'mark', 'subscript' => 'sub', 'superscript' => 'sup'];

    /** @var int Nodes inside of each other. */
    private const MAXDEPTH = 60;

    /** @var string Address of pictures. */
    private string $mediabase;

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
    }

    /**
     * The content in the form that fits the kind of workspace.
     *
     * @return string
     */
    public function content(): string {
        switch ($this->room->space->record->editormode) {
            case 'board':
                return (new board_svg($this->room))->draw();
            case 'code':
                $parts = [];
                foreach ($this->files() as $file) {
                    $parts[] = '=== ' . $file['name'] . " ===\n" . $file['text'];
                }
                return implode("\n\n", $parts);
        }
        return $this->nodes($this->room->document()->root('prosemirror'), 0);
    }

    /**
     * The content as HTML for a page or a PDF.
     *
     * @return string
     */
    public function html(): string {
        if ($this->room->space->record->editormode !== 'code') {
            return $this->room->snapshot();
        }
        $html = '';
        foreach ($this->files() as $file) {
            $html .= '<h4>' . s($file['name']) . '</h4><pre>' . s($file['text']) . '</pre>';
        }
        return $html;
    }

    /**
     * Files of the code lab, in order.
     *
     * @return array[] each with id, name, language and text
     */
    public function files(): array {
        $document = $this->room->document();
        $files = [];
        foreach ($document->root('files')->values() as $id => $value) {
            if ($value instanceof \stdClass && preg_match('/^\w{1,40}$/', (string)$id)) {
                $files[] = ['id' => (string)$id, 'name' => self::file_name($value->name ?? ''),
                    'order' => (float)self::scalar($value->order ?? 0),
                    'language' => clean_param(self::scalar($value->language ?? ''), PARAM_ALPHANUM),
                    'text' => $document->root('codetext:' . $id)->text()];
            }
        }
        usort($files, fn($a, $b) => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);
        return $files;
    }

    /**
     * A safe name for a file.
     *
     * @param mixed $name the name
     * @return string
     */
    public static function file_name(mixed $name): string {
        $name = clean_param(self::scalar($name), PARAM_FILE);
        return $name === '' ? 'file.txt' : \core_text::substr($name, 0, 60);
    }

    /**
     * Text of a value that came from a browser and can be anything.
     *
     * @param mixed $value the value
     * @return string
     */
    public static function scalar(mixed $value): string {
        return is_scalar($value) ? (string)$value : '';
    }

    /**
     * Text without markup, for the search and the tutor.
     *
     * @return string
     */
    public function plain(): string {
        $mode = $this->room->space->record->editormode;
        if ($mode === 'code') {
            return $this->room->snapshot();
        }
        if ($mode === 'board') {
            $texts = [];
            foreach (board_svg::elements($this->room->document()) as $element) {
                if (($element->type ?? '') === 'text') {
                    $texts[] = self::scalar($element->text ?? '');
                }
            }
            return implode("\n", $texts);
        }
        return trim(html_to_text($this->room->snapshot(), 0, false));
    }

    /**
     * HTML of the children of a node.
     *
     * @param shared_type $parent the node
     * @param int $depth how deep it is
     * @return string
     */
    private function nodes(shared_type $parent, int $depth): string {
        $html = '';
        foreach ($parent->items() as $item) {
            if ($item->kind !== item::TYPE || $depth > self::MAXDEPTH) {
                continue;
            }
            $istext = $item->content->kind === shared_type::XMLTEXT;
            $html .= $istext ? $this->text($item->content) : $this->node($item->content, $depth + 1);
        }
        return $html;
    }

    /**
     * HTML of one node.
     *
     * @param shared_type $node the node
     * @param int $depth how deep it is
     * @return string
     */
    private function node(shared_type $node, int $depth): string {
        $get = fn(string $key): string => self::scalar($node->get($key));
        $inner = fn(): string => $this->nodes($node, $depth);
        $align = in_array($get('textAlign'), ['center', 'right', 'justify'], true)
            ? ' style="text-align: ' . $get('textAlign') . '"'
            : '';
        switch ($node->name) {
            case 'heading':
                // The page has its own headings above these.
                $level = min(6, max(3, (int)$get('level') + 2));
                return "<h{$level}{$align}>" . $inner() . "</h{$level}>";
            case 'paragraph':
                return "<p{$align}>" . $inner() . '</p>';
            case 'codeBlock':
                return '<pre><code>' . $inner() . '</code></pre>';
            case 'horizontalRule':
                return '<hr>';
            case 'hardBreak':
                return '<br>';
            case 'table':
                return '<table class="table table-bordered" border="1" cellpadding="4">' . $inner() . '</table>';
            case 'taskItem':
                return '<li>' . ($get('checked') ? '&#9745; ' : '&#9744; ') . $inner() . '</li>';
            case 'image':
                $source = $get('file');
                return media::is_name($source)
                    ? '<img src="' . s($this->mediabase . $source) . '" alt="' . s($get('alt')) . '">'
                    : '';
            case 'inlineMath':
                return '<span class="csp-math">\\(' . s($get('latex')) . '\\)</span>';
            case 'blockMath':
                return '<p class="csp-math">\\[' . s($get('latex')) . '\\]</p>';
            case 'mention':
                return '<span class="csp-mention">@' . s($get('label')) . '</span>';
            case 'zone':
                $label = $get('label') !== '' ? $get('label') : $get('role');
                return '<section class="csp-section"><h4>' . s($label) . '</h4>' . $inner() . '</section>';
        }
        $tag = self::NODES[$node->name] ?? null;
        if (!$tag) {
            return $inner();
        }
        $span = '';
        foreach ($tag === 'td' || $tag === 'th' ? ['colspan', 'rowspan'] : [] as $name) {
            $span .= (int)$get($name) > 1 ? " {$name}=\"" . min(50, (int)$get($name)) . '"' : '';
        }
        return "<{$tag}{$span}>" . $inner() . "</{$tag}>";
    }

    /**
     * HTML of a text with its formats.
     *
     * @param shared_type $text the text
     * @return string
     */
    private function text(shared_type $text): string {
        $html = '';
        $marks = [];
        foreach ($text->items() as $item) {
            if ($item->kind === item::FORMAT) {
                // Formats that may overlap carry a checksum behind their name.
                $name = explode('--', $item->content[0])[0];
                $marks[$name] = json_decode($item->content[1], true);
            } else if ($item->kind === item::STRING) {
                $piece = s($item->content);
                foreach ($marks as $name => $value) {
                    if ($value === null) {
                        continue;
                    }
                    if ($name === 'link') {
                        $url = clean_param(self::scalar(is_array($value) ? $value['href'] ?? '' : ''), PARAM_URL);
                        if (preg_match('~^(https?|mailto):~i', $url)) {
                            $piece = '<a href="' . s($url) . '" rel="noopener nofollow">' . $piece . '</a>';
                        }
                    } else if (isset(self::MARKS[$name])) {
                        $piece = '<' . self::MARKS[$name] . '>' . $piece . '</' . self::MARKS[$name] . '>';
                    }
                }
                $html .= $piece;
            }
        }
        return $html;
    }
}
