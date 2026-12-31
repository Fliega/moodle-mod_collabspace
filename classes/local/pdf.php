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
 * The work of a workspace as PDF.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pdf {
    /**
     * Constructor.
     *
     * @param room $room the workspace
     */
    public function __construct(
        /** @var room The workspace. */
        private readonly room $room
    ) {
    }

    /**
     * Makes the PDF.
     *
     * @param \stdClass|null $receipt adds checksum and shares, and takes the content as it was handed in
     * @return string the bytes
     */
    public function create(?\stdClass $receipt = null): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $mode = $this->room->space->record->editormode;
        $content = $receipt ? (string)$receipt->content : $this->room->snapshot();
        $landscape = $mode === 'board';
        $pdf = new \pdf($landscape ? 'L' : 'P');
        $pdf->setPrintHeader(false);
        $pdf->SetTitle($this->room->space->name());
        $pdf->SetCreator('');
        $pdf->SetMargins(18, 16, 18);
        $pdf->SetAutoPageBreak(true, 16);
        // The font has to know the letters of names and texts, else they become boxes.
        $all = $content . $this->room->name();
        $font = preg_match('/[\x{3040}-\x{30ff}\x{4e00}-\x{9fff}]/u', $all) ? 'kozminproregular' : 'freesans';
        $pdf->SetFont(preg_match('/[\x{0590}-\x{06ff}]/u', $all) ? 'freeserif' : $font, '', 10.5);
        $pdf->AddPage();
        $date = userdate($receipt->timecreated ?? space::now(), get_string('strftimedatetime', 'langconfig'));
        $html = '<h2>' . s($this->room->space->name()) . '</h2><p style="color:#555555">' . s($this->room->name()) . ' &middot; '
            . s($date) . '</p>';
        if ($mode === 'board') {
            $pdf->writeHTML($html);
            if ($content !== '') {
                $pdf->ImageSVG('@' . $this->embed($content), 18, $pdf->GetY() + 2, 260, 135, '', '', '', 0, true);
            }
        } else {
            $body = $mode === 'code' ? '<pre style="font-size:8.5pt">' . s($content) . '</pre>' : $this->embed($content);
            $pdf->writeHTML($html . '<hr><br>' . $body);
        }
        if ($receipt) {
            $pdf->AddPage();
            $pdf->writeHTML($this->receipt($receipt));
        }
        return $pdf->Output('', 'S');
    }

    /**
     * Makes a page that works without the site.
     *
     * @return string HTML
     */
    public function html(): string {
        $name = s($this->room->space->name() . ' - ' . $this->room->name());
        $body = (new render($this->room))->html();
        $base = preg_quote(s(media::base($this->room)), '~');
        $body = preg_replace_callback("~(src|href)=\"{$base}([0-9a-f]{40}\\.\\w+)\"~", function (array $found): string {
            $file = $this->file($found[2]);
            return $found[1] . '="'
                . ($file ? 'data:' . $file->get_mimetype() . ';base64,' . base64_encode($file->get_content()) : '') . '"';
        }, $body) ?? '';
        return '<!DOCTYPE html><html lang="' . s(str_replace('_', '-', current_language()))
            . '"><head><meta charset="utf-8"><title>' . $name
            . '</title><meta name="viewport" content="width=device-width"><style>body{font:16px/1.55 system-ui,sans-serif;'
            . 'max-width:52rem;'
            . 'margin:2rem auto;padding:0 1rem}img,svg{max-width:100%;height:auto}'
            . 'table{border-collapse:collapse}td,th{padding:.3rem .6rem}'
            . 'pre{background:#f4f4f5;padding:1rem;overflow:auto}</style></head><body><h1>' . $name . '</h1>' . $body
                . '</body></html>';
    }

    /**
     * A picture of the workspace.
     *
     * @param string $name name of the file
     * @return \stored_file|null
     */
    private function file(string $name): ?\stored_file {
        $context = $this->room->space->context;
        return get_file_storage()->get_file($context->id, 'mod_collabspace', media::AREA, $this->room->id(), '/', $name) ?: null;
    }

    /**
     * Puts the pictures into the content, because the PDF library cannot load them from the site.
     *
     * @param string $content HTML or SVG from the server
     * @return string
     */
    private function embed(string $content): string {
        $svg = $this->room->space->record->editormode === 'board';
        $pattern = '~(src|href)="' . preg_quote(s(media::base($this->room)), '~') . '([0-9a-f]{40}\.\w+)"~';
        return preg_replace_callback($pattern, function (array $found) use ($svg): string {
            $file = $this->file($found[2]);
            $data = $file ? base64_encode($file->get_content()) : '';
            return $svg
                ? 'xlink:href="data:' . ($file ? $file->get_mimetype() : 'image/png') . ';base64,' . $data . '"'
                : 'src="@' . $data . '"';
        }, $content) ?? '';
    }

    /**
     * Last page: checksum and the share of each person.
     *
     * @param \stdClass $receipt the receipt
     * @return string HTML
     */
    private function receipt(\stdClass $receipt): string {
        $text = fn(string $name): string => s(get_string($name, 'mod_collabspace'));
        $rows = '';
        foreach (json_decode((string)$receipt->detail, true) ?: [] as $userid => $person) {
            $user = \core_user::get_user($userid);
            $rows .= '<tr><td>' . s($user ? fullname($user) : get_string('deleteduser', 'mod_collabspace')) . '</td><td>'
                . (int)($person['share'] ?? 0)
                . ' %</td><td>' . (int)($person['added'] ?? 0) . '</td><td>' . (int)($person['deleted'] ?? 0) . '</td><td>'
                    . (int)($person['minutes'] ?? 0) . '</td></tr>';
        }
        $head = implode(
            '',
            array_map(fn($name) => '<th><b>' . $text($name) . '</b></th>', ['name', 'share', 'added', 'deleted', 'activeminutes'])
        );
        return '<h3>' . $text('receipt') . '</h3><p>' . $text('receiptexplained') . '</p><p>SHA-256: ' . s($receipt->sha256)
            . '</p>'
            . '<table border="1" cellpadding="4"><tr>' . $head . '</tr>' . $rows . '</table>';
    }
}
