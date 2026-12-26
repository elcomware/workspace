<?php

namespace Modules\Learning\Services;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Modules\Learning\Models\LearningCredential;

final class CertificatePdf
{
    private const WIDTH = 3508;

    private const HEIGHT = 2480;

    public function render(LearningCredential $credential): string
    {
        $data = $credential->snapshot;
        $locale = str_starts_with($data['locale'], 'fr') ? 'fr' : 'en';
        $regular = dirname(__DIR__, 2).'/resources/fonts/Inter_400Regular.ttf';
        $bold = dirname(__DIR__, 2).'/resources/fonts/Inter_700Bold.ttf';
        $ranges = json_decode((string) file_get_contents(dirname($regular).'/inter-coverage.json'), true, 512, JSON_THROW_ON_ERROR);
        if (! function_exists('imagettftext') || ! is_file($regular) || ! is_file($bold)) {
            throw new \RuntimeException('Certificate renderer unavailable.');
        }
        $issuer = $this->validateText($data['issuer'], $ranges);
        $learner = $this->validateText($data['learner'], $ranges);
        $course = $this->validateText($data['course'], $ranges);
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($image === false) {
            throw new \RuntimeException('Certificate renderer unavailable.');
        }
        try {
            $paper = $this->color($image, 248, 246, 240);
            $ink = $this->color($image, 18, 22, 31);
            $gold = $this->color($image, 212, 168, 83);
            $bronze = $this->color($image, 158, 115, 40);
            $steel = $this->color($image, 85, 94, 105);
            imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $paper);
            $v3 = $credential->template === 'elcomware-landscape-v3' && ($data['design']['palette'] ?? null) !== 'classic';
            if ($v3) {
                [$dark, $bright, $pale] = match ($data['design']['palette'] ?? null) {
                    'teal' => [[20, 82, 87], [38, 145, 151], [130, 198, 196]],
                    'navy' => [[27, 48, 87], [56, 104, 163], [133, 173, 219]],
                    'plum' => [[76, 45, 83], [137, 83, 149], [192, 154, 199]],
                    default => throw new \RuntimeException('Unsupported certificate design.'),
                };
                $this->corners($image, $this->color($image, ...$dark), $this->color($image, ...$bright), $this->color($image, ...$pale), $gold, $bronze);
            } else {
                imagefilledrectangle($image, 0, 0, 83, self::HEIGHT, $ink);
                imagefilledrectangle($image, 83, 0, 113, self::HEIGHT, $gold);
                imagerectangle($image, 205, 105, self::WIDTH - 105, self::HEIGHT - 105, $gold);
                imagerectangle($image, 229, 129, self::WIDTH - 129, self::HEIGHT - 129, $steel);
            }
            if (is_array($data['brand'] ?? null)) {
                $name = $this->validateText($data['brand']['name'], $ranges);
                $tagline = $this->validateText($data['brand']['tagline'], $ranges);
                $mark = imagecreatefrompng(dirname($regular, 1).'/../certificates/elcomware-mark.png');
                if ($mark === false) {
                    throw new \RuntimeException('Certificate brand mark unavailable.');
                }
                try {
                    $brandWidth = $v3 ? 1050 : 800;
                    $brandLeft = (int) ((self::WIDTH - $brandWidth) / 2 + 45);
                    $markSize = $v3 ? 260 : 200;
                    $textLeft = $brandLeft + $markSize + 40;
                    imagecopyresampled($image, $mark, $brandLeft, 175, 0, 0, $markSize, $markSize, imagesx($mark), imagesy($mark));
                    $nameWidth = $this->leftLine($image, $name, $bold, $v3 ? 82 : 63, $textLeft, $v3 ? 294 : 266, $ink, $v3 ? 950 : 750);
                    $this->leftLine($image, $tagline, $regular, $v3 ? 37 : 30, $textLeft, $v3 ? 369 : 332, $steel, $nameWidth);
                } finally {
                    imagedestroy($mark);
                }
            } else {
                $this->line($image, $issuer, $bold, 56, 310, $ink, 2750);
            }
            if ($v3) {
                $this->line($image, trans($data['rule'] === 'summative' ? 'Certificate of achievement' : 'Certificate of completion', [], $locale), $bold, 135, 715, $ink, 2850);
                imagefilledrectangle($image, 1150, 795, 2358, 804, $gold);
                $this->line($image, trans('This certifies that', [], $locale), $regular, 55, 950, $steel, 2800);
                $this->line($image, $learner, $bold, 153, 1170, $ink, 2800);
                imagefilledrectangle($image, 980, 1220, 2528, 1227, $gold);
                $this->line($image, trans('for meeting the requirements of the learning programme', [], $locale), $regular, 48, 1360, $steel, 2800);
                $this->line($image, $course, $bold, 108, 1540, $ink, 2800);
                $this->line($image, trans($data['rule'] === 'summative' ? 'Required lessons completed and summative assessments passed.' : 'All required lessons completed.', [], $locale), $regular, 51, 1730, $steel, 2800);
            } else {
                $this->line($image, trans('CERTIFICATE', [], $locale), $bold, 118, 645, $ink, 2800);
                $this->line($image, trans($data['rule'] === 'summative' ? 'OF ACHIEVEMENT' : 'OF COMPLETION', [], $locale), $regular, 58, 779, $bronze, 2800);
                imagefilledrectangle($image, 1300, 850, 2208, 858, $gold);
                $this->line($image, trans('Awarded to', [], $locale), $regular, 42, 1000, $steel, 2800);
                $this->line($image, $learner, $bold, 90, 1180, $ink, 2750);
                $this->line($image, trans('for meeting the requirements of the learning programme', [], $locale), $regular, 40, 1330, $steel, 2800);
                $this->line($image, $course, $bold, 68, 1510, $ink, 2750);
                $this->line($image, trans($data['rule'] === 'summative' ? 'Required lessons completed and summative assessments passed.' : 'All required lessons completed.', [], $locale), $regular, 42, 1710, $steel, 2800);
            }
            imagefilledrectangle($image, 500, 1875, 3020, 1880, $gold);
            $this->line($image, trans('Issued on :date', ['date' => $credential->issued_at->format('d/m/Y')], $locale), $regular, 44, 2040, $ink, 2800);
            if (($data['design_preview'] ?? false) === true && ! $credential->exists) {
                $this->line($image, trans('DESIGN PREVIEW — NOT A CERTIFICATE', [], $locale), $bold, 36, 2160, $bronze, 2450);
            } else {
                $this->line($image, trans('Reference: :reference', ['reference' => $credential->reference], $locale), $regular, 35, 2160, $steel, 2450);
            }
            if (is_string($data['verification_url'] ?? null)) {
                $qrBytes = (new Writer(new GDLibRenderer(250, 4)))->writeString($data['verification_url']);
                $qr = imagecreatefromstring($qrBytes);
                if ($qr === false) {
                    throw new \RuntimeException('Certificate verification code unavailable.');
                }
                try {
                    imagecopy($image, $qr, 2970, 1930, 0, 0, imagesx($qr), imagesy($qr));
                } finally {
                    imagedestroy($qr);
                }
                $this->leftLine($image, trans('Verify', [], $locale), $regular, 28, 2970, 2245, $steel, 250);
            }
            ob_start();
            try {
                if (! imagejpeg($image, null, 94)) {
                    throw new \RuntimeException('Certificate image unavailable.');
                }
                $jpeg = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if (! is_string($jpeg) || $jpeg === '') {
                throw new \RuntimeException('Certificate image unavailable.');
            }

            return $this->pdf($jpeg);
        } finally {
            imagedestroy($image);
        }
    }

    /** Chiselled gold frame and coloured corner folds, reserved for new v3 snapshots. */
    private function corners(\GdImage $image, int $dark, int $bright, int $pale, int $gold, int $bronze): void
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        imagefilledpolygon($image, [0, 0, 720, 0, 0, 665], $dark);
        imagefilledpolygon($image, [0, 0, 460, 0, 0, 475], $bright);
        imagefilledpolygon($image, [0, 180, 390, 0, 530, 0, 0, 365], $pale);
        imagefilledpolygon($image, [$w, $h, $w - 720, $h, $w, $h - 665], $dark);
        imagefilledpolygon($image, [$w, $h, $w - 460, $h, $w, $h - 475], $bright);
        imagefilledpolygon($image, [$w, $h - 180, $w - 390, $h, $w - 530, $h, $w, $h - 365], $pale);
        imagesetthickness($image, 3);
        imagerectangle($image, 98, 98, $w - 98, $h - 98, $gold);
        imagerectangle($image, 125, 125, $w - 125, $h - 125, $bronze);
        imagesetthickness($image, 1);
        foreach ([[150, 150, 1, 1], [$w - 150, 150, -1, 1], [150, $h - 150, 1, -1], [$w - 150, $h - 150, -1, -1]] as [$x,$y,$sx,$sy]) {
            imagefilledellipse($image, $x, $y, 19, 19, $gold);
            imageline($image, $x, $y, $x + 155 * $sx, $y, $bronze);
            imageline($image, $x, $y, $x, $y + 155 * $sy, $bronze);
        }
        // A decorative rosette, not a public accreditation or institutional seal.
        imagefilledpolygon($image, [590, 2080, 650, 2260, 695, 2195, 740, 2260, 770, 2080], $dark);
        for ($i = 0; $i < 16; $i++) {
            $angle = 2 * M_PI * $i / 16;
            imagefilledellipse($image, (int) (680 + 93 * cos($angle)), (int) (2045 + 93 * sin($angle)), 55, 55, $gold);
        }
        imagefilledellipse($image, 680, 2045, 186, 186, $bronze);
        imagefilledellipse($image, 680, 2045, 155, 155, $gold);
        imageellipse($image, 680, 2045, 125, 125, $bronze);
    }

    /** @param array<int,array{0:int,1:int}> $ranges */
    private function validateText(string $text, array $ranges): string
    {
        $text = \Normalizer::normalize(trim($text), \Normalizer::FORM_C);
        if (! is_string($text) || $text === '' || preg_match('/[^\p{Latin}\p{N}\p{P}\p{Zs}\p{M}]/u', $text) === 1) {
            throw new \RuntimeException('Certificate text requires an unsupported script.');
        }
        foreach (mb_str_split($text) as $char) {
            $code = mb_ord($char);
            $found = false;
            foreach ($ranges as [$min, $max]) {
                if ($code >= $min && $code <= $max) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                throw new \RuntimeException('Certificate text requires an unsupported font glyph.');
            }
        }

        return $text;
    }

    private function color(\GdImage $image, int $r, int $g, int $b): int
    {
        if ($r < 0 || $r > 255 || $g < 0 || $g > 255 || $b < 0 || $b > 255) {
            throw new \RuntimeException('Invalid certificate color.');
        }
        $color = imagecolorallocate($image, $r, $g, $b);
        if ($color === false) {
            throw new \RuntimeException('Certificate color unavailable.');
        }

        return $color;
    }

    private function line(\GdImage $image, string $text, string $font, int $size, int $y, int $color, int $max): void
    {
        do {
            $box = imagettfbbox($size, 0, $font, $text);
            if ($box === false) {
                throw new \RuntimeException('Certificate font unavailable.');
            }
            $width = max($box[0], $box[2], $box[4], $box[6]) - min($box[0], $box[2], $box[4], $box[6]);
            if ($width <= $max) {
                break;
            }
            $size -= 2;
        } while ($size >= 26);
        if ($width > $max) {
            throw new \RuntimeException('Certificate text exceeds the available layout.');
        }
        $x = (int) ((self::WIDTH - $width) / 2 + 45 - min($box[0], $box[2], $box[4], $box[6]));
        if (imagettftext($image, $size, 0, $x, $y, $color, $font, $text) === false) {
            throw new \RuntimeException('Certificate text unavailable.');
        }
    }

    private function leftLine(\GdImage $image, string $text, string $font, int $size, int $x, int $y, int $color, int $max): int
    {
        do {
            $box = imagettfbbox($size, 0, $font, $text);
            if ($box === false) {
                throw new \RuntimeException('Certificate font unavailable.');
            }
            $width = max($box[0], $box[2], $box[4], $box[6]) - min($box[0], $box[2], $box[4], $box[6]);
            if ($width <= $max) {
                break;
            }
            $size -= 2;
        } while ($size >= 20);
        if ($width > $max || imagettftext($image, $size, 0, $x, $y, $color, $font, $text) === false) {
            throw new \RuntimeException('Certificate brand text exceeds the available layout.');
        }

        return $width;
    }

    /** Extract the exact issued image from our own deterministic PDF wrapper. */
    public function preview(string $pdf): ?string
    {
        if (strlen($pdf) > PrivateLearningArtifacts::CERTIFICATE_MAX_BYTES || ! str_starts_with($pdf, "%PDF-1.4\n")) {
            return null;
        }
        $marker = "5 0 obj\n<< /Type /XObject /Subtype /Image /Width ".self::WIDTH.' /Height '.self::HEIGHT.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ';
        $position = strpos($pdf, $marker);
        if ($position === false) {
            return null;
        }
        $start = $position + strlen($marker);
        $boundary = strpos($pdf, " >>\nstream\n", $start);
        if ($boundary === false || $boundary - $start > 8) {
            return null;
        }
        $length = substr($pdf, $start, $boundary - $start);
        if (! ctype_digit($length) || (int) $length < 1 || (int) $length > PrivateLearningArtifacts::CERTIFICATE_MAX_BYTES) {
            return null;
        }
        $jpeg = substr($pdf, $boundary + strlen(" >>\nstream\n"), (int) $length);
        // The original verified file must equal precisely the PDF we produce for
        // these image bytes. Never parse or serve arbitrary PDF streams.
        if (! hash_equals($pdf, $this->pdf($jpeg))) {
            return null;
        }
        $shape = @getimagesizefromstring($jpeg);
        if ($shape === false || $shape[0] !== self::WIDTH || $shape[1] !== self::HEIGHT || $shape[2] !== IMAGETYPE_JPEG) {
            return null;
        }

        return $jpeg;
    }

    private function pdf(string $jpeg): string
    {
        $paint = 'q 842 0 0 595 0 0 cm /Certificate Do Q';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /XObject << /Certificate 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($paint)." >>\nstream\n{$paint}\nendstream",
            '<< /Type /XObject /Subtype /Image /Width '.self::WIDTH.' /Height '.self::HEIGHT.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
