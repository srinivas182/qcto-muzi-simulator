<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\ContentFeedback;
use App\Models\Enrolment;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * U2-3b (Srini, 15 Dec 2026): "trainer or expert will log in and review as a learner and give feedback". Content is
 * live already; a tester marks a step "Looks right", "Needs a change" or "Wrong or unsafe", adds a comment and the
 * words they highlighted, and HQ fixes it from the feedback inbox. The inbox shows the tester's first name and role
 * only (POPIA: minimal data); nothing about learners goes to AI.
 */
final class Feedback
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array{step: string, verdict: string, activity_id?: string|null, body?: string|null, quote?: string|null} $data */
    public function add(Enrolment $enrolment, User $author, array $data): ContentFeedback
    {
        $activity = isset($data['activity_id']) ? $data['activity_id'] : null;
        if ($activity !== null && ! Activity::query()->whereKey($activity)->exists()) {
            $activity = null;
        }

        return ContentFeedback::query()->create([
            'enrolment_id' => $enrolment->id, 'activity_id' => $activity, 'step' => Str::limit($data['step'], 60, ''), 'verdict' => $data['verdict'],
            'body' => self::text($data['body'] ?? null, 2000), 'quote' => self::text($data['quote'] ?? null, 500), 'author_id' => $author->id,
        ]);
    }

    /**
     * The HQ inbox: open feedback first, newest first, with the academy, the programme and the step.
     *
     * @return array{counts: array{open: int, right: int, change: int, wrong: int}, items: list<array<string, mixed>>}
     */
    public function inbox(bool $resolved = false, int $limit = 200): array
    {
        return $this->context->runAs(null, function () use ($resolved, $limit): array {
            $base = DB::table('content_feedback as f')->when(! $resolved, fn ($q) => $q->whereNull('f.resolved_at'), fn ($q) => $q->whereNotNull('f.resolved_at'));
            $counts = (clone $base)->selectRaw("count(*) as open, count(*) filter (where verdict = 'right') as right_, count(*) filter (where verdict = 'change') as change_, count(*) filter (where verdict = 'wrong') as wrong_")->first();
            $rows = (clone $base)
                ->leftJoin('tenants as t', 't.id', '=', 'f.tenant_id')
                ->leftJoin('activities as a', 'a.id', '=', 'f.activity_id')
                ->leftJoin('programme_versions as v', 'v.id', '=', 'a.programme_version_id')
                ->leftJoin('programmes as p', 'p.id', '=', 'v.programme_id')
                ->leftJoin('users as u', 'u.id', '=', 'f.author_id')
                ->orderByRaw("case f.verdict when 'wrong' then 0 when 'change' then 1 else 2 end")->orderByDesc('f.created_at')->limit($limit)
                ->get(['f.id', 'f.step', 'f.verdict', 'f.body', 'f.quote', 'f.created_at', 'f.resolved_at', 'f.resolved_by', 't.name as academy',
                    'a.id as activity_id', 'a.title as activity', 'a.kind as activity_kind', 'p.code as programme_code', 'p.title as programme', 'u.name as author']);

            return [
                'counts' => ['open' => (int) ($counts->open ?? 0), 'right' => (int) ($counts->right_ ?? 0), 'change' => (int) ($counts->change_ ?? 0), 'wrong' => (int) ($counts->wrong_ ?? 0)],
                'items' => $rows->map(fn ($r) => [
                    'id' => $r->id, 'step' => $r->step, 'verdict' => $r->verdict, 'body' => $r->body, 'quote' => $r->quote,
                    'created_at' => (string) $r->created_at, 'resolved_at' => $r->resolved_at, 'resolved_by' => $r->resolved_by,
                    'academy' => $r->academy, 'programme' => $r->programme, 'programme_code' => $r->programme_code,
                    'activity' => $r->activity_id === null ? null : ['id' => $r->activity_id, 'title' => $r->activity, 'kind' => $r->activity_kind],
                    'author' => self::firstName($r->author),
                ])->values()->all(),
            ];
        }, platform: true);
    }

    /**
     * U5-4c (approved preview R1): a reviewer's own feedback on this enrolment's course, newest first, with whether HQ
     * has fixed it; and the topics they have signed off ("I've reviewed this topic", step "topic:n"). Signed off by the
     * expert themselves, never on their behalf.
     *
     * @return array{items: list<array{id: string, step: string, verdict: string, body: string|null, quote: string|null, fixed: bool, at: string}>, signed_off: list<int>}
     */
    public function mine(Enrolment $enrolment, User $author): array
    {
        $rows = ContentFeedback::query()->where('enrolment_id', $enrolment->id)->where('author_id', $author->id)->latest()->limit(300)->get();
        $signed = $rows->filter(fn (ContentFeedback $f) => str_starts_with($f->step, 'topic:'))->map(fn (ContentFeedback $f) => (int) substr($f->step, 6))->unique()->sort()->values()->all();

        return ['signed_off' => $signed, 'items' => $rows->reject(fn (ContentFeedback $f) => str_starts_with($f->step, 'topic:'))->map(fn (ContentFeedback $f) => [
            'id' => $f->id, 'step' => $f->step, 'verdict' => $f->verdict, 'body' => $f->body, 'quote' => $f->quote, 'fixed' => $f->resolved_at !== null, 'at' => $f->created_at->toIso8601String(),
        ])->values()->all()];
    }

    public function resolve(string $id, bool $resolved, User $by): void
    {
        $this->context->runAs(null, fn () => ContentFeedback::query()->whereKey($id)->firstOrFail()
            ->update(['resolved_at' => $resolved ? now() : null, 'resolved_by' => $resolved ? Str::limit($by->name, 120, '') : null]), platform: true);
    }

    private static function text(?string $s, int $max): ?string
    {
        $s = trim((string) $s);

        return $s === '' ? null : Str::limit($s, $max, '');
    }

    private static function firstName(?string $name): ?string
    {
        $first = trim(explode(' ', trim((string) $name))[0]);

        return $first === '' ? null : $first;
    }
}
