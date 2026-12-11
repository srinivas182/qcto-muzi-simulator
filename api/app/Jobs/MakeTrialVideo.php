<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Avatar\PresenterTrials;
use App\Learning\ContentAssets;
use App\Models\PresenterTrial;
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
 * Sprint A3: makes one side of a presenter trial at one service: starts the video, checks back every minute, then
 * stores it as a content asset. Only the topic's script goes to the service.
 */
final class MakeTrialVideo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 30;

    public function __construct(public readonly string $trialId, public readonly string $provider, public readonly string $actorId, public ?string $ref = null) {}

    public function handle(AvatarVideos $videos, PresenterTrials $trials, TenantContext $context, ContentAssets $assets, AuditLogger $audit): void
    {
        $context->runAs(null, function () use ($videos, $trials, $assets, $audit): void {
            $trial = PresenterTrial::query()->find($this->trialId);
            $actor = User::query()->find($this->actorId);
            if ($trial === null || $actor === null) {
                return;
            }
            try {
                if ($this->ref === null) {
                    $this->ref = $videos->startWith($this->provider, $trial->script, $trial->presenter);
                    $trials->setSide($trial, $this->provider, ['status' => 'making', 'ref' => $this->ref]);
                    $this->release(60);

                    return;
                }
                $s = $videos->status($this->ref);
            } catch (\Throwable $e) {
                Log::warning('Presenter trial video failed', ['trial' => $trial->id, 'service' => $this->provider, 'error' => $e->getMessage()]);
                $trials->setSide($trial, $this->provider, ['status' => 'failed']);

                return;
            }
            if ($s['status'] === 'failed') {
                $trials->setSide($trial, $this->provider, ['status' => 'failed', 'ref' => $this->ref]);

                return;
            }
            if ($s['status'] !== 'completed' || $s['url'] === null) {
                $this->release(60);

                return;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'trial');
            Http::timeout(120)->sink((string) $tmp)->get((string) $s['url']);
            $asset = $assets->store(new UploadedFile((string) $tmp, "trial-{$this->provider}.mp4", 'video/mp4', null, true), 'video', $actor);
            @unlink((string) $tmp);
            $trials->setSide($trial, $this->provider, ['status' => 'ready', 'ref' => $this->ref, 'asset_id' => $asset->id]);
            $audit->record('avatar.trial_made', $trial, null, ['service' => $this->provider], $actor);
        }, platform: true);
    }

    public function failed(): void
    {
        $trial = PresenterTrial::query()->find($this->trialId);
        if ($trial !== null) {
            app(PresenterTrials::class)->setSide($trial, $this->provider, ['status' => 'failed', 'ref' => $this->ref]);
        }
    }
}
