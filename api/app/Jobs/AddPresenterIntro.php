<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\User;
use App\Programmes\PilotLive;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One lesson's presenter intro and video (13 Dec 2026). If the lesson has no presenter block, the AI writes the intro
 * from the lesson and it is put at the top (a block with no words gets them too); in a pilot programme the lesson is
 * published again so learners see the intro straight away (the narrator speaks it until the video is ready). Then the
 * video is started; MakeAvatarVideo publishes it in a pilot programme when it is made.
 * Safe to run twice: an intro that is there is kept, and a video already made or being made is not started again.
 */
final class AddPresenterIntro implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public readonly string $activityId, public readonly string $actorId) {}

    /** True when the lesson has no presenter video made or being made. */
    public static function needsVideo(Activity $a): bool
    {
        $block = collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('type', 'avatar');
        if (! is_array($block)) {
            return true;
        }

        return empty($block['video_asset_id']) && (MakeAvatarVideo::statusOf($a->id, (string) $block['id'])['status'] ?? null) !== 'making';
    }

    public function handle(TenantContext $context, LessonStudio $studio, AvatarVideos $videos, AuditLogger $audit): void
    {
        $context->runAs(null, function () use ($studio, $videos, $audit): void {
            $a = Activity::query()->find($this->activityId);
            $actor = User::query()->find($this->actorId);
            if ($a === null || $actor === null || $a->kind !== Activity::LESSON || ! self::needsVideo($a)) {
                return;
            }
            $blocks = LessonStudio::draftOf($a)['blocks'];
            $at = collect($blocks)->search(fn (array $b) => $b['type'] === 'avatar');
            if ($at === false || trim((string) ($blocks[$at]['script'] ?? '')) === '') {
                $presenter = $at === false ? 'thandi' : (string) ($blocks[$at]['presenter'] ?? 'thandi');
                $script = $studio->avatarScript($a, $presenter);
                if ($at === false) {
                    array_unshift($blocks, ['id' => Str::lower(Str::random(8)), 'type' => 'avatar', 'script' => $script, 'presenter' => $presenter]);
                    $at = 0;
                } else {
                    $blocks[$at]['script'] = $script;
                }
                $a = $studio->save($a, ['blocks' => $blocks], $actor);
                $audit->record('activities.avatar_script_drafted', $a, null, ['launch' => true], $actor);
                if ($a->status === Activity::PUBLISHED && PilotLive::allows($a)) {
                    try {
                        $a = $studio->publish($a, $actor);
                    } catch (ValidationException $e) {
                        Log::info('Presenter intro saved; the lesson could not be published again', ['activity' => $a->id, 'errors' => $e->errors()]);
                    }
                }
            }
            $id = (string) LessonStudio::draftOf($a)['blocks'][$at]['id'];
            if ($videos->configured()) {
                Cache::put(MakeAvatarVideo::statusKey($a->id, $id), ['status' => 'making', 'at' => now()->toIso8601String()], now()->addDays(7));
                MakeAvatarVideo::dispatch($a->id, $id, $actor->id);
            }
        }, platform: true);
    }
}
