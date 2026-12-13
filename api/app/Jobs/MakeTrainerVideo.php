<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Avatar\AvatarVideos;
use App\Learning\ContentAssets;
use App\Learning\LessonContent;
use App\Models\AcademyPresenter;
use App\Models\Activity;
use App\Models\PresenterVideo;
use App\Models\Tenant;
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
 * Sprint A4: makes one lesson intro with an academy's trainer presenter: starts the video at the service, checks
 * back every minute, then stores it. Stops quietly if the trainer withdrew consent meanwhile. Only the script goes
 * to the service.
 */
final class MakeTrainerVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** One step per run; waiting is a new job carrying the video's ref (13 Dec 2026: release() lost it and re-started). */
    public int $tries = 1;

    public function __construct(public readonly string $videoId, public readonly string $tenantId, public ?string $ref = null, public int $polls = 0) {}

    private function later(): void
    {
        self::dispatch($this->videoId, $this->tenantId, $this->ref, $this->polls + 1)->delay(60);
    }

    public function handle(AvatarVideos $videos, TenantContext $context, ContentAssets $assets): void
    {
        $tenant = $context->runAs(null, fn () => Tenant::query()->find($this->tenantId), platform: true);
        if (! $tenant instanceof Tenant) {
            return;
        }
        $context->runAs($tenant, function () use ($videos, $assets): void {
            $video = PresenterVideo::query()->find($this->videoId);
            $presenter = $video === null ? null : AcademyPresenter::query()->find($video->presenter_id);
            if ($video === null || $presenter === null || ! $presenter->isActive() || $presenter->look === null) {
                return; // withdrawn or expired meanwhile: nothing more is sent to the service
            }
            try {
                if ($this->ref === null) {
                    $activity = Activity::query()->findOrFail($video->activity_id);
                    $block = collect(LessonContent::localise($activity->content ?? [], 'en'))->firstWhere('id', $video->block_id);
                    $script = trim((string) ($block['script'] ?? ''));
                    if ($script === '' || sha1($script) !== $video->script_hash) {
                        $video->delete(); // the script changed since: a new assignment makes the new version

                        return;
                    }
                    $this->ref = $videos->startLook((string) $presenter->service, $script, $presenter->look);
                    $video->forceFill(['ref' => $this->ref])->save();
                    $this->later();

                    return;
                }
                $s = $videos->status($this->ref);
            } catch (\Throwable $e) {
                Log::warning('Trainer presenter video failed', ['video' => $video->id, 'error' => $e->getMessage()]);
                $video->forceFill(['status' => 'failed'])->save();

                return;
            }
            if ($s['status'] === 'failed') {
                $video->forceFill(['status' => 'failed'])->save();

                return;
            }
            if ($s['status'] !== 'completed' || $s['url'] === null) {
                $this->polls >= MakeAvatarVideo::MAX_POLLS ? $video->forceFill(['status' => 'failed'])->save() : $this->later();

                return;
            }
            $actor = User::query()->find($presenter->created_by) ?? throw new \RuntimeException('The academy user who added the trainer is gone.');
            $tmp = (string) tempnam(sys_get_temp_dir(), 'trainer');
            Http::timeout(120)->sink($tmp)->get((string) $s['url']);
            $asset = $assets->store(new UploadedFile($tmp, 'trainer-intro.mp4', 'video/mp4', null, true), 'video', $actor);
            @unlink($tmp);
            $video->forceFill(['status' => 'ready', 'asset_id' => $asset->id])->save();
        });
    }

    public function failed(): void
    {
        app(TenantContext::class)->runAs(null, fn () => PresenterVideo::query()->whereKey($this->videoId)->update(['status' => 'failed']), platform: true);
    }
}
