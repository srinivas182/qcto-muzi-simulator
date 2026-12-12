<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Authorization\Navigation;
use App\Learning\LearningPath;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * J3a: what the Ask assistant may know for one person, gathered with the same rules as the screens they can open.
 * Every query runs in the signed-in person's tenant (row-level security), and only for the parts their permissions
 * unlock. Learner names in a trainer's context become "Learner 1…" (see Pseudonyms) before anything leaves the server.
 */
final class AssistantContext
{
    /** Classes and learners per class sent at most, so a big provider's context stays small and fast. */
    public const MAX_CLASSES = 5;

    public const MAX_QUIET = 15;

    /** @var list<string> */
    public array $tools = [];

    /** @var array<string, string> path → label: the only links the answer may contain */
    public array $links = [];

    public function __construct(public readonly Pseudonyms $names = new Pseudonyms) {}

    /**
     * @param  list<string>  $permissions
     * @return array{role: string, facts: array<string, mixed>}
     */
    public function build(User $user, string $area, array $permissions): array
    {
        $nav = Navigation::for($area, $permissions);
        foreach ($nav as $item) {
            $this->links[$item['path']] = $item['label'];
        }
        /** @var array<string, string> $help */
        $help = config('help', []);
        $facts = [
            'menu' => array_map(fn (array $i) => ['path' => $i['path'], 'label' => $i['label'], 'section' => $i['section']], $nav),
            'help' => array_values(array_filter(array_map(fn (array $i) => isset($help[$i['id']]) ? $i['label'].': '.$help[$i['id']] : null, $nav))),
        ];
        $this->tools[] = 'menu';
        $staff = array_values(array_diff($permissions, ['learning.use', 'review_pack.view']));
        $role = $area === 'platform' ? 'HQ staff' : ($staff === [] ? 'learner' : 'provider staff');

        if ($area === 'tenant' && in_array('learning.use', $permissions, true)) {
            $mine = $this->learner($user);
            if ($mine !== []) {
                $facts['my_programmes'] = $mine;
                $this->tools[] = 'my_path';
            }
        }
        if ($area === 'tenant' && in_array('classes.view', $permissions, true)) {
            $classes = $this->classes($user, in_array('learners.view', $permissions, true));
            if ($classes !== []) {
                $facts['classes'] = $classes;
                $this->tools[] = 'classes';
            }
        }

        return ['role' => $role, 'facts' => $facts];
    }

    /** @return list<array<string, mixed>> the learner's own programmes and where they are on each path */
    private function learner(User $user): array
    {
        $learner = Learner::query()->where('user_id', $user->id)->first();
        if (! $learner instanceof Learner) {
            return [];
        }
        $out = [];
        $enrolments = Enrolment::query()->with(['programme', 'cohort'])->where('learner_id', $learner->id)->whereIn('status', ['enrolled', 'active', 'completed'])->get();
        foreach ($enrolments as $e) {
            $path = LearningPath::for($e);
            $link = '/learn/enrolments/'.$e->id;
            $this->links[$link] = $e->programme->title;
            $units = [];
            foreach ($path['stops'] as $s) {
                if ($s['type'] === 'unit' && $s['number'] > 0) {
                    $units[] = ['unit' => $s['number'], 'title' => $s['title'], 'credits' => $s['credits'], 'percent' => $s['percent'], 'done' => $s['done'],
                        'practice_best' => $s['check']['best'] ?? null, 'minutes' => $s['minutes']];
                    if ($s['check'] !== null) {
                        $this->links[$link.'/practice/practice/'.$s['number']] = 'Practice test, unit '.$s['number'];
                    }
                } elseif ($s['type'] === 'recap') {
                    $this->links[$link.'/practice/recap/'.$s['number']] = 'Recap checkpoint '.$s['number'];
                }
            }
            $next = $path['next'];
            $out[] = [
                'programme' => $e->programme->title, 'link' => $link, 'status' => $e->status, 'progress' => $path['progress'],
                'credits' => $path['credits'], 'units_done' => $path['units_done'], 'units_total' => $path['units'],
                'class_ends_on' => $e->cohort->ends_on?->toDateString(), 'days_left' => $e->cohort->ends_on === null ? null : max(0, (int) now()->startOfDay()->diffInDays($e->cohort->ends_on, false)),
                'last_active' => $e->last_activity_at?->toDateString(),
                'next_step' => $next === null ? null : ['kind' => $next['kind'], 'title' => $next['title'] ?? null, 'unit' => $next['unit'] ?? $next['checkpoint'] ?? null, 'minutes' => $next['minutes']],
                'units' => $units,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> the classes this person facilitates (or, for managers, the newest running ones) */
    private function classes(User $user, bool $manager): array
    {
        $base = Cohort::query()->with('programme')->whereNull('archived_at')->orderByDesc('starts_on');
        /** @var Collection<int, Cohort> $cohorts */
        $cohorts = (clone $base)->whereHas('facilitators', fn ($q) => $q->where('users.id', $user->id))->limit(self::MAX_CLASSES)->get();
        if ($cohorts->isEmpty() && $manager) {
            $cohorts = $base->limit(self::MAX_CLASSES)->get();
        }
        $out = [];
        foreach ($cohorts as $c) {
            $this->links['/admin/cohorts/'.$c->id] = $c->name;
            $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $c->id)->whereIn('status', ['enrolled', 'active'])->get();
            $quiet = $enrolments->filter(fn (Enrolment $e) => $e->last_activity_at === null || $e->last_activity_at->lt(now()->subDays(7)))
                ->sortBy(fn (Enrolment $e) => $e->last_activity_at === null ? 0 : $e->last_activity_at->timestamp)->take(self::MAX_QUIET)
                ->map(fn (Enrolment $e) => [
                    'learner' => $this->names->alias($e->learner->first_names.' '.$e->learner->surname),
                    'progress' => $e->progress,
                    'days_quiet' => $e->last_activity_at === null ? 'never started' : (int) $e->last_activity_at->diffInDays(now()),
                ])->values()->all();
            $out[] = [
                'class' => $c->name, 'programme' => $c->programme->title, 'link' => '/admin/cohorts/'.$c->id,
                'learners' => $enrolments->count(), 'ends_on' => $c->ends_on?->toDateString(),
                'average_progress' => $enrolments->isEmpty() ? 0 : (int) round((float) $enrolments->avg('progress')),
                'units' => LearningPath::forClass($c),
                'quiet_7_days' => $quiet,
            ];
        }

        return $out;
    }
}
