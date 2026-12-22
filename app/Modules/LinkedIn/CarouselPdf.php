<?php

namespace App\Modules\LinkedIn;

final class CarouselPdf
{
    /** Embed ordered RGB/gray JPEG streams without external binaries or recompression. */
    public static function render(array $images): string
    {
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        $write = function (string $body) use (&$pdf, &$offsets): void {
            $offsets[] = strlen($pdf);
            $pdf .= count($offsets)." 0 obj\n$body\nendobj\n";
        };
        $write('<< /Type /Catalog /Pages 2 0 R >>');
        $pages = array_map(fn ($i) => (3 + 3 * $i).' 0 R', array_keys($images));
        $write('<< /Type /Pages /Count '.count($pages).' /Kids ['.implode(' ', $pages).'] >>');
        foreach ($images as $i => $bytes) {
            $info = getimagesizefromstring($bytes);
            throw_unless($info && $info[2] === IMAGETYPE_JPEG && $info['bits'] === 8, \RuntimeException::class);
            [$w, $h] = $info;
            $space = match ($info['channels']) { 1 => 'DeviceGray', 3 => 'DeviceRGB' };
            $image = 4 + 3 * $i;
            $content = $image + 1;
            $write("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $w $h] /Resources << /XObject << /I $image 0 R >> >> /Contents $content 0 R >>");
            $write("<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /$space /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($bytes)." >>\nstream\n$bytes\nendstream");
            $ops = "q $w 0 0 $h 0 0 cm /I Do Q";
            $write('<< /Length '.strlen($ops)." >>\nstream\n$ops\nendstream");
        }
        $start = strlen($pdf);
        $size = count($offsets) + 1;
        $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
    }
}
