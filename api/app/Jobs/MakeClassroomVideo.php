<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Audit\AuditLogger;
use App\Avatar\HeyGen;
use App\Learning\ContentAssets;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\User;
use App\Programmes\PilotLive;
use App\Tenancy\TenantContext;
use App\Video\ClassroomVideos;
use App\Video\SlideClips;
use App\Video\SlidePictures;
use App\Video\SlideRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/**
 * V-1: makes a lesson's classroom video in one go. Draws every slide, uploads them to HeyGen, starts one HeyGen
 * "studio" video (presenter scenes on camera, slide scenes with the presenter's voice), checks back every minute,
 * then stores the MP4 with the lesson and puts it in the classroom block, with its length and real cost. In a pilot
 * programme a live lesson is published again at once, so learners see it without anyone clicking Publish.
 */
final class MakeClassroomVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** One step per run; waiting is a new job carrying the video id, so a retry never pays for a second video. */
    public int $tries = 1;

    /** V-3: drawing the moving slides and pictures takes a few minutes for a 10-minute lesson. */
    public int $timeout = 1700;

    /** A long video can take a while: checks for up to three hours. */
    public const MAX_POLLS = 180;

    /** A classroom video is long: up to 500 MB (720p, about 15 minutes at most). */
    public const MAX_KB = 512000;

    public function __construct(public readonly string $activityId, public readonly string $blockId, public readonly string $actorId,
        public ?string $videoId = null, public int $polls = 0, public ?float $balanceBefore = null, public ?float $estimate = null) {}

    public static function statusKey(string $activityId, string $blockId): string
    {
        return "classroom-video:{$activityId}:{$blockId}";
    }

    /** @return array{status: string, at: string, error?: string}|null */
    public static function statusOf(string $activityId, string $blockId): ?array
    {
        $s = Cache::get(self::statusKey($activityId, $blockId));

        return is_array($s) ? $s : null;
    }

    private function mark(string $status, ?string $error = null): void
    {
        $prev = self::statusOf($this->activityId, $this->blockId);
        Cache::put(self::statusKey($this->activityId, $this->blockId), ['status' => $status, 'at' => $status === 'making' && $prev !== null && $prev['status'] === 'making' ? $prev['at'] : now()->toIso8601String()]
            + ($error === null ? [] : ['error' => $error]), now()->addDays(7));
    }

    private function later(): void
    {
        self::dispatch($this->activityId, $this->blockId, $this->actorId, $this->videoId, $this->polls + 1, $this->balanceBefore, $this->estimate)->delay(60);
    }

    public function handle(HeyGen $heygen, SlideRenderer $slides, TenantContext $context, ContentAssets $assets, LessonStudio $studio, AuditLogger $audit, ClassroomVideos $videos, SlidePictures $pictures, SlideClips $clips): void
    {
        $context->runAs(null, function () use ($heygen, $slides, $assets, $studio, $audit, $videos, $pictures, $clips): void {
            $a = Activity::query()->find($this->activityId);
            $actor = User::query()->find($this->actorId);
            $block = $a === null ? null : collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('id', $this->blockId);
            if ($a === null || $actor === null || ($block['type'] ?? '') !== 'classroom') {
                return;
            }
            try {
                if ($this->videoId === null) {
                    $this->balanceBefore = $this->balanceUsd($heygen);
                    $this->estimate = (float) $videos->estimate((array) $block['scenes'], (string) ($block['presenter'] ?? 'thandi'))['cost'];
                    $this->videoId = $heygen->startStudio($this->scenes($heygen, $slides, $pictures, $clips, $a, $block), $a->title);
                    $this->mark('making');
                    $this->later();

                    return;
                }
                $s = $heygen->status($this->videoId);
            } catch (\Throwable $e) {
                Log::warning('Classroom video failed', ['activity' => $a->id, 'block' => $this->blockId, 'error' => $e->getMessage()]);
                $this->mark('failed', $e->getMessage());

                return;
            }
            if ($s['status'] === 'failed') {
                $this->mark('failed', 'HeyGen could not make this video'.(is_string($s['error']) && $s['error'] !== '' ? ': '.mb_substr($s['error'], 0, 200) : '.').' Check the presenter in HQ Settings, then make it again.');

                return;
            }
            if ($s['status'] !== 'completed' || ! is_string($s['url']) || $s['url'] === '') {
                $this->polls >= self::MAX_POLLS ? $this->mark('failed', 'The video took over three hours. Check it in HeyGen, then make it again.') : $this->later();

                return;
            }
            $tmp = (string) tempnam(sys_get_temp_dir(), 'classroom');
            Http::timeout(600)->sink($tmp)->get($s['url']);
            $asset = $assets->store(new UploadedFile($tmp, "classroom-{$this->blockId}.mp4", 'video/mp4', null, true), 'video', $actor, self::MAX_KB);
            $low = $this->lowData($tmp, $assets, $actor);
            $captions = $this->captions($s['subtitles'] ?? null, $assets, $actor);
            @unlink($tmp);
            $after = $this->balanceUsd($heygen);
            $cost = $this->balanceBefore !== null && $after !== null && $this->balanceBefore >= $after ? round($this->balanceBefore - $after, 2) : null;
            $cost !== null && $this->estimate !== null && $videos->learn($this->estimate, $cost, $actor);
            $seconds = is_numeric($s['duration']) ? (int) round((float) $s['duration']) : null;
            $draft = LessonStudio::draftOf($a);
            $blocks = array_map(fn ($b) => $b['id'] === $this->blockId ? ['video_asset_id' => $asset->id, 'seconds' => $seconds, 'low_asset_id' => $low, 'captions_asset_id' => $captions] + $b : $b, $draft['blocks']);
            $a = $studio->save($a, ['blocks' => $blocks], $actor);
            $audit->record('activities.classroom_video_made', $a, null, ['block' => $this->blockId, 'asset' => $asset->id, 'seconds' => $seconds, 'cost_usd' => $cost, 'estimate_usd' => $this->estimate], $actor);
            if ($a->status === Activity::PUBLISHED && PilotLive::allows($a)) {
                try {
                    $studio->publish($a, $actor);
                } catch (ValidationException $e) {
                    Log::info('Classroom video made; the lesson could not be published again', ['activity' => $a->id, 'errors' => $e->errors()]);
                }
            }
            Cache::put(self::statusKey($this->activityId, $this->blockId), ['status' => 'ready', 'at' => now()->toIso8601String(), 'cost' => $cost], now()->addDays(30));
        }, platform: true);
    }

    /**
     * V-2: a low-data copy (360p, about 4 MB a minute less) for learners on data saver. Needs ffmpeg on the server;
     * without it, or if it fails, learners on data saver get the normal video when they tap play.
     */
    private function lowData(string $mp4, ContentAssets $assets, User $actor): ?string
    {
        $out = $mp4.'-360.mp4';
        $cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-i', $mp4, '-vf', 'scale=-2:360', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '30',
            '-c:a', 'aac', '-b:a', '64k', '-ac', '1', '-movflags', '+faststart', $out];
        try {
            $p = new Process($cmd);
            $p->setTimeout(900)->run();
            if (! $p->isSuccessful() || ! is_file($out) || filesize($out) < 1000) {
                return null;
            }

            return $assets->store(new UploadedFile($out, "classroom-{$this->blockId}-360.mp4", 'video/mp4', null, true), 'video', $actor, self::MAX_KB)->id;
        } catch (\Throwable $e) {
            Log::info('Classroom video: no low-data copy', ['error' => $e->getMessage()]);

            return null;
        } finally {
            @unlink($out);
        }
    }

    /** V-2: HeyGen's subtitles (SRT) as WebVTT captions, stored with the lesson. */
    private function captions(mixed $url, ContentAssets $assets, User $actor): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            return null;
        }
        try {
            $srt = (string) Http::timeout(60)->get($url)->body();
            $vtt = self::toVtt($srt);
            if ($vtt === null) {
                return null;
            }
            $tmp = (string) tempnam(sys_get_temp_dir(), 'vtt');
            file_put_contents($tmp, $vtt);
            $id = $assets->store(new UploadedFile($tmp, "classroom-{$this->blockId}.vtt", 'text/vtt', null, true), 'caption', $actor)->id;
            @unlink($tmp);

            return $id;
        } catch (\Throwable $e) {
            Log::info('Classroom video: no captions', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** SRT to WebVTT: a header, and commas to dots in the times. Null when there are no cues. */
    public static function toVtt(string $srt): ?string
    {
        $srt = str_replace("\r", '', trim($srt));
        if (str_starts_with($srt, 'WEBVTT')) {
            return $srt."\n";
        }
        $body = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $srt) ?? '';

        return str_contains($body, '-->') ? "WEBVTT\n\n".$body."\n" : null;
    }

    private function balanceUsd(HeyGen $heygen): ?float
    {
        try {
            $b = $heygen->balance();
        } catch (\Throwable) {
            return null;
        }

        return $b !== null && $b['currency'] === 'usd' ? $b['amount'] : null;
    }

    /**
     * HeyGen scenes. Presenter scenes are the avatar on camera. V-3: each slide gets a real picture (a stock photo, or
     * one drawn by AI when stock has none) and becomes a short moving clip (the picture zooms slowly, the points
     * appear as they are said) that HeyGen fits to the presenter's voice; without ffmpeg it is a still slide.
     * Only lesson content goes to HeyGen, Pexels and the picture service.
     *
     * @param  array<string, mixed>  $block
     * @return list<array<string, mixed>>
     */
    private function scenes(HeyGen $heygen, SlideRenderer $slides, SlidePictures $pictures, SlideClips $clips, Activity $a, array $block): array
    {
        [$avatar, $voice] = $heygen->look((string) ($block['presenter'] ?? 'thandi'));
        $engine = $heygen->classroomEngine($avatar);
        $programme = $a->version->programme->title;
        $footer = 'Julo Code Simulators · '.$programme.' · '.$a->title;
        $all = (array) $block['scenes'];
        $moving = SlideClips::available();
        $out = [];
        $temp = [];
        try {
            foreach ($all as $i => $scene) {
                if ($scene['kind'] === 'presenter') {
                    $out[] = ['type' => 'avatar_video', 'input' => ['type' => 'avatar', 'avatar_id' => $avatar, 'voice_id' => $voice, 'script' => $scene['say'], 'engine' => ['type' => $engine]]];

                    continue;
                }
                // A check's answer scene shows the right answer marked (the scene before it asked the question).
                $reveal = $scene['layout'] === 'check' && $i > 0 && ($all[$i - 1]['layout'] ?? '') === 'check' && ($all[$i - 1]['title'] ?? '') === $scene['title'];
                $pic = $scene['layout'] === 'check' ? null : $pictures->find((string) ($scene['picture'] ?? $scene['title']), $programme);
                $pic !== null && $temp[] = $pic['file'];
                $clip = $moving ? $clips->make($scene, $footer, $i + 1, count($all), $reveal, $pic['file'] ?? null, $pic['credit'] ?? null) : null;
                if ($clip !== null) {
                    $temp[] = $clip;
                    $asset = $heygen->uploadAsset((string) file_get_contents($clip), "slide-{$this->blockId}-{$i}.mp4", 'video/mp4');
                    $out[] = ['type' => 'video', 'source' => ['type' => 'asset_id', 'asset_id' => $asset], 'script' => $scene['say'], 'voice_id' => $voice, 'playback' => ['mode' => 'fit_to_scene']];

                    continue;
                }
                $png = $slides->render($scene, $footer, $i + 1, count($all), $reveal, ['picture' => $pic['file'] ?? null, 'credit' => $pic['credit'] ?? null]);
                $asset = $heygen->uploadImage($png, "slide-{$this->blockId}-{$i}.png");
                $out[] = ['type' => 'image', 'source' => ['type' => 'asset_id', 'asset_id' => $asset], 'script' => $scene['say'], 'voice_id' => $voice];
            }
        } finally {
            foreach ($temp as $f) {
                @unlink($f);
                str_ends_with($f, '/clip.mp4') && @rmdir(dirname($f));
            }
        }

        return $out;
    }
}
