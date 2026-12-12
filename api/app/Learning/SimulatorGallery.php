<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Programmes\SimulatorReviews;
use Illuminate\Support\Facades\DB;

/**
 * The Simulator gallery (Sprint C1.1): every programme's published simulators in one place, playable in practice
 * by HQ staff and provider admins without enrolling. Content only: no learner data, no results, nothing saved.
 */
final class SimulatorGallery
{
    public function __construct(private readonly SimulatorReviews $reviews) {}

    /**
     * @param  bool  $withReview  V1: HQ content staff also see each simulator's review status and open reports.
     * @return list<array<string, mixed>>
     */
    public function index(bool $withReview = false): array
    {
        $versions = ProgrammeVersion::query()->where('status', 'published')->get(['id', 'programme_id'])->keyBy('programme_id');
        $sims = Activity::query()->whereIn('programme_version_id', $versions->pluck('id'))->where('kind', Activity::SCENARIO)
            ->where('status', Activity::PUBLISHED)->orderBy('position')->get();
        $outcomes = DB::table('activity_outcomes')->whereIn('activity_id', $sims->pluck('id'))->orderBy('outcome_code')->get()->groupBy('activity_id');
        $review = $withReview ? $this->reviews->statuses($sims) : [];
        $sims = $sims->groupBy('programme_version_id');
        $kits = ScenarioContent::sceneKits();

        return Programme::query()->where('status', 'active')->orderBy('position')->get(['id', 'code', 'prefix', 'title', 'preview'])
            ->map(function (Programme $p) use ($versions, $sims, $kits, $outcomes, $review): array {
                $list = $sims->get($versions->get($p->id)?->id, collect());

                return ['code' => $p->code, 'prefix' => $p->prefix, 'title' => $p->title,
                    'simulators' => $list->map(fn (Activity $a) => [
                        'id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'summary' => $a->summary, 'minutes' => $a->minutes,
                        'scene' => (string) ($a->content['scene'] ?? ''), 'kit' => $kits[$a->content['scene'] ?? ''] ?? 'bench',
                        'variants' => count((array) ($a->content['variants'] ?? [])),
                        'outcomes' => $outcomes->get($a->id, collect())->pluck('outcome_code')->values()->all(),
                        // Honest about sign-off: only a named subject expert's review counts.
                        'reviewed_by' => $a->content['review']['en']['by'] ?? null,
                    ] + (isset($review[$a->id]) ? ['review' => $review[$a->id], 'preview' => $p->preview[$a->code] ?? null] : []))->values()->all()];
            })->values()->all();
    }

    /** @return array<string, mixed> */
    public function show(Activity $a, string $locale): array
    {
        abort_if($a->kind !== Activity::SCENARIO || $a->status !== Activity::PUBLISHED, 404);
        $served = $locale === 'en' || isset($a->content['review'][$locale]['by']) ? $locale : 'en';
        $content = ScenarioContent::localise($a->content ?? [], $locale);

        return [
            'id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'summary' => $a->summary, 'minutes' => $a->minutes,
            'locale' => $served, 'content' => $content, 'audio' => LearnContent::audio($content, $served),
            'programme' => $a->version->programme->only(['code', 'title']),
        ];
    }
}
