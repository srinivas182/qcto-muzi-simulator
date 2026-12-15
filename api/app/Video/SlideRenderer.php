<?php

declare(strict_types=1);

namespace App\Video;

use GdImage;
use RuntimeException;

/**
 * V-1: draws one classroom-video slide as a 1280×720 PNG (the video is 720p). Layouts: title, bullets, steps,
 * mistakes (wrong way, right way) and check (a question with the right answer marked when $reveal is true).
 * Plain GD with the bundled Poppins fonts, so it runs on the server with no browser.
 */
final class SlideRenderer
{
    public const W = 1280;

    public const H = 720;

    private const X = 76;

    private const MAX_W = 1128;

    /** @param array{kind: string, layout: string, title: string, points: list<string>, details: list<string>, say: string, answer?: int} $scene */
    public function render(array $scene, string $footer, int $number, int $total, bool $reveal = false): string
    {
        $im = imagecreatetruecolor(self::W, self::H);
        if (! $im instanceof GdImage) {
            throw new RuntimeException('Could not draw the slide.');
        }
        imagealphablending($im, true);
        imageantialias($im, true);
        $c = fn (string $hex) => (int) imagecolorallocate($im, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));
        $bg = $c('#EDF1F3');
        $ink = $c('#0E2433');
        $body = $c('#2B3B47');
        $green = $c('#12806A');
        $amber = $c('#D9822B');
        $muted = $c('#5B6B77');
        $white = $c('#FFFFFF');
        imagefilledrectangle($im, 0, 0, self::W, self::H, $bg);
        imagefilledrectangle($im, 0, 0, 14, self::H, $green);

        $layout = $scene['layout'];
        $px = fn (int $pt) => (int) round($pt * 1.33); // GD sizes are points at 96 dpi
        if ($layout === 'title') {
            $y = 300;
            if ($scene['points'] !== []) {
                $this->text($im, 18, 'Medium', $green, self::X, $y - 70, $this->fit($scene['points'][0], 18, 'Medium', self::MAX_W));
            }
            $y = $this->wrap($im, 50, 'Bold', $ink, self::X, $y, $scene['title'], self::MAX_W - 80, 1.1);
            foreach (array_slice($scene['points'], 1) as $p) {
                $y = $this->wrap($im, 22, 'Medium', $green, self::X, $y + $px(22) + 18, $p, self::MAX_W - 80);
            }
        } else {
            $y = $this->wrap($im, 34, 'Bold', $ink, self::X, 96, $scene['title'], self::MAX_W, 1.1) + 30;
            $points = $scene['points'];
            $size = count($points) > 5 ? 19 : 21;
            foreach ($points as $i => $p) {
                $detail = $scene['details'][$i] ?? '';
                if ($layout === 'steps') {
                    $base = $y + $px($size);
                    imagefilledellipse($im, self::X + 20, $base - (int) ($px($size) * 0.35), 42, 42, $ink);
                    $this->centred($im, 17, 'Bold', $white, self::X + 20, $base - (int) ($px($size) * 0.35) + 8, (string) ($i + 1));
                    $y = $this->wrap($im, $size, 'Regular', $body, self::X + 62, $base, $p, self::MAX_W - 62) + 26;
                } elseif ($layout === 'mistakes') {
                    $top = $y;
                    $bottom = $top + ($detail === '' ? 54 : 82);
                    $this->roundRect($im, self::X, $top, self::X + self::MAX_W, $bottom, 12, $white);
                    imagefilledellipse($im, self::X + 36, (int) (($top + $bottom) / 2), 40, 40, $c('#FBE3D3'));
                    $this->centred($im, 18, 'Bold', $c('#B4561A'), self::X + 36, (int) (($top + $bottom) / 2) + 8, 'x');
                    $this->text($im, 19, 'Medium', $ink, self::X + 74, $top + 34, $this->fit($p, 19, 'Medium', self::MAX_W - 96));
                    $detail !== '' && $this->text($im, 16, 'Medium', $green, self::X + 74, $top + 66, $this->fit($detail, 16, 'Medium', self::MAX_W - 96));
                    $y = $bottom + 14;
                } elseif ($layout === 'check') {
                    $right = $reveal && ($scene['answer'] ?? -1) === $i;
                    $top = $y;
                    $this->roundRect($im, self::X, $top, self::X + self::MAX_W, $top + 60, 12, $right ? $c('#E3F4EE') : $white);
                    if ($right) {
                        imagesetthickness($im, 3);
                        imagerectangle($im, self::X + 1, $top + 1, self::X + self::MAX_W - 1, $top + 59, $green);
                        imagesetthickness($im, 1);
                    }
                    $this->text($im, 20, 'Bold', $green, self::X + 24, $top + 40, chr(65 + $i));
                    $this->text($im, 20, 'Regular', $ink, self::X + 66, $top + 40, $this->fit($p, 20, 'Regular', self::MAX_W - 86));
                    $y = $top + 76;
                } else {
                    $base = $y + $px($size);
                    imagefilledrectangle($im, self::X, $base - 16, self::X + 12, $base - 4, $green);
                    $y = $this->wrap($im, $size, 'Regular', $body, self::X + 34, $base, $p, self::MAX_W - 34);
                    if ($detail !== '') {
                        $y = $this->wrap($im, 17, 'Medium', $green, self::X + 34, $y + $px(17) + 8, $detail, self::MAX_W - 34);
                    }
                    $y += 26;
                }
            }
        }
        $this->text($im, 14, 'Medium', $muted, self::X, self::H - 30, $this->fit($footer, 14, 'Medium', 900));
        $this->text($im, 14, 'Medium', $muted, self::W - 90, self::H - 30, "{$number} / {$total}");

        ob_start();
        imagepng($im, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        return $png;
    }

    private function font(string $weight): string
    {
        return resource_path("fonts/Poppins-{$weight}.ttf");
    }

    private function text(GdImage $im, int $size, string $weight, int $color, int $x, int $y, string $s): void
    {
        imagettftext($im, $size, 0, $x, $y, $color, $this->font($weight), $s);
    }

    private function width(int $size, string $weight, string $s): int
    {
        $b = imagettfbbox($size, 0, $this->font($weight), $s);

        return $b === false ? 0 : $b[2] - $b[0];
    }

    private function centred(GdImage $im, int $size, string $weight, int $color, int $cx, int $y, string $s): void
    {
        $this->text($im, $size, $weight, $color, $cx - (int) ($this->width($size, $weight, $s) / 2), $y, $s);
    }

    /** Draws text wrapped at $max pixels from baseline $y; returns the baseline of the last line. */
    private function wrap(GdImage $im, int $size, string $weight, int $color, int $x, int $y, string $s, int $max, float $lead = 1.35): int
    {
        $line = '';
        foreach (preg_split('/\s+/', trim($s)) ?: [] as $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->width($size, $weight, $try) > $max) {
                $this->text($im, $size, $weight, $color, $x, $y, $line);
                $y += (int) ($size * $lead * 1.33);
                $line = $word;

                continue;
            }
            $line = $try;
        }
        $line !== '' && $this->text($im, $size, $weight, $color, $x, $y, $line);

        return $y;
    }

    private function fit(string $s, int $size, string $weight, int $max): string
    {
        while ($s !== '' && $this->width($size, $weight, $s) > $max) {
            $s = rtrim(mb_substr($s, 0, -2)).'…';
        }

        return $s;
    }

    private function roundRect(GdImage $im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
        }
    }
}
