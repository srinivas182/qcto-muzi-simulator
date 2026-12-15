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

    /** V-3: where the slide's picture sits (right of the text); ffmpeg zooms the picture inside it. */
    public const PANEL = ['x' => 812, 'y' => 118, 'w' => 404, 'h' => 484];

    /**
     * V-3 options: `shown` is how many points are shown yet (they appear as they are said); `picture` is a JPEG/PNG
     * file beside the text (or behind a title); `overlay` draws only the words on transparency, for ffmpeg to lay over
     * the moving picture (`has_picture` then says where the picture will be); `credit` names the photographer.
     *
     * @param  array{kind: string, layout: string, title: string, points: list<string>, details: list<string>, say: string, answer?: int}  $scene
     * @param  array{shown?: int, picture?: string|null, overlay?: bool, has_picture?: bool, credit?: string|null}  $opt
     */
    public function render(array $scene, string $footer, int $number, int $total, bool $reveal = false, array $opt = []): string
    {
        $im = imagecreatetruecolor(self::W, self::H);
        if (! $im instanceof GdImage) {
            throw new RuntimeException('Could not draw the slide.');
        }
        $overlay = (bool) ($opt['overlay'] ?? false);
        $picture = $opt['picture'] ?? null;
        $hasPicture = $overlay ? (bool) ($opt['has_picture'] ?? false) : is_string($picture) && is_file($picture);
        $shown = (int) ($opt['shown'] ?? PHP_INT_MAX);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefilledrectangle($im, 0, 0, self::W, self::H, (int) imagecolorallocatealpha($im, 0, 0, 0, 127));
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
        $layout = $scene['layout'];
        $bleed = $hasPicture && $layout === 'title';
        if (! $overlay) {
            imagefilledrectangle($im, 0, 0, self::W, self::H, $bg);
            if ($hasPicture) {
                $this->paste($im, (string) $picture, $bleed);
            }
        }
        if ($bleed) {
            // A title over its picture: a dark wash on the left, so white words read on any photo.
            for ($x = 0; $x < self::W; $x += 4) {
                $a = (int) min(127, 22 + 105 * $x / self::W);
                imagefilledrectangle($im, $x, 0, $x + 3, self::H, (int) imagecolorallocatealpha($im, 8, 20, 30, $a));
            }
            $ink = $white;
            $green = $c('#7FE0C4');
        }
        imagefilledrectangle($im, 0, 0, 14, self::H, $c('#12806A'));
        $maxW = $hasPicture && ! $bleed ? self::PANEL['x'] - self::X - 40 : self::MAX_W;
        $px = fn (int $pt) => (int) round($pt * 1.33); // GD sizes are points at 96 dpi
        if ($layout === 'title') {
            $y = 300;
            if ($scene['points'] !== []) {
                $this->text($im, 18, 'Medium', $green, self::X, $y - 70, $this->fit($scene['points'][0], 18, 'Medium', self::MAX_W));
            }
            $y = $this->wrap($im, 50, 'Bold', $ink, self::X, $y, $scene['title'], ($bleed ? 760 : self::MAX_W - 80), 1.1);
            foreach (array_slice($scene['points'], 1) as $p) {
                $y = $this->wrap($im, 22, 'Medium', $green, self::X, $y + $px(22) + 18, $p, ($bleed ? 760 : self::MAX_W - 80));
            }
        } else {
            $y = $this->wrap($im, 34, 'Bold', $ink, self::X, 96, $scene['title'], $maxW, 1.1) + 30;
            $points = $scene['points'];
            $size = count($points) > 5 ? 19 : 21;
            foreach ($points as $i => $p) {
                if ($i >= $shown && $layout !== 'check') {
                    break;
                }
                $detail = $scene['details'][$i] ?? '';
                if ($layout === 'steps') {
                    $base = $y + $px($size);
                    imagefilledellipse($im, self::X + 20, $base - (int) ($px($size) * 0.35), 42, 42, $ink);
                    $this->centred($im, 17, 'Bold', $white, self::X + 20, $base - (int) ($px($size) * 0.35) + 8, (string) ($i + 1));
                    $y = $this->wrap($im, $size, 'Regular', $body, self::X + 62, $base, $p, $maxW - 62) + 26;
                } elseif ($layout === 'mistakes') {
                    $top = $y;
                    $bottom = $top + ($detail === '' ? 54 : 82);
                    $this->roundRect($im, self::X, $top, self::X + $maxW, $bottom, 12, $white);
                    imagefilledellipse($im, self::X + 36, (int) (($top + $bottom) / 2), 40, 40, $c('#FBE3D3'));
                    $this->centred($im, 18, 'Bold', $c('#B4561A'), self::X + 36, (int) (($top + $bottom) / 2) + 8, 'x');
                    $this->text($im, 19, 'Medium', $ink, self::X + 74, $top + 34, $this->fit($p, 19, 'Medium', $maxW - 96));
                    $detail !== '' && $this->text($im, 16, 'Medium', $green, self::X + 74, $top + 66, $this->fit($detail, 16, 'Medium', $maxW - 96));
                    $y = $bottom + 14;
                } elseif ($layout === 'check') {
                    $right = $reveal && ($scene['answer'] ?? -1) === $i;
                    $top = $y;
                    $this->roundRect($im, self::X, $top, self::X + $maxW, $top + 60, 12, $right ? $c('#E3F4EE') : $white);
                    if ($right) {
                        imagesetthickness($im, 3);
                        imagerectangle($im, self::X + 1, $top + 1, self::X + $maxW - 1, $top + 59, $green);
                        imagesetthickness($im, 1);
                    }
                    $this->text($im, 20, 'Bold', $green, self::X + 24, $top + 40, chr(65 + $i));
                    $this->text($im, 20, 'Regular', $ink, self::X + 66, $top + 40, $this->fit($p, 20, 'Regular', $maxW - 86));
                    $y = $top + 76;
                } else {
                    $base = $y + $px($size);
                    imagefilledrectangle($im, self::X, $base - 16, self::X + 12, $base - 4, $green);
                    $y = $this->wrap($im, $size, 'Regular', $body, self::X + 34, $base, $p, $maxW - 34);
                    if ($detail !== '') {
                        $y = $this->wrap($im, 17, 'Medium', $green, self::X + 34, $y + $px(17) + 8, $detail, $maxW - 34);
                    }
                    $y += 26;
                }
            }
        }
        $this->text($im, 14, 'Medium', $bleed ? $white : $muted, self::X, self::H - 30, $this->fit($footer, 14, 'Medium', 900));
        if (is_string($opt['credit'] ?? null) && $opt['credit'] !== '') {
            $cx = $bleed ? self::W - 60 : self::PANEL['x'] + self::PANEL['w'];
            $cw = $this->width(11, 'Regular', $opt['credit']);
            $this->text($im, 11, 'Regular', $bleed ? $white : $muted, $cx - $cw, $bleed ? self::H - 52 : self::PANEL['y'] + self::PANEL['h'] + 20, $opt['credit']);
        }
        $this->text($im, 14, 'Medium', $bleed ? $white : $muted, self::W - 90, self::H - 30, "{$number} / {$total}");

        ob_start();
        imagepng($im, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        return $png;
    }

    /** Static slides (no ffmpeg): the picture in its panel, or filling the slide behind a title. */
    private function paste(GdImage $im, string $file, bool $bleed): void
    {
        $src = @imagecreatefromstring((string) file_get_contents($file));
        if (! $src instanceof GdImage) {
            return;
        }
        [$dx, $dy, $dw, $dh] = $bleed ? [0, 0, self::W, self::H] : [self::PANEL['x'], self::PANEL['y'], self::PANEL['w'], self::PANEL['h']];
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($dw / $sw, $dh / $sh); // cover the box, cropping the middle
        $cw = (int) ($dw / $scale);
        $ch = (int) ($dh / $scale);
        imagecopyresampled($im, $src, $dx, $dy, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $dw, $dh, $cw, $ch);
        imagedestroy($src);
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
