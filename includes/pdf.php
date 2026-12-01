<?php
/**
 * A small PDF writer with no external libraries, enough to produce the
 * certificates: text in Helvetica (regular, bold, italic), lines,
 * rectangles and colours on A4 pages.
 *
 * Coordinates are in points (1/72 inch) measured from the TOP-LEFT corner.
 */
class SimplePdf
{
    public const W = 595.28; // A4 width
    public const H = 841.89; // A4 height

    private array $pages = [];
    private int $current = -1;

    /** Standard Helvetica character widths (per 1000 units) for ASCII 32..126 */
    private const WIDTH_REGULAR = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const WIDTH_BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    private const FONTS = ['regular' => 'F1', 'bold' => 'F2', 'italic' => 'F3'];

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->current = count($this->pages) - 1;
    }

    private function out(string $s): void
    {
        $this->pages[$this->current] .= $s . "\n";
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private static function color(array $rgb): string
    {
        return implode(' ', array_map(fn($c) => self::num($c / 255), $rgb));
    }

    /** UTF-8 to the PDF's WinAnsi encoding (characters it cannot show become ?) */
    private static function encode(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text);
        }
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $converted);
    }

    public function textWidth(string $text, string $style, float $size): float
    {
        $table = $style === 'bold' ? self::WIDTH_BOLD : self::WIDTH_REGULAR;
        $enc = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $enc = $enc === false ? $text : $enc;
        $w = 0;
        for ($i = 0, $n = strlen($enc); $i < $n; $i++) {
            $c = ord($enc[$i]);
            $w += ($c >= 32 && $c <= 126) ? $table[$c - 32] : 556;
        }
        return $w * $size / 1000;
    }

    /** Draws text. $y is the baseline. $align: L, C (centre on $x) or R (right edge at $x). */
    public function text(float $x, float $y, string $text, string $style = 'regular', float $size = 11, array $rgb = [0, 0, 0], string $align = 'L'): void
    {
        if ($align === 'C') {
            $x -= $this->textWidth($text, $style, $size) / 2;
        } elseif ($align === 'R') {
            $x -= $this->textWidth($text, $style, $size);
        }
        $this->out(sprintf('BT %s rg /%s %s Tf %s %s Td (%s) Tj ET',
            self::color($rgb), self::FONTS[$style], self::num($size), self::num($x), self::num(self::H - $y), self::encode($text)));
    }

    /** Splits text into lines that fit $maxWidth. */
    public function wrap(string $text, string $style, float $size, float $maxWidth): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && $this->textWidth($try, $style, $size) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }

    /** Writes a wrapped paragraph and returns the y position after it. */
    public function paragraph(float $x, float $y, float $maxWidth, string $text, string $style = 'regular', float $size = 11, float $leading = 16, array $rgb = [0, 0, 0], string $align = 'L'): float
    {
        foreach ($this->wrap($text, $style, $size, $maxWidth) as $line) {
            $this->text($align === 'C' ? $x + $maxWidth / 2 : $x, $y, $line, $style, $size, $rgb, $align);
            $y += $leading;
        }
        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 1, array $rgb = [0, 0, 0]): void
    {
        $this->out(sprintf('%s RG %s w %s %s m %s %s l S', self::color($rgb), self::num($width),
            self::num($x1), self::num(self::H - $y1), self::num($x2), self::num(self::H - $y2)));
    }

    /** $mode: S = outline, F = fill, B = fill + outline */
    public function rect(float $x, float $y, float $w, float $h, string $mode = 'S', array $stroke = [0, 0, 0], array $fill = [255, 255, 255], float $width = 1): void
    {
        $this->out(sprintf('%s RG %s rg %s w %s %s %s %s re %s', self::color($stroke), self::color($fill), self::num($width),
            self::num($x), self::num(self::H - $y - $h), self::num($w), self::num($h), $mode));
    }

    public function circle(float $cx, float $cy, float $r, string $mode = 'S', array $stroke = [0, 0, 0], array $fill = [255, 255, 255], float $width = 1): void
    {
        $k = 0.5523 * $r;
        $y = self::H - $cy;
        $n = fn($v) => self::num($v);
        $this->out(sprintf('%s RG %s rg %s w', self::color($stroke), self::color($fill), $n($width)));
        $this->out(sprintf('%s %s m', $n($cx + $r), $n($y)));
        $this->out(sprintf('%s %s %s %s %s %s c', $n($cx + $r), $n($y + $k), $n($cx + $k), $n($y + $r), $n($cx), $n($y + $r)));
        $this->out(sprintf('%s %s %s %s %s %s c', $n($cx - $k), $n($y + $r), $n($cx - $r), $n($y + $k), $n($cx - $r), $n($y)));
        $this->out(sprintf('%s %s %s %s %s %s c', $n($cx - $r), $n($y - $k), $n($cx - $k), $n($y - $r), $n($cx), $n($y - $r)));
        $this->out(sprintf('%s %s %s %s %s %s c %s', $n($cx + $k), $n($y - $r), $n($cx + $r), $n($y - $k), $n($cx + $r), $n($y), $mode));
    }

    /** Builds the finished PDF file as a string. */
    public function output(string $title = 'Document'): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $fontIds = ['F1' => 3, 'F2' => 4, 'F3' => 5];
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>';
        $objects[6] = '<< /Title (' . self::encode($title) . ') /Producer (Smart Municipality) /CreationDate (D:' . date('YmdHis') . ') >>';
        $fontRefs = '';
        foreach ($fontIds as $name => $id) {
            $fontRefs .= "/$name $id 0 R ";
        }
        $kids = [];
        $next = 7;
        foreach ($this->pages as $content) {
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = "$pageId 0 R";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::num(self::W) . ' ' . self::num(self::H) . '] '
                . '/Resources << /Font << ' . $fontRefs . '>> >> /Contents ' . $contentId . ' 0 R >>';
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R /Info 6 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}
