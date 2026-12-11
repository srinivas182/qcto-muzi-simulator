<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Learning\ContentAssets;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Makes a lesson's presenter video (Sprint W4.1): starts it at HeyGen or Synthesia (Sprint A2), checks back every minute (videos take a few
 * minutes), then stores it as a content asset and puts it in the lesson draft's avatar block. HQ publishes the
 * lesson as usual afterwards; until then learners keep seeing the animated narrator.
 */
final class MakeAvatarVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 30;

    public function __construct(public readonly string $activityId, public readonly string $blockId, public readonly string $actorId, public ?string $videoId = null) {}

    public function handle(AvatarVideos $heygen, TenantContext $context, ContentAssets $assets, LessonStudio $studio, AuditLogger $audit): void
    {
        $context->runAs(null, function () use ($heygen, $assets, $studio, $audit): void {
            $a = Activity::query()->find($this->activityId);
            $actor = User::query()->find($this->actorId);
            $block = $a === null ? null : collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('id', $this->blockId);
            if ($a === null || $actor === null || ($block['type'] ?? '') !== 'avatar') {
                return;
            }
            if ($this->videoId === null) {
                $this->videoId = $heygen->start((string) $block['script'], (string) $block['presenter']);
                $this->release(60);

                return;
            }
            $s = $heygen->status($this->videoId);
            if ($s['status'] !== 'completed' || $s['url'] === null) {
                if ($s['status'] === 'failed') {
                    Log::warning('Avatar video failed', ['activity' => $a->id, 'block' => $this->blockId]);
                    $this->fail(new \RuntimeException('The avatar service could not make the video.'));

                    return;
                }
                $this->release(60);

                return;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'avatar');
            Http::timeout(120)->sink((string) $tmp)->get((string) $s['url']);
            $asset = $assets->store(new UploadedFile((string) $tmp, "avatar-{$this->blockId}.mp4", 'video/mp4', null, true), 'video', $actor);
            @unlink((string) $tmp);
            $draft = LessonStudio::draftOf($a);
            $blocks = array_map(fn ($b) => $b['id'] === $this->blockId ? ['video_asset_id' => $asset->id] + $b : $b, $draft['blocks']);
            $studio->save($a, ['blocks' => $blocks], $actor);
            $audit->record('activities.avatar_made', $a, null, ['block' => $this->blockId, 'asset' => $asset->id], $actor);
        }, platform: true);
    }
}
