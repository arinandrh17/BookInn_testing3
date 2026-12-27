<?php
/**
 * SimplePDF – a tiny dependency-free PDF writer (Helvetica, text, lines, rectangles, tables).
 * Coordinates are in points (1/72 inch) from the TOP-LEFT corner.
 */
class SimplePDF
{
    private array $pages = [];
    private string $cur = '';
    public float $w; public float $h;
    public float $margin = 40;
    public float $y = 40;
    private $onPage = null;

    public function __construct(bool $landscape = false)
    {
        [$this->w, $this->h] = $landscape ? [842, 595] : [595, 842];
    }
    public function onNewPage(callable $fn): void { $this->onPage = $fn; }
    public function addPage(): void
    {
        if ($this->cur !== '') $this->pages[] = $this->cur;
        $this->cur = ' ';
        $this->y = $this->margin;
        if ($this->onPage) ($this->onPage)($this);
    }
    private static function enc(string $s): string
    {
        $s = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        if ($s === false) $s = '?';
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }
    private static function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');
        return sprintf('%.3F %.3F %.3F', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }
    public static function textWidth(string $s, float $size, bool $bold = false): float
    {
        $w = 0;
        $s = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s) ?: $s;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $c = $s[$i];
            if (strpos('ijlI.,:;\'!|', $c) !== false) $cw = 0.25;
            elseif (strpos(' ft()[]-r', $c) !== false) $cw = 0.32;
            elseif (strpos('mwMW', $c) !== false) $cw = 0.86;
            elseif (ctype_upper($c)) $cw = 0.68;
            elseif (ctype_digit($c)) $cw = 0.556;
            else $cw = 0.53;
            $w += $cw;
        }
        return $w * $size * ($bold ? 1.06 : 1);
    }
    public static function fit(string $s, float $width, float $size, bool $bold = false): string
    {
        if (self::textWidth($s, $size, $bold) <= $width) return $s;
        while (mb_strlen($s) > 1 && self::textWidth($s . '...', $size, $bold) > $width) $s = mb_substr($s, 0, -1);
        return $s . '...';
    }
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $color = '111111', string $align = 'L', float $boxW = 0): void
    {
        if ($align !== 'L' && $boxW > 0) {
            $tw = self::textWidth($s, $size, $bold);
            $x += $align === 'R' ? $boxW - $tw : ($boxW - $tw) / 2;
        }
        $this->cur .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", self::rgb($color), $bold ? 'F2' : 'F1', $size, $x, $this->h - $y - $size, self::enc($s));
    }
    public function rect(float $x, float $y, float $w, float $h, string $fill = 'FFC82A'): void
    {
        $this->cur .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", self::rgb($fill), $x, $this->h - $y - $h, $w, $h);
    }
    public function line(float $x1, float $y1, float $x2, float $y2, string $color = 'DDDDDD', float $width = 0.6): void
    {
        $this->cur .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", self::rgb($color), $width, $x1, $this->h - $y1, $x2, $this->h - $y2);
    }
    /** Wrap text into lines that fit $width. */
    public static function wrap(string $s, float $width, float $size): array
    {
        $out = [];
        foreach (explode("\n", $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if (self::textWidth($try, $size) > $width && $line !== '') { $out[] = $line; $line = $word; }
                else $line = $try;
            }
            $out[] = $line;
        }
        return $out;
    }
    public function paragraph(string $s, float $size = 10, string $color = '333333', float $lead = 1.4): void
    {
        foreach (self::wrap($s, $this->w - 2 * $this->margin, $size) as $l) {
            $this->ensure($size * $lead);
            $this->text($this->margin, $this->y, $l, $size, false, $color);
            $this->y += $size * $lead;
        }
    }
    public function ensure(float $need): void
    {
        if ($this->y + $need > $this->h - $this->margin) $this->addPage();
    }
    /** Draw a table with a black header row. $widths are relative weights. */
    public function table(array $headers, array $rows, ?array $widths = null, float $size = 8.5): void
    {
        $avail = $this->w - 2 * $this->margin;
        $widths = $widths ?: array_fill(0, count($headers), 1);
        $sum = array_sum($widths);
        $cols = array_map(fn($x) => $x / $sum * $avail, $widths);
        $rowH = $size * 2.2;
        $drawHead = function () use ($headers, $cols, $rowH, $size) {
            $x = $this->margin;
            $this->rect($this->margin, $this->y, array_sum($cols), $rowH, '111111');
            foreach ($headers as $i => $hd) { $this->text($x + 5, $this->y + ($rowH - $size) / 2, self::fit($hd, $cols[$i] - 8, $size, true), $size, true, 'FFFFFF'); $x += $cols[$i]; }
            $this->y += $rowH;
        };
        $this->ensure($rowH * 2);
        $drawHead();
        foreach ($rows as $ri => $r) {
            if ($this->y + $rowH > $this->h - $this->margin) { $this->addPage(); $drawHead(); }
            if ($ri % 2) $this->rect($this->margin, $this->y, array_sum($cols), $rowH, 'FBF7EA');
            $x = $this->margin;
            foreach (array_values($r) as $i => $cell) { $this->text($x + 5, $this->y + ($rowH - $size) / 2, self::fit((string)$cell, $cols[$i] - 8, $size), $size); $x += $cols[$i]; }
            $this->y += $rowH;
            $this->line($this->margin, $this->y, $this->margin + array_sum($cols), $this->y, 'E6E6E6', 0.4);
        }
    }
    public function output(string $filename, bool $inline = true): void
    {
        if ($this->cur !== '') { $this->pages[] = $this->cur; $this->cur = ''; }
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $kids = [];
        $n = 5;
        $total = count($this->pages);
        foreach ($this->pages as $pi => $content) {
            $content .= sprintf("BT 0.55 0.55 0.55 rg /F1 7.5 Tf %.2F %.2F Td (Page %d of %d) Tj ET\n", $this->w - $this->margin - 50, 20, $pi + 1, $total);
            $objs[$n] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $objs[$n + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.0F %.0F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->w, $this->h, $n);
            $kids[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $o) { $offsets[$i] = strlen($pdf); $pdf .= "$i 0 obj\n$o\nendobj\n"; }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }
}

/** Branded page header used by receipts and reports. */
function pdf_brand(SimplePDF $p, string $title, string $subtitle = ''): void
{
    $p->rect(0, 0, $p->w, 6, 'FFC82A');
    $p->rect($p->margin, 26, 26, 26, '111111');
    $p->text($p->margin + 8, 32, 'B', 15, true, 'FFC82A');
    $p->text($p->margin + 36, 27, 'BookInn', 13, true);
    $p->text($p->margin + 36, 43, APP_FULL_NAME, 7.5, false, '666666');
    $p->text($p->margin, 27, $title, 14, true, '111111', 'R', $p->w - 2 * $p->margin);
    if ($subtitle) $p->text($p->margin, 45, $subtitle, 8, false, '666666', 'R', $p->w - 2 * $p->margin);
    $p->line($p->margin, 64, $p->w - $p->margin, 64, '111111', 1);
    $p->y = 78;
}
