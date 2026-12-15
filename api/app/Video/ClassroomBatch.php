<?php

declare(strict_types=1);

namespace App\Video;

use App\Jobs\MakeClassroomVideo;
use App\Jobs\WriteClassroomScript;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * V-2: classroom videos for a whole programme in one go. HQ sees every lesson of the published version with its
 * video's state (no script, script written, being written, being made, ready, failed), the total length and cost of
 * the videos still to make, and HeyGen's live balance. "Write all scripts" queues the AI for every lesson without a
 * script; "Make all videos" starts every video that has a script and none yet, only when the balance covers them all.
 */
final class ClassroomBatch
{
    public function __construct(private readonly ClassroomVideos $videos) {}

    /** @return array<string, mixed> */
    public function overview(Programme $programme): array
    {
        $rows = [];
        $todo = [];
        foreach ($this->lessons($programme) as $a) {
            $block = $this->block($a);
            $status = $block === null ? null : MakeClassroomVideo::statusOf($a->id, (string) $block['id']);
            $scenes = (array) ($block['scenes'] ?? []);
            $state = match (true) {
                WriteClassroomScript::writing($a->id) => 'writing',
                ($status['status'] ?? null) === 'making' => 'making',
                $block !== null && ! empty($block['video_asset_id']) => 'ready',
                ($status['status'] ?? null) === 'failed' => 'failed',
                $scenes !== [] => 'script',
                default => 'none',
            };
            $e = $scenes === [] ? null : $this->videos->estimate($scenes, (string) ($block['presenter'] ?? 'thandi'));
            if ($e !== null && in_array($state, ['script', 'failed'], true)) {
                $todo[] = $e;
            }
            $rows[] = ['id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'state' => $state, 'seconds' => $state === 'ready' ? ($block['seconds'] ?? null) : ($e['seconds'] ?? null),
                'cost' => $e['cost'] ?? null, 'error' => $state === 'failed' ? ($status['error'] ?? null) : null];
        }
        $seconds = (int) array_sum(array_column($todo, 'seconds'));
        $cost = round((float) array_sum(array_column($todo, 'cost')), 2);
        $check = $this->videos->balanceFor($cost);

        return ['lessons' => $rows, 'counts' => array_count_values(array_column($rows, 'state')),
            'to_make' => ['videos' => count($todo), 'seconds' => $seconds, 'cost' => $cost] + $check];
    }

    /** Queue the AI for every lesson that has no classroom script yet. @return int how many were queued */
    public function writeAll(Programme $programme, string $presenter, User $actor): int
    {
        $n = 0;
        foreach ($this->lessons($programme) as $a) {
            $block = $this->block($a);
            if (($block['scenes'] ?? []) !== [] || WriteClassroomScript::writing($a->id)) {
                continue;
            }
            WriteClassroomScript::start($a->id, $presenter, $actor->id);
            $n++;
        }

        return $n;
    }

    /** Start every video that has a script and none yet, when HeyGen's balance covers them all. @return int how many started */
    public function makeAll(Programme $programme, User $actor): int
    {
        $o = $this->overview($programme);
        if ($o['to_make']['videos'] === 0) {
            throw ValidationException::withMessages(['videos' => 'Every lesson with a script already has its video (or it is being made). Write the missing scripts first.']);
        }
        if (! $o['to_make']['enough']) {
            throw ValidationException::withMessages(['balance' => (string) ($o['to_make']['message'] ?? 'Your HeyGen balance is not sufficient.')]);
        }
        $n = 0;
        foreach ($this->lessons($programme) as $a) {
            $block = $this->block($a);
            if ($block === null || ($block['scenes'] ?? []) === [] || ! empty($block['video_asset_id'])) {
                continue;
            }
            $status = MakeClassroomVideo::statusOf($a->id, (string) $block['id']);
            if (($status['status'] ?? null) === 'making') {
                continue;
            }
            Cache::put(MakeClassroomVideo::statusKey($a->id, (string) $block['id']), ['status' => 'making', 'at' => now()->toIso8601String()], now()->addDays(7));
            MakeClassroomVideo::dispatch($a->id, (string) $block['id'], $actor->id);
            $n++;
        }

        return $n;
    }

    /** @return list<Activity> the lessons of the programme's published version, in order */
    private function lessons(Programme $programme): array
    {
        $version = $programme->published()->first();
        if ($version === null) {
            throw ValidationException::withMessages(['programme' => 'Publish the programme first.']);
        }

        return Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)
            ->where('status', '<>', 'retired')->orderBy('position')->get()->all();
    }

    /** @return array<string, mixed>|null */
    private function block(Activity $a): ?array
    {
        $b = collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('type', 'classroom');

        return is_array($b) ? $b : null;
    }
}
