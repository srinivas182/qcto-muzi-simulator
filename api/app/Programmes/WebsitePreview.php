<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sprint C6a: what an academy's website may show of a programme before enrolment. HQ gives each simulator a level:
 *  - open: anyone plays it in practice mode, without signing up, and nothing is saved;
 *  - free: playable after a free sign-up (C6b);
 *  - no level: enrolled learners only (the default).
 * Only a simulator an expert has validated (V1) can be offered, and each skill family offers at most one open and two
 * free ones, so the paid programme stays worth enrolling for. A simulator that changes after validation drops off
 * the website until it is validated again. A programme in pilot go-live (PilotLive) may offer simulators before
 * validation.
 */
final class WebsitePreview
{
    public const OPEN = 'open';

    public const FREE = 'free';

    public const LEVELS = [self::OPEN, self::FREE];

    /** At most this many simulators per skill family at each level. */
    public const LIMITS = [self::OPEN => 1, self::FREE => 2];

    public function __construct(private readonly SimulatorReviews $reviews, private readonly AuditLogger $audit) {}

    /** The level HQ chose for a simulator, whether or not it is shown right now. */
    public function chosen(Activity $a): ?string
    {
        $level = $this->programmeOf($a)->preview[$a->code] ?? null;

        return in_array($level, self::LEVELS, true) ? $level : null;
    }

    /** HQ sets (or clears, with null) a simulator's website level. */
    public function set(Activity $a, ?string $level, User $actor): void
    {
        abort_if($a->kind !== Activity::SCENARIO || $a->status !== Activity::PUBLISHED, 404);
        $programme = $this->programmeOf($a);
        if ($level !== null) {
            if (! in_array($level, self::LEVELS, true)) {
                throw ValidationException::withMessages(['level' => 'Choose no sign-up, free sign-up or enrolled only.']);
            }
            if ($this->reviews->status($a)['status'] !== 'validated' && ! $programme->pilot_live) {
                throw ValidationException::withMessages(['level' => 'Only a simulator an expert has validated can be offered on the website.']);
            }
            $family = $this->familyOf($a);
            $same = $this->simulators($programme)->filter(fn (Activity $o) => $o->code !== $a->code && $this->familyOf($o) === $family
                && ($programme->preview[$o->code] ?? null) === $level)->count();
            if ($same >= self::LIMITS[$level]) {
                throw ValidationException::withMessages(['level' => $level === self::OPEN
                    ? 'This skill family already has a job anyone can try. Change that one first.'
                    : 'This skill family already has two jobs for free sign-up. Change one of those first.']);
            }
        }
        $before = $programme->preview[$a->code] ?? null;
        $preview = (array) $programme->preview;
        if ($level === null) {
            unset($preview[$a->code]);
        } else {
            $preview[$a->code] = $level;
        }
        $programme->forceFill(['preview' => $preview])->save();
        $this->audit->record('simulators.preview', $a, ['level' => [$before, $level]], ['programme' => $programme->code], $actor);
    }

    /**
     * The website catalogue of a programme: its published simulators by skill family, each with the level a visitor
     * meets (open, free or locked). Only titles and one line: a locked job's steps never leave the server.
     *
     * @return list<array{family: string, sims: list<array{code: string, title: string, summary: string|null, minutes: int, scene: string, level: string}>}>
     */
    public function catalogue(Programme $programme): array
    {
        $sims = $this->simulators($programme);
        $status = $this->reviews->statuses($sims);
        $families = [];
        foreach ($sims as $a) {
            $level = $programme->preview[$a->code] ?? null;
            $shown = in_array($level, self::LEVELS, true) && (($status[$a->id]['status'] ?? null) === 'validated' || $programme->pilot_live) ? $level : 'locked';
            $families[$this->familyOf($a)][] = ['code' => $a->code, 'title' => $a->title, 'summary' => $a->summary, 'minutes' => (int) $a->minutes,
                'scene' => (string) ($a->content['scene'] ?? ''), 'level' => $shown, 'three_d' => $this->is3d($a)];
        }
        $order = ['open' => 0, 'free' => 1, 'locked' => 2];
        $out = [];
        foreach ($families as $family => $list) {
            usort($list, fn ($x, $y) => [$order[$x['level']], $x['three_d'] ? 0 : 1] <=> [$order[$y['level']], $y['three_d'] ? 0 : 1]);
            $out[] = ['family' => (string) $family, 'sims' => $list];
        }
        // Families whose open job is in 3D come first: the visitor's first try is the real workbench.
        $first3d = fn (array $f): bool => $f['sims'] !== [] && $f['sims'][0]['level'] === self::OPEN && $f['sims'][0]['three_d'];
        usort($out, fn ($x, $y) => $first3d($y) <=> $first3d($x));

        return $out;
    }

    /**
     * Launch: where HQ has not chosen, each skill family offers its first simulator to everyone and the next two with
     * a free sign-up (only simulators that may be offered: validated, or any in a pilot programme). HQ's choices stay.
     */
    public function autoOffer(Programme $programme): int
    {
        $sims = $this->simulators($programme);
        $status = $this->reviews->statuses($sims);
        $preview = (array) $programme->preview;
        $n = 0;
        foreach ($sims->groupBy(fn (Activity $a) => $this->familyOf($a)) as $family) {
            // 14 Dec 2026: a 3D job first, so the one anyone can try shows the real workbench.
            $family = $family->sortBy(fn (Activity $a) => $this->is3d($a) ? 0 : 1)->values();
            $taken = [self::OPEN => 0, self::FREE => 0];
            foreach ($family as $a) {
                isset($preview[$a->code], $taken[$preview[$a->code]]) && $taken[$preview[$a->code]]++;
            }
            foreach ($family as $a) {
                if (isset($preview[$a->code]) || ! ($programme->pilot_live || ($status[$a->id]['status'] ?? null) === 'validated')) {
                    continue;
                }
                $level = $taken[self::OPEN] < self::LIMITS[self::OPEN] ? self::OPEN : ($taken[self::FREE] < self::LIMITS[self::FREE] ? self::FREE : null);
                if ($level === null) {
                    break;
                }
                $preview[$a->code] = $level;
                $taken[$level]++;
                $n++;
            }
        }
        $n > 0 && $programme->forceFill(['preview' => $preview])->save();

        return $n;
    }

    /**
     * 14 Dec 2026 (Srini: "unlock a couple of 3D simulators for visitors"): in a family whose open job is not in 3D
     * but which has a 3D job, the first 3D job becomes the open one and the old one moves to free sign-up (if there
     * is room). Run for pilot programmes, whose levels Launch chose (not HQ).
     *
     * @return int how many families changed
     */
    public function prefer3d(Programme $programme): int
    {
        $preview = (array) $programme->preview;
        $n = 0;
        foreach ($this->simulators($programme)->groupBy(fn (Activity $a) => $this->familyOf($a)) as $family) {
            $open = $family->first(fn (Activity $a) => ($preview[$a->code] ?? null) === self::OPEN);
            $three = $family->first(fn (Activity $a) => $this->is3d($a));
            if ($three === null || ($open !== null && $this->is3d($open))) {
                continue;
            }
            if ($open !== null) {
                $free = $family->filter(fn (Activity $a) => ($preview[$a->code] ?? null) === self::FREE && $a->code !== $three->code)->count();
                if ($free < self::LIMITS[self::FREE]) {
                    $preview[$open->code] = self::FREE;
                } else {
                    unset($preview[$open->code]);
                }
            }
            $preview[$three->code] = self::OPEN;
            $n++;
        }
        $n > 0 && $programme->forceFill(['preview' => $preview])->save();

        return $n;
    }

    /** A job on a 3D workbench (not a desk screen or a conversation). */
    public function is3d(Activity $a): bool
    {
        return (ScenarioContent::sceneKits()[(string) ($a->content['scene'] ?? '')] ?? 'desk') === 'bench';
    }

    /** The published simulator a visitor may play without signing up, or null. */
    public function open(Programme $programme, string $code): ?Activity
    {
        return $this->playable($programme, $code, [self::OPEN]);
    }

    /**
     * The published, validated simulator with one of these levels, or null (C6b: a free sign-up plays open and free).
     *
     * @param  list<string>  $levels
     */
    public function playable(Programme $programme, string $code, array $levels): ?Activity
    {
        if (! in_array($programme->preview[$code] ?? null, $levels, true)) {
            return null;
        }
        $a = $this->simulators($programme)->first(fn (Activity $s) => $s->code === $code);

        return $a !== null && ($programme->pilot_live || $this->reviews->status($a)['status'] === 'validated') ? $a : null;
    }

    /**
     * How many jobs of each programme a visitor can play without signing up (for the platform landing page).
     *
     * @return array<string, int>
     */
    public function openCounts(): array
    {
        $out = [];
        foreach (Programme::query()->where('status', 'active')->get() as $p) {
            $n = 0;
            foreach ($this->catalogue($p) as $family) {
                $n += count(array_filter($family['sims'], fn (array $s) => $s['level'] === self::OPEN));
            }
            $out[$p->code] = $n;
        }

        return $out;
    }

    /** @return Collection<int, Activity> */
    private function simulators(Programme $programme): Collection
    {
        $version = ProgrammeVersion::query()->where('programme_id', $programme->id)->where('status', ProgrammeVersion::PUBLISHED)->value('id');

        return $version === null ? collect() : Activity::query()->where('programme_version_id', $version)->where('kind', Activity::SCENARIO)
            ->where('status', Activity::PUBLISHED)->orderBy('position')->get();
    }

    private function programmeOf(Activity $a): Programme
    {
        return Programme::query()->findOrFail(ProgrammeVersion::query()->whereKey($a->programme_version_id)->value('programme_id'));
    }

    private function familyOf(Activity $a): string
    {
        return trim((string) $a->family) !== '' ? (string) $a->family : 'Other jobs';
    }
}
