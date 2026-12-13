<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Learning\ContentAssets;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\User;
use App\Programmes\PilotLive;
use App\Tenancy\TenantContext;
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

/**
 * Makes a lesson's presenter video (Sprint W4.1): starts it at HeyGen or Synthesia (Sprint A2), checks back every minute (videos take a few
 * minutes), then stores it as a content asset and puts it in the lesson draft's avatar block. HQ publishes the
 * lesson as usual afterwards (in a pilot programme a live lesson is published again at once); until then learners
 * keep seeing the animated narrator.
 */
final class MakeAvatarVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Each run does one step. Waiting for the service is a NEW job carrying the video's id (13 Dec 2026: release()
     * re-queued the original payload without the id, so every retry started another paid video).
     */
    public int $tries = 1;

    /** Checks at most this many times, a minute apart, before giving up. */
    public const MAX_POLLS = 60;

    public function __construct(public readonly string $activityId, public readonly string $blockId, public readonly string $actorId, public ?string $videoId = null, public int $polls = 0) {}

    public static function statusKey(string $activityId, string $blockId): string
    {
        return "avatar-video:{$activityId}:{$blockId}";
    }

    /** @return array{status: string, at: string, error?: string}|null what HQ sees on the block: making, ready or failed */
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
        self::dispatch($this->activityId, $this->blockId, $this->actorId, $this->videoId, $this->polls + 1)->delay(60);
    }

    public function handle(AvatarVideos $heygen, TenantContext $context, ContentAssets $assets, LessonStudio $studio, AuditLogger $audit): void
    {
        $context->runAs(null, function () use ($heygen, $assets, $studio, $audit): void {
            $a = Activity::query()->find($this->activityId);
            $actor = User::query()->find($this->actorId);
            $block = $a === null ? null : collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('id', $this->blockId);
            if ($a === null || $actor === null || ($block['type'] ?? '') !== 'avatar') {
                return;
            }
            try {
                if ($this->videoId === null) {
                    $this->videoId = $heygen->start((string) $block['script'], (string) $block['presenter']);
                    $this->mark('making');
                    $this->later();

                    return;
                }
                $s = $heygen->status($this->videoId);
            } catch (\Throwable $e) {
                Log::warning('Avatar video failed', ['activity' => $a->id, 'block' => $this->blockId, 'error' => $e->getMessage()]);
                $this->mark('failed', $e->getMessage());

                return;
            }
            if ($s['status'] === 'failed') {
                Log::warning('Avatar video failed', ['activity' => $a->id, 'block' => $this->blockId]);
                $this->mark('failed', 'The video service could not make this video. Check the presenter and the script, then make it again.');

                return;
            }
            if ($s['status'] !== 'completed' || $s['url'] === null) {
                $this->polls >= self::MAX_POLLS ? $this->mark('failed', 'The video took over an hour. Check it in your video service, then make it again.') : $this->later();

                return;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'avatar');
            Http::timeout(120)->sink((string) $tmp)->get((string) $s['url']);
            $asset = $assets->store(new UploadedFile((string) $tmp, "avatar-{$this->blockId}.mp4", 'video/mp4', null, true), 'video', $actor);
            @unlink((string) $tmp);
            $draft = LessonStudio::draftOf($a);
            $blocks = array_map(fn ($b) => $b['id'] === $this->blockId ? ['video_asset_id' => $asset->id] + $b : $b, $draft['blocks']);
            $a = $studio->save($a, ['blocks' => $blocks], $actor);
            $audit->record('activities.avatar_made', $a, null, ['block' => $this->blockId, 'asset' => $asset->id], $actor);
            // 13 Dec 2026: in a pilot programme a live lesson shows its new video straight away.
            if ($a->status === Activity::PUBLISHED && PilotLive::allows($a)) {
                try {
                    $studio->publish($a, $actor);
                } catch (ValidationException $e) {
                    Log::info('Presenter video made; the lesson could not be published again', ['activity' => $a->id, 'errors' => $e->errors()]);
                }
            }
            $this->mark('ready');
        }, platform: true);
    }
}
