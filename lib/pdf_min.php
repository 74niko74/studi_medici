<?php
/**
 * pdf_min.php — generatore PDF nativo minimalista (nessuna dipendenza esterna).
 * Supporta: pagine A4, testo (Helvetica/Helvetica-Bold), a capo automatico,
 * rettangoli (checkbox), linee e testo centrato. Testo in CP1252 (accenti ok).
 */
class PdfMin {
    private $w = 595.28, $h = 841.89;
    private $pages = [], $buf = '';
    private $font = 'F1', $size = 10;
    private $images = []; // [['w' => px, 'h' => px, 'data' => bytes JPEG]]

    /** Incorpora un'immagine JPEG (filtro DCTDecode) a $x,$y (in basso a sinistra) di $w×$h pt. */
    public function jpegImage(string $jpegBytes, int $wPx, int $hPx, float $x, float $y, float $w, float $h): void {
        $name = 'Im' . (count($this->images) + 1);
        $this->images[$name] = ['w' => $wPx, 'h' => $hPx, 'data' => $jpegBytes];
        $this->buf .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q\n", $w, $h, $x, $y, $name);
    }
    public $mTop = 50, $mBottom = 50;

    public function __construct() { $this->buf = ''; }

    public function newPage(): void {
        if ($this->buf !== '') $this->pages[] = $this->buf;
        $this->buf = '';
        $this->yPos = $this->h - $this->mTop; // cursore in alto nella nuova pagina
    }

    public function font(bool $bold, float $size): void {
        $this->font = $bold ? 'F2' : 'F1';
        $this->size = $size;
    }

    private $yPos = null;
    public function setY(float $y): void { $this->yPos = max($this->mBottom, $y); }
    public function getY(): float { return $this->yPos ?? $this->h - $this->mTop; }
    public function pageWidth(): float { return $this->w; }
    public function left(): float { return 50; }
    public function textWidth(): float { return $this->w - 100; }

    /** Stampa una riga di testo a y dato (base della riga) e riporta il cursore sotto. */
    public function textLine(string $s, float $x, float $y, ?float $size = null, bool $bold = false): void {
        $this->font($bold, $size ?? $this->size);
        $this->buf .= sprintf("BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $this->font, $this->size, $x, $y, $this->enc($s));
        $this->setY($y - $this->size * 1.35);
    }

    /** Testo centrato nella pagina (o a partire da $x fino a $xw). */
    public function textCentered(string $s, float $y, ?float $size = null, bool $bold = false, float $x = 50, float $xw = 495.28): void {
        $this->font($bold, $size ?? $this->size);
        $w = strlen($s) * $this->size * 0.5;
        $cx = $x + max(0, ($xw - $w) / 2);
        $this->buf .= sprintf("BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $this->font, $this->size, $cx, $y, $this->enc($s));
        $this->setY($y - $this->size * 1.35);
    }

    /** Paragrafo con a capo automatico. Ritorna il nuovo y (base della riga successiva libera). */
    public function paragraph(string $s, float $x, float $w, ?float $size = null, bool $bold = false, float $lh = 1.4): float {
        $this->font($bold, $size ?? $this->size);
        $lhPx = $this->size * $lh;
        foreach ($this->wrap($s, $w) as $line) {
            if ($this->getY() - $lhPx < $this->mBottom) { $this->newPage(); $this->setY($this->h - $this->mTop); }
            $this->buf .= sprintf("BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $this->font, $this->size, $x, $this->getY(), $this->enc($line));
            $this->setY($this->getY() - $lhPx);
        }
        return $this->getY();
    }

    /** Spazio verticale. */
    public function space(float $dy): void { $this->setY($this->getY() - $dy); }

    /** Rettangolo (checkbox): $fill=true riempie. */
    public function rect(float $x, float $y, float $w, float $h, bool $fill = false, bool $stroke = true): void {
        $this->buf .= sprintf("%.2f %.2f %.2f %.2f re %s\n", $x, $y, $w, $h, $fill ? 'f' : ($stroke ? 'S' : 'f'));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $wdt = 0.7): void {
        $this->buf .= sprintf("%.2f w %.2f %.2f m %.2f %.2f l S\n", $wdt, $x1, $y1, $x2, $y2);
    }

    /** Riga separatrice orizzontale alla y corrente (più spessore opzionale). */
    public function separator(float $x, float $w, float $wdt = 1.2): void {
        $y = $this->getY() + $this->size * 0.4;
        $this->line($x, $y, $x + $w, $y, $wdt);
        $this->setY($y - $this->size * 0.9);
    }

    /** Spezza il testo in righe che stanno in $w (larghezza stimata Helvetica). */
    public function wrap(string $s, float $w): array {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $s) as $raw) {
            $words = preg_split('/\s+/', trim($raw)) ?: [];
            $line = '';
            foreach ($words as $word) {
                $t = $line === '' ? $word : "$line $word";
                if ($this->strW($t) <= $w) { $line = $t; continue; }
                if ($line !== '') { $out[] = $line; $line = $word; }
                while ($this->strW($word) > $w) { // parola lunghissima: taglio grezzo
                    $cut = 1;
                    while ($cut < strlen($word) && $this->strW(substr($word, 0, $cut + 1)) <= $w) $cut++;
                    $out[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }
            }
            $out[] = $line;
        }
        return $out;
    }

    private function strW(string $s): float { return strlen($s) * $this->size * 0.52; }

    private function enc(string $s): string {
        $s = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
        if ($s === false) $s = preg_replace('/[^\x20-\x7E]/', '?', $s);
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    /** Assembla il documento PDF e ritorna la stringa binaria. */
    public function build(): string {
        if ($this->buf !== '') { $this->pages[] = $this->buf; $this->buf = ''; }
        $n = count($this->pages);
        if ($n === 0) $n = 0;

        // struttura oggetti: 1 catalog, 2 pages, 3-4 font, 5.. immagini JPEG, poi coppie page+contents
        $imgFirst = 5;
        $first = $imgFirst + max(0, count($this->images));
        $kids = [];
        for ($i = 0; $i < $n; $i++) { $kids[] = ($first + 2 * $i) . ' 0 R'; }
        $objs = [];
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count $n >>";
        $objs[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objs[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $imgRefs = '';
        $imgIdx = 0;
        foreach ($this->images as $name => $img) {
            $imgIdx++;
            $id = $imgFirst + ($imgIdx - 1);
            $objs[$id] = "<< /Type /XObject /Subtype /Image /Width {$img['w']} /Height {$img['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img['data']) . " >>\nstream\n" . $img['data'] . "\nendstream";
            $imgRefs .= "/$name $id 0 R ";
        }
        for ($i = 0; $i < $n; $i++) {
            $stream = $this->pages[$i];
            $objs[$first + 2 * $i] = sprintf("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> %s>> /Contents %d 0 R >>", $this->w, $this->h, $imgRefs ? "/XObject << $imgRefs>> " : '', $first + 2 * $i + 1);
            $objs[$first + 2 * $i + 1] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        $max = $first + 2 * $n - 1;
        for ($i = 1; $i <= $max; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= "$i 0 obj\n" . $objs[$i] . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";
        return $pdf;
    }
}
