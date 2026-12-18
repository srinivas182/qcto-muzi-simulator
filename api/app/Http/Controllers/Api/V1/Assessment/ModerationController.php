<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Assessment\ModerationCoverage;
use App\Assessment\Moderations;
use App\Http\Controllers\Controller;
use App\Models\AssessmentDecision;
use App\Models\Cohort;
use App\Models\Learner;
use App\Models\Moderation;
use App\Models\TestSitting;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Internal moderation (Sprint 5.4): the moderator's queue, verdicts, the report, and learner appeals. */
final class ModerationController extends Controller
{
    public function __construct(private readonly Moderations $moderations) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['sometimes', Rule::in(['open', 'done'])]])['status'] ?? 'open';
        $items = Moderation::query()->with(['enrolment.learner', 'assessor', 'moderator'])
            ->when($status === 'open', fn ($q) => $q->where('status', 'open')->orderByRaw("reason = 'appeal' desc")->orderBy('created_at'),
                fn ($q) => $q->where('status', '<>', 'open')->latest('decided_at'))
            ->limit(200)->get();

        return response()->json(['data' => $items->map(fn (Moderation $m) => $this->out($m))->all()]);
    }

    public function show(Moderation $moderation): JsonResponse
    {
        return response()->json(['data' => $this->out($moderation->load(['enrolment.learner', 'assessor', 'moderator']), true)]);
    }

    public function decide(Request $request, Moderation $moderation): JsonResponse
    {
        $data = $request->validate(['verdict' => ['required', Rule::in(['agreed', 'sent_back'])], 'note' => ['nullable', 'string', 'max:1000']]);
        $m = $this->moderations->decide($moderation, $data['verdict'], $data['note'] ?? null, $this->user($request));

        return response()->json(['data' => $this->out($m->load(['enrolment.learner', 'assessor', 'moderator']))]);
    }

    public function report(Request $request): JsonResponse|StreamedResponse
    {
        $data = $request->validate(['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'], 'format' => ['sometimes', Rule::in(['json', 'csv'])]]);
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(90)->startOfDay();
        $report = $this->moderations->report($from, $to);
        if (($data['format'] ?? 'json') === 'json') {
            return response()->json(['data' => $report]);
        }

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Assessor', 'Judgements', 'Not yet competent', 'Moderated', 'Agreed', 'Sent back', 'Open', 'Agreement %'], escape: '');
            foreach ($report['assessors'] as $r) {
                fputcsv($out, [$r['assessor'], $r['judgements'], $r['not_yet'], $r['sampled'], $r['agreed'], $r['sent_back'], $r['open'], $r['agreement'] ?? ''], escape: '');
            }
            fputcsv($out, [], escape: '');
            fputcsv($out, ['Appeals made', $report['appeals']['made'], 'Upheld', $report['appeals']['upheld'], 'Sent back', $report['appeals']['sent_back'], 'Open', $report['appeals']['open']], escape: '');
            fclose($out);
        }, "moderation-{$report['from']}-{$report['to']}.csv", ['Content-Type' => 'text/csv']);
    }

    public function rate(Request $request, TenantContext $context): JsonResponse
    {
        $rate = (int) $request->validate(['rate' => ['required', 'integer', 'min:'.Moderations::DEFAULT_RATE, 'max:100']])['rate'];

        return response()->json(['data' => ['rate' => $this->moderations->configure($context->tenant() ?? throw new NotFoundHttpException, $rate, $this->user($request))]]);
    }

    /** U7-4a: how well the sample covers the class (or one module): every stratum, and what is short. */
    public function coverage(Request $request, Cohort $cohort, ModerationCoverage $coverage, TenantContext $context): JsonResponse
    {
        $module = $request->query('module');

        return response()->json(['data' => $coverage->coverage($cohort->load('centre'), is_string($module) && $module !== '' ? $module : null, Moderations::rate($context->tenant()))]);
    }

    /** U7-4a: add judgements from the strata that are short (interim when a module is given). */
    public function topUp(Request $request, Cohort $cohort, ModerationCoverage $coverage, TenantContext $context): JsonResponse
    {
        $module = $request->validate(['module' => ['nullable', 'string', 'max:20']])['module'] ?? null;
        $rate = Moderations::rate($context->tenant());
        $added = $coverage->topUp($cohort->load('centre'), $module, $rate, $this->user($request));

        return response()->json(['data' => ['added' => $added] + $coverage->coverage($cohort, $module, $rate)]);
    }

    /** U7-4a: the moderation report on the SETA template. */
    public function reportDocument(Request $request, Cohort $cohort, ModerationCoverage $coverage): JsonResponse
    {
        $module = $request->validate(['module' => ['nullable', 'string', 'max:20']])['module'] ?? null;
        $doc = $coverage->report($cohort->load('centre'), $module, $this->user($request));

        return response()->json(['data' => ['id' => $doc->id, 'number' => $doc->number, 'missing' => $doc->missing]], 201);
    }

    /** Learner: appeal a not-yet-competent result. */
    public function appeal(Request $request): JsonResponse
    {
        $data = $request->validate(['subject_type' => ['required', Rule::in(['decision', 'sitting'])], 'subject_id' => ['required', 'uuid'], 'text' => ['required', 'string', 'min:10', 'max:1000']]);
        $learner = Learner::query()->where('user_id', $this->user($request)->id)->first() ?? throw new NotFoundHttpException;
        $subject = $data['subject_type'] === 'decision' ? AssessmentDecision::query()->find($data['subject_id']) : TestSitting::query()->find($data['subject_id']);
        if ($subject === null || $subject->enrolment->learner_id !== $learner->id) {
            throw new NotFoundHttpException;
        }
        $m = $this->moderations->appeal($subject, $data['text'], $this->user($request));

        return response()->json(['data' => ['id' => $m->id, 'status' => $m->status]], 201);
    }

    /** @return array<string, mixed> */
    private function out(Moderation $m, bool $detail = false): array
    {
        $subject = $m->subject_type === 'decision'
            ? AssessmentDecision::query()->withoutGlobalScope('active')->with('task')->find($m->subject_id)
            : TestSitting::query()->with('task')->find($m->subject_id);
        $out = [
            'id' => $m->id, 'reason' => $m->reason, 'status' => $m->status, 'subject_type' => $m->subject_type, 'subject_id' => $m->subject_id,
            'learner' => $m->enrolment->learner->fullName(), 'enrolment_id' => $m->enrolment_id, 'assessor' => $m->assessor?->name, 'moderator' => $m->moderator?->name,
            'task' => $subject === null ? null : ['code' => $subject->task->code, 'title' => $subject->task->title, 'kind' => $subject->task->kind, 'id' => $subject->task->id],
            'result' => $subject?->result, 'note' => $m->note, 'appeal_text' => $m->appeal_text, 'at' => $m->created_at->toIso8601String(), 'decided_at' => $m->decided_at?->toIso8601String(),
        ];
        if ($detail && $subject instanceof AssessmentDecision) {
            $out['evidence'] = ['attempt_id' => $subject->attempt_id, 'round' => $subject->round, 'feedback' => $subject->feedback, 'observation' => $subject->observation, 'hash' => $subject->evidence_hash, 'withdrawn' => $subject->withdrawn_at !== null];
        } elseif ($detail && $subject instanceof TestSitting) {
            $out['evidence'] = ['sitting_id' => $subject->id, 'score' => $subject->score, 'attempt' => $subject->attempt, 'status' => $subject->status];
        }

        return $out;
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
