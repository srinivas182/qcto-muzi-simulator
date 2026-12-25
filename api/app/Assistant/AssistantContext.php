<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Assessment\AssessorWorkspace;
use App\Authorization\Navigation;
use App\Learning\LearningPath;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Invoice;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Moderation;
use App\Models\Tenant;
use App\Models\User;
use App\Programmes\ReviewQueue;
use App\Reports\HqReports;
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

    /** @var array<string, string> learner alias → enrolment id, for J3b action cards (reminders) */
    public array $enrolments = [];

    public function __construct(public readonly Pseudonyms $names = new Pseudonyms) {}

    /**
     * @param  list<string>  $permissions
     * @return array{role: string, facts: array<string, mixed>}
     */
    public function build(User $user, string $area, array $permissions, string $question = ''): array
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

        // J3b: business facts, each only for the permission that already opens that screen.
        $has = fn (string ...$any) => array_intersect($any, $permissions) !== [];
        if ($area === 'tenant') {
            $has('licences.manage', 'billing.tenant') && $this->add($facts, 'seats', $this->seats());
            $has('billing.tenant') && $this->add($facts, 'invoices', $this->invoices());
            $has('learners.manage') && $this->add($facts, 'applications', $this->applications());
            $has('learners.view', 'learners.manage') && $this->add($facts, 'learners', $this->learners($question));
            $has('assessments.review') && $this->add($facts, 'assessments_waiting', $this->assessments());
            $has('moderation.perform') && $this->add($facts, 'moderation', $this->moderation());
        } else {
            $has('providers.view') && $this->add($facts, 'providers', $this->providers());
            $has('content.author', 'content.review', 'content.publish') && $this->add($facts, 'content_review', $this->reviewQueue());
            $has('billing.view') && $this->add($facts, 'overdue_invoices', $this->invoices(platform: true));
        }
        if ($area === 'tenant' && $has('learners.manage') && $this->enrolments !== []) {
            $facts['actions_you_may_suggest'] = ['remind' => 'Suggest sending a learner the standard reminder message (SMS or WhatsApp). Use the learner label, e.g. "Learner 2". The person must press Confirm; you never send it yourself.'];
        }

        return ['role' => $role, 'facts' => $facts];
    }

    private function remember(string $alias, string $enrolmentId): string
    {
        $this->enrolments[$alias] = $enrolmentId;

        return $alias;
    }

    /** @param array<string, mixed> $facts */
    private function add(array &$facts, string $tool, mixed $value): void
    {
        if ($value !== [] && $value !== null) {
            $facts[$tool] = $value;
            $this->tools[] = $tool;
        }
    }

    /** @return list<array<string, mixed>> seats per programme */
    private function seats(): array
    {
        $used = Enrolment::query()->whereIn('status', Enrolment::CURRENT)->where('holds_seat', true)->selectRaw('licence_pool_id, count(*) as n')->groupBy('licence_pool_id')->pluck('n', 'licence_pool_id');
        $this->links['/admin/licences'] = 'Plan & seats';

        return LicencePool::query()->with('programme')->where('status', 'active')->orderBy('ends_on')->limit(20)->get()
            ->map(fn (LicencePool $p) => ['programme' => $p->programme->title, 'seats' => $p->seats, 'used' => (int) ($used[$p->id] ?? 0), 'free' => max(0, $p->seats - (int) ($used[$p->id] ?? 0)),
                'ends_on' => $p->ends_on?->toDateString(), 'renews' => ! $p->cancel_at_period_end, 'seats_next_month' => $p->seats_next_month])->values()->all();
    }

    /** @return array<string, mixed>|null open invoices (a provider's own, or HQ's overdue ones across providers) */
    private function invoices(bool $platform = false): ?array
    {
        $open = Invoice::query()->where('status', Invoice::ISSUED)->orderBy('due_date')->limit(200)->get(['id', 'tenant_id', 'number', 'total_cents', 'paid_cents', 'due_date']);
        if ($open->isEmpty()) {
            return null;
        }
        $overdue = $open->filter(fn (Invoice $i) => $i->due_date->lt(now()->startOfDay()));
        $this->links[$platform ? '/hq/billing' : '/admin/billing'] = 'Billing';
        $rand = fn (int $cents) => 'R '.number_format($cents / 100, 2, '.', ' ');
        if ($platform) {
            $names = Tenant::query()->whereIn('id', $overdue->pluck('tenant_id')->unique())->pluck('name', 'id');

            return ['overdue_count' => $overdue->count(), 'overdue_due' => $rand((int) $overdue->sum(fn (Invoice $i) => $i->total_cents - $i->paid_cents)),
                'by_provider' => $overdue->groupBy('tenant_id')->map(fn ($g, $t) => ['provider' => $names[$t] ?? '?', 'invoices' => $g->count(), 'due' => $rand((int) $g->sum(fn (Invoice $i) => $i->total_cents - $i->paid_cents))])->values()->take(15)->all()];
        }

        return ['open' => $open->take(10)->map(fn (Invoice $i) => ['number' => $i->number, 'due' => $rand($i->total_cents - $i->paid_cents), 'due_date' => $i->due_date->toDateString(), 'overdue' => $i->due_date->lt(now()->startOfDay())])->values()->all(),
            'overdue_count' => $overdue->count()];
    }

    /** @return array<string, mixed>|null applications from the website still waiting for a decision */
    private function applications(): ?array
    {
        $waiting = Application::query()->with('programme')->whereIn('status', ['new', 'contacted'])->orderBy('created_at')->limit(300)->get();
        if ($waiting->isEmpty()) {
            return null;
        }
        $this->links['/admin/applications'] = 'Applications';

        return ['new' => $waiting->where('status', 'new')->count(), 'contacted' => $waiting->where('status', 'contacted')->count(),
            'oldest_waiting_days' => (int) $waiting->first()->created_at->diffInDays(now()),
            'per_programme' => $waiting->groupBy(fn (Application $a) => $a->programme->title)->map->count()->all()];
    }

    /** @return array<string, mixed>|null what is waiting for an assessor (names replaced) */
    private function assessments(): ?array
    {
        $q = app(AssessorWorkspace::class)->queue(null);
        $waiting = [...$q['mark'], ...$q['runs'], ...$q['observe']];
        if ($waiting === []) {
            return null;
        }
        $this->links['/assess'] = 'To review';
        $at = array_filter(array_map(fn (array $x) => $x['at'] ?? null, $waiting));
        $first = array_map(function (array $x): array {
            $alias = $this->names->alias((string) $x['learner']);
            $this->enrolments[$alias] = (string) $x['enrolment_id'];

            return ['learner' => $alias, 'class' => $x['cohort'], 'task' => $x['task']['title'] ?? null, 'kind' => $x['kind'], 'since' => isset($x['at']) ? substr((string) $x['at'], 0, 10) : null];
        }, array_slice($waiting, 0, 10));

        return ['to_mark' => count($q['mark']), 'simulator_runs_to_judge' => count($q['runs']), 'to_observe' => count($q['observe']),
            'oldest_since' => $at === [] ? null : substr((string) min($at), 0, 10), 'first_items' => $first];
    }

    /** @return array<string, mixed>|null open moderation samples */
    private function moderation(): ?array
    {
        $open = Moderation::query()->where('status', 'open')->orderBy('created_at')->get(['id', 'reason', 'created_at']);
        if ($open->isEmpty()) {
            return null;
        }
        $this->links['/moderate'] = 'Moderation';

        return ['open' => $open->count(), 'by_reason' => $open->groupBy('reason')->map->count()->all(), 'oldest_since' => $open->first()->created_at->toDateString()];
    }

    /** @return list<array<string, mixed>> providers' health for HQ (counts only) */
    private function providers(): array
    {
        $this->links['/hq/providers'] = 'Training providers';

        return array_map(fn (array $p) => ['provider' => $p['name'], 'status' => $p['status'], 'seats' => $p['seats'], 'seats_used' => $p['used'],
            'active_learners_this_week' => $p['active_week'], 'last_activity' => $p['last_activity'] === null ? null : substr((string) $p['last_activity'], 0, 10), 'quiet' => $p['quiet']],
            array_slice(app(HqReports::class)->providers(), 0, 30));
    }

    /** @return array<string, mixed>|null drafts waiting for a subject expert, per programme */
    private function reviewQueue(): ?array
    {
        $items = app(ReviewQueue::class)->items();
        if ($items === []) {
            return null;
        }
        $this->links['/hq/review'] = 'Review queue';
        $per = [];
        foreach ($items as $i) {
            $k = (string) $i['programme']['title'];
            $per[$k] ??= ['programme' => $k, 'waiting' => 0, 'ai_drafts' => 0, 'with_open_comments' => 0];
            $per[$k]['waiting']++;
            $per[$k]['ai_drafts'] += $i['ai'] ? 1 : 0;
            $per[$k]['with_open_comments'] += $i['open_comments'] > 0 ? 1 : 0;
        }

        return ['total_waiting' => count($items), 'per_programme' => array_values($per)];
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

    /**
     * OB-13 (Varad #9): learner counts for staff who can open Learners. A name typed in the question is matched here and
     * only "Name 1" and its count go to the AI; the name is put back in the answer on our side.
     *
     * @return array<string, mixed>
     */
    private function learners(string $question): array
    {
        $by = Learner::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $out = ['total' => array_sum($by), 'by_status' => $by,
            'joined_last_7_days' => Learner::query()->where('joined_at', '>=', now()->subDays(7))->count(),
            'by_id_type' => Learner::query()->selectRaw('id_type, count(*) as n')->groupBy('id_type')->pluck('n', 'id_type')->map(fn ($n) => (int) $n)->all()];
        preg_match_all('/\p{L}[\p{L}\'-]{2,}/u', $question, $m);
        $named = [];
        foreach (array_slice(array_unique(array_map('mb_strtolower', $m[0])), 0, 12) as $word) {
            $pattern = '\m'.preg_quote($word).'\M';
            $n = Learner::query()->where(fn ($q) => $q->whereRaw('first_names ~* ?', [$pattern])->orWhereRaw('surname ~* ?', [$pattern]))->count();
            if ($n > 0) {
                $named[$this->names->aliasWord($word)] = $n;
            }
        }
        if ($named !== []) {
            $out['learners_with_this_name'] = $named; // first name or surname, all statuses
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
                    'learner' => $this->remember($this->names->alias($e->learner->first_names.' '.$e->learner->surname), $e->id),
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
