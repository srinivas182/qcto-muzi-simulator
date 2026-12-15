<?php

declare(strict_types=1);

namespace App\Video;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * V-3: a slide as a short moving clip instead of a still. The picture slowly zooms (in its panel, or behind a
 * title), and the points appear one by one in step with what the presenter says (spread over the scene's spoken
 * length). HeyGen then fits the clip to the presenter's voice ("fit_to_scene"), so the reveal stays in step.
 * Made on our own server with ffmpeg; costs nothing. Without ffmpeg, the caller falls back to a still slide.
 */
final class SlideClips
{
    public const FPS = 25;

    public function __construct(private readonly SlideRenderer $slides) {}

    public static function available(): bool
    {
        try {
            $p = new Process(['ffmpeg', '-version']);
            $p->setTimeout(10)->run();

            return $p->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Seconds the clip lasts: the spoken length of the scene (about 2.3 words a second) plus a breath.
     *
     * @param  array{say: string}  $scene
     */
    public static function seconds(array $scene): float
    {
        return max(4.0, str_word_count($scene['say']) / ClassroomVideos::WORDS_PER_SECOND + 1.0);
    }

    /**
     * The points' appearance times (seconds): the title first, then each point spread over the scene.
     *
     * @param  array{layout: string, points: list<string>}  $scene
     * @return list<float> one start time per state: state k shows k points
     */
    public static function reveals(array $scene, float $duration): array
    {
        $n = count($scene['points']);
        if ($n === 0 || in_array($scene['layout'], ['title', 'check'], true)) {
            return [0.0];
        }
        $times = [0.0];
        for ($i = 0; $i < $n; $i++) {
            $times[] = round($duration * (0.06 + 0.8 * $i / $n), 2);
        }

        return $times;
    }

    /**
     * Renders the clip to an MP4 file; returns its path, or null when ffmpeg fails.
     *
     * @param  array{kind: string, layout: string, title: string, points: list<string>, details: list<string>, say: string, answer?: int}  $scene
     */
    public function make(array $scene, string $footer, int $number, int $total, bool $reveal, ?string $picture, ?string $credit): ?string
    {
        $dir = sys_get_temp_dir().'/clip-'.bin2hex(random_bytes(6));
        @mkdir($dir);
        $d = self::seconds($scene);
        $times = self::reveals($scene, $d);
        $bleed = $picture !== null && $scene['layout'] === 'title';
        $inputs = [];
        $states = [];
        foreach ($times as $k => $t) {
            $png = "{$dir}/s{$k}.png";
            file_put_contents($png, $this->slides->render($scene, $footer, $number, $total, $reveal && $k === count($times) - 1,
                ['overlay' => true, 'has_picture' => $picture !== null, 'shown' => count($times) === 1 ? PHP_INT_MAX : $k, 'credit' => $credit]));
            $states[] = $png;
        }
        $frames = (int) ceil($d * self::FPS);
        [$w, $h, $x, $y] = $bleed ? [SlideRenderer::W, SlideRenderer::H, 0, 0] : [SlideRenderer::PANEL['w'], SlideRenderer::PANEL['h'], SlideRenderer::PANEL['x'], SlideRenderer::PANEL['y']];
        $filters = ['color=c=0xEDF1F3:s='.SlideRenderer::W.'x'.SlideRenderer::H.':r='.self::FPS.':d='.round($d, 2).'[bg]'];
        $last = '[bg]';
        $args = ['ffmpeg', '-y', '-loglevel', 'error'];
        $i = 0;
        if ($picture !== null) {
            $args = [...$args, '-i', $picture];
            // Cover the box, then a slow zoom (Ken Burns) over the whole scene.
            $filters[] = "[0:v]scale={$w}*2:{$h}*2:force_original_aspect_ratio=increase,crop={$w}*2:{$h}*2,"
                ."zoompan=z='min(1+0.10*on/{$frames},1.10)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$frames}:s={$w}x{$h}:fps=".self::FPS.'[pic]';
            $filters[] = "{$last}[pic]overlay={$x}:{$y}:shortest=1[b0]";
            $last = '[b0]';
            $i = 1;
        }
        foreach ($states as $k => $png) {
            $args = [...$args, '-loop', '1', '-t', (string) round($d, 2), '-i', $png];
            $from = $times[$k];
            $to = $times[$k + 1] ?? $d + 1;
            $out = "[v{$k}]";
            $filters[] = "{$last}[".($i + $k).":v]overlay=0:0:enable='between(t,{$from},{$to})'{$out}";
            $last = $out;
        }
        $args = [...$args, '-filter_complex', implode(';', $filters), '-map', $last, '-t', (string) round($d, 2), '-r', (string) self::FPS,
            '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '26', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-an', "{$dir}/clip.mp4"];
        try {
            $p = new Process($args);
            $p->setTimeout(300)->run();
            $ok = $p->isSuccessful() && is_file("{$dir}/clip.mp4") && filesize("{$dir}/clip.mp4") > 1000;
        } catch (Throwable) {
            $ok = false;
        }
        foreach ($states as $png) {
            @unlink($png);
        }

        return $ok ? "{$dir}/clip.mp4" : null;
    }
}
