<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * V-2: "Write all scripts": the AI writes one lesson's classroom script in the background. While it runs, the
 * lesson shows "being written" on the programme's Classroom videos tab.
 */
final class WriteClassroomScript implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public readonly string $activityId, public readonly string $presenter, public readonly string $actorId) {}

    public static function start(string $activityId, string $presenter, string $actorId): void
    {
        Cache::put(self::key($activityId), now()->toIso8601String(), now()->addMinutes(20));
        self::dispatch($activityId, $presenter, $actorId);
    }

    public static function writing(string $activityId): bool
    {
        return Cache::has(self::key($activityId));
    }

    private static function key(string $activityId): string
    {
        return "classroom-script:{$activityId}";
    }

    public function handle(TenantContext $context, LessonStudio $studio): void
    {
        $context->runAs(null, function () use ($studio): void {
            $a = Activity::query()->find($this->activityId);
            $actor = User::query()->find($this->actorId);
            try {
                if ($a !== null && $actor !== null) {
                    $studio->writeClassroom($a, $this->presenter, $actor);
                }
            } catch (\Throwable $e) {
                Log::warning('Classroom script not written', ['activity' => $this->activityId, 'error' => $e->getMessage()]);
            } finally {
                Cache::forget(self::key($this->activityId));
            }
        }, platform: true);
    }
}
