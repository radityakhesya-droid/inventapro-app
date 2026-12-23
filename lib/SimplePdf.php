<?php
/**
 * SimplePdf — a tiny, dependency-free PDF writer (no Composer, no GD).
 *
 * Emits a valid PDF 1.4 document using only the built-in Helvetica /
 * Helvetica-Bold Type1 fonts (no font embedding, no images). Text is
 * encoded to Windows-1252 (WinAnsi) so Indonesian diacritics survive.
 *
 * Coordinates are in PDF points (1/72 in), origin at bottom-left.
 * A4 page = 595.28 x 841.89 pt.
 */
final class SimplePdf
{
    public const PAGE_W = 595.28;
    public const PAGE_H = 841.89;
    public const MARGIN = 42.0;

    /** Helvetica advance widths (per 1000 units) for chars 32..126. */
    private const WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /** @var array<int,string> fixed objects (fonts, catalog, pages) */
    private $objects = [];
    /** @var array<int,string> content streams, one per page (1-based) */
    private $streams = [];
    private $pages = 0;
    private $y = 0.0;

    public function __construct()
    {
        $this->objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $this->objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $this->addPage();
    }

    public function addPage()
    {
        $this->pages++;
        $this->streams[$this->pages] = '';
        $this->y = self::PAGE_H - self::MARGIN;
    }

    public function getY(): float { return $this->y; }
    public function setY(float $y) { $this->y = $y; }
    public function moveDown(float $dy) { $this->y -= $dy; }
    public function getLeft(): float { return self::MARGIN; }
    public function contentWidth(): float { return self::PAGE_W - 2 * self::MARGIN; }

    private function put(string $op)
    {
        $this->streams[$this->pages] .= $op . "\n";
    }

    /** Encode UTF-8 to WinAnsi and escape PDF string metacharacters. */
    private function enc(string $s): string
    {
        $s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        $s = (string) $s;
        $s = preg_replace('/[\x00-\x1F\x7F]/', '', $s);
        $s = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
        return $s;
    }

    /** Approximate advance width (pt) of a single-line string at a given size. */
    private function strWidth(string $s, float $size): float
    {
        $w = 0;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $o = ord($s[$i]);
            $w += ($o >= 32 && $o <= 126) ? self::WIDTHS[$o - 32] : 556;
        }
        return $w * $size / 1000.0;
    }

    public function setGray(float $g)
    {
        $g = max(0.0, min(1.0, $g));
        $this->put(sprintf('%.3F g', $g));
    }

    public function text(float $x, float $y, string $s, float $size = 9.0, bool $bold = false)
    {
        $font = $bold ? '/F2' : '/F1';
        $this->put(sprintf(
            'BT %s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
            $font, $size, $x, $y, $this->enc($s)
        ));
    }

    public function line(float $x1, float $y1, float $x2, float $y2)
    {
        $this->put(sprintf('%.2F %.2F m %.2F %.2F l S', $x1, $y1, $x2, $y2));
    }

    public function rect(float $x, float $y, float $w, float $h, bool $fill = false, float $gray = 0.92)
    {
        if ($fill) {
            $this->setGray($gray);
            $this->put(sprintf('%.2F %.2F %.2F %.2F re f', $x, $y, $w, $h));
            $this->setGray(0.0);
        } else {
            $this->put(sprintf('%.2F %.2F %.2F %.2F re S', $x, $y, $w, $h));
        }
    }

    /**
     * Draw a column-aligned table with a shaded header, horizontal rules and
     * automatic page breaks (header repeated on each new page).
     *
     * @param string[] $headers
     * @param array<int,string[]> $rows
     * @param float[]  $widths   must sum to <= contentWidth()
     * @param string[] $aligns   'L'|'R'|'C' per column (default 'L')
     */
    public function table(array $headers, array $rows, array $widths, array $aligns = [])
    {
        $x = self::MARGIN;
        $fs = 8.5;
        $headerH = 18.0;
        $rowH = 15.0;

        $drawHeader = function () use ($x, $widths, $headers, $headerH, $fs) {
            $this->rect($x, $this->y - $headerH, $this->contentWidth(), $headerH, true, 0.86);
            $cx = $x;
            foreach ($headers as $i => $h) {
                $this->text($cx + 3, $this->y - 12.0, (string) $h, $fs, true);
                $cx += $widths[$i];
            }
            $this->moveDown($headerH);
        };

        $drawHeader();

        foreach ($rows as $row) {
            if ($this->y - $rowH < self::MARGIN) {
                $this->addPage();
                $drawHeader();
            }
            $cx = $x;
            foreach ($headers as $i => $h) {
                $val = (string) ($row[$i] ?? '');
                $a = $aligns[$i] ?? 'L';
                $tx = $cx + 3;
                if ($a === 'R') {
                    $tx = $cx + $widths[$i] - 3 - $this->strWidth($val, $fs);
                } elseif ($a === 'C') {
                    $tx = $cx + ($widths[$i] - $this->strWidth($val, $fs)) / 2;
                }
                $this->text($tx, $this->y - 11.0, $val, $fs, false);
                $cx += $widths[$i];
            }
            $this->line($x, $this->y - $rowH, $x + $this->contentWidth(), $this->y - $rowH);
            $this->moveDown($rowH);
        }
    }

    /** Assemble the final PDF bytes. */
    public function output(): string
    {
        // Object layout: 1 = Catalog, 2 = Pages, 3/4 = fonts; pages start at 5.
        $pageObjNums = [];
        $next = 5;
        foreach ($this->streams as $stream) {
            $pageNum = $next++;
            $contentNum = $next++;
            $pageObjNums[] = $pageNum;
            $this->objects[$contentNum] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $this->objects[$pageNum] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_W . ' ' . self::PAGE_H . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $contentNum . ' 0 R >>';
        }

        $kids = implode(' ', array_map(function ($n) { return $n . ' 0 R'; }, $pageObjNums));
        $this->objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageObjNums) . ' >>';
        $this->objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        ksort($this->objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($this->objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($this->objects);
        $pdf .= "xref\n0 " . ($count + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($count + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF";

        return $pdf;
    }
}
