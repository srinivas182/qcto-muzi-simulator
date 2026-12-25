<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Audit\AuditLogger;
use App\CodeRun\CodeRunner;
use App\CodeRun\PracticeJobs;
use App\Cohorts\Enrolments;
use App\Documents\Induction;
use App\Http\Controllers\Api\V1\Qcto\QctoController;
use App\Http\Controllers\Controller;
use App\Learners\NameRequests;
use App\Learning\AttemptSync;
use App\Learning\ClassMode;
use App\Learning\CohortProgress;
use App\Learning\LearnContent;
use App\Learning\Progress;
use App\Learning\Rewards;
use App\Learning\Roleplay;
use App\Learning\ScenarioContent;
use App\Learning\SimCoach;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\AttendanceDevice;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerRating;
use App\Models\PracticeJob;
use App\Models\RushScore;
use App\Models\Tenant;
use App\Models\User;
use App\Qcto\QctoDetails;
use App\Reports\MostImproved;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Learner: their programmes, starting a programme, and their own QCTO details. */
final class LearnController extends Controller
{
    public function __construct(private readonly QctoDetails $details) {}

    public function home(Request $request): JsonResponse
    {
        $learner = $this->learner($request, required: false);
        $enrolments = $learner === null ? collect() : Enrolment::query()->with(['cohort.centre', 'cohort.facilitators', 'cohort.programme', 'cohort.version'])
            ->where('learner_id', $learner->id)->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE, Enrolment::COMPLETED])
            ->orderByDesc('seat_taken_at')->get();

        return response()->json(['data' => [
            'learner' => $learner === null ? null : ['name' => $learner->fullName(), 'qcto_missing' => count(QctoDetails::missingForLearner($learner)), 'reminders' => $learner->reminders_off_at === null,
                // OB-14: the check-in phone, so the home can say "approved" (for a week) and My account shows where it stands.
                'check_in_phone' => self::checkInPhone($learner)],
            'enrolments' => $enrolments->map(function (Enrolment $e): array {
                $c = $e->cohort;
                $end = $c->ends_on;

                return [
                    'id' => $e->id,
                    'status' => $e->status,
                    'progress' => $e->progress,
                    'started' => $e->started_at !== null,
                    'programme' => ['code' => $c->programme->code, 'title' => $c->programme->title, 'prefix' => $c->programme->prefix],
                    'version' => $c->version->number,
                    'cohort' => ['name' => $c->name, 'centre' => $c->centre->name, 'facilitators' => $c->facilitators->pluck('name')->values()->all()],
                    'starts_on' => $c->starts_on->toDateString(),
                    'ends_on' => $end?->toDateString(),
                    'days_left' => $end === null ? null : max(0, (int) today()->diffInDays($end, false)),
                    'seat_returns_on' => $e->started_at === null && $e->status === Enrolment::ENROLLED ? $e->noShowDate($c)->toDateString() : null,
                    'next' => Progress::next($e), // the "Continue" card: the first required activity not done yet
                    'rewards' => (function () use ($e): array {
                        $r = app(Rewards::class)->of($e);

                        return ['xp' => $r['xp'], 'level' => $r['level'], 'streak' => $r['streak'], 'week' => $r['week'], 'today' => $r['today'], 'stars' => $r['stars']];
                    })(),
                    'class' => ($live = ClassSession::liveFor($e->cohort_id)) === null ? null : ClassMode::present($live), // "Your class is doing this now"
                ];
            })->all(),
        ]]);
    }

    /** The learner opened their programme. From now on the seat stays theirs (no-show rule no longer applies). */
    public function start(Request $request, Enrolment $enrolment): JsonResponse
    {
        $learner = $this->learner($request);
        if ($enrolment->learner_id !== $learner->id) {
            throw new NotFoundHttpException;
        }
        if (Induction::blocks($enrolment)) { // 5c-3: the induction comes first
            throw ValidationException::withMessages(['induction' => 'Sign your induction checklist first. It takes about 2 minutes.']);
        }
        Enrolments::markStarted($enrolment);

        return response()->json(['data' => ['status' => $enrolment->refresh()->status]]);
    }

    /** The activities of one of my programmes, with how far I am on each. */
    public function activities(Request $request, Enrolment $enrolment): JsonResponse
    {
        if ($enrolment->learner_id !== $this->learner($request)->id) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => ['progress' => $enrolment->progress, 'activities' => Progress::board($enrolment)]]);
    }

    /**
     * A published lesson for the learner, in their language (reviewed translations only; otherwise English),
     * with the pictures, audio and simulator titles it uses.
     */
    public function lesson(Request $request, Enrolment $enrolment, Activity $activity): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::LESSON);

        return response()->json(['data' => LearnContent::lesson($activity, LearnContent::locale($request->query('locale')))])->header('Cache-Control', 'private, max-age=300');
    }

    /**
     * A simulator scenario in the learner's language, with where each step's lesson lives (for the debrief)
     * and the learner's best result so far in practice and in real-job mode.
     */
    public function scenario(Request $request, Enrolment $enrolment, Activity $activity): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::SCENARIO);

        return response()->json(['data' => LearnContent::scenario($enrolment, $activity, LearnContent::locale($request->query('locale')))])->header('Cache-Control', 'private, no-cache');
    }

    /**
     * The whole programme for offline use (download on Wi-Fi). Send If-None-Match with the pack's version to
     * learn whether anything changed: 304 means the pack on the phone is up to date.
     */
    public function pack(Request $request, Enrolment $enrolment, TenantContext $context): JsonResponse|Response
    {
        if ($enrolment->learner_id !== $this->learner($request)->id) {
            throw new NotFoundHttpException;
        }
        $pack = LearnContent::pack($context->tenant() ?? throw new NotFoundHttpException, $enrolment, LearnContent::locale($request->query('locale')));
        $etag = '"'.$pack['version'].'"';
        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response()->noContent(304)->header('ETag', $etag);
        }

        // Pilot measure: data used per learner (what the device downloads; files it already has are skipped).
        $enrolment->increment('pack_downloads', 1, ['pack_bytes' => $enrolment->pack_bytes + (int) $pack['bytes']]);

        return response()->json(['data' => $pack])->header('ETag', $etag)->header('Cache-Control', 'private, no-cache');
    }

    /** The AI coach in a simulator (practice mode): "why" after a mistake, "help" when stuck. */
    public function coach(Request $request, Enrolment $enrolment, Activity $activity, SimCoach $coach): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::SCENARIO);
        $data = $request->validate(['step' => ['required', 'string', 'max:12'], 'kind' => ['required', 'in:why,help'], 'locale' => ['sometimes', 'string'], 'variant' => ['nullable', 'string', 'max:12']]);

        return response()->json(['data' => $coach->ask($activity, $data['step'], $data['kind'], LearnContent::locale($data['locale'] ?? 'en'), $data['variant'] ?? null)]);
    }

    /** P2c: run my code for a coding job on the server (C++, or Python in save-data mode) with the job's own checks. */
    public function run(Request $request, Enrolment $enrolment, Activity $activity, CodeRunner $runner): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::SCENARIO);
        $data = $request->validate(CodeRunner::rules() + ['job' => ['sometimes', 'nullable', 'uuid']]);
        try {
            // P2d: an AI practice job made from this one runs with its own checks.
            if (($data['job'] ?? null) !== null) {
                $job = PracticeJob::query()->where('activity_id', $activity->id)->findOrFail($data['job']);

                return response()->json(['data' => $runner->run($job->language, (string) $data['code'], CodeRunner::checks($job->content, $data['which'], -1))]);
            }

            return response()->json(['data' => $runner->forJob($activity, (string) $data['code'], $data['which'], (int) ($data['set'] ?? -1))]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    /**
     * AI customer roleplay (Sprint 6.3b): the learner's own words for a conversation step. 503 means the AI can't
     * answer now (switched off, no key, or it failed): the app shows the scripted replies instead.
     */
    /**
     * P2d: a new coding practice job made by AI and proven by the runner, aimed at the learner's mistakes. Practice
     * only: it never counts for marks. The AI gets the job's text and mistake types, never the learner.
     */
    public function practiceJob(Request $request, Enrolment $enrolment, Activity $activity, PracticeJobs $jobs): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::SCENARIO);
        $data = $request->validate(['tags' => ['sometimes', 'array', 'max:6'], 'tags.*' => ['string', 'max:30'], 'seen' => ['sometimes', 'array', 'max:40'], 'seen.*' => ['uuid']]);
        if (! PracticeJobs::eligible($activity) || ! $jobs->available()) {
            return response()->json(['message' => 'New jobs by AI are not available for this simulator.'], 503);
        }
        $targets = $jobs->targets($enrolment, $activity, array_values($data['tags'] ?? []));
        try {
            $job = $jobs->serve($activity, $targets, array_values($data['seen'] ?? []));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['data' => ['id' => $job->id, 'targets' => $job->targets, 'content' => ScenarioContent::localise($job->content, 'en')]]);
    }

    /** P2d-2 "Practise my weak spots": the coding mistakes met most, each with a job to practise it with AI. */
    public function weakSpots(Request $request, Enrolment $enrolment, PracticeJobs $jobs): JsonResponse
    {
        abort_unless($enrolment->learner_id === $this->learner($request)->id, 404);
        $available = $jobs->available();

        return response()->json(['data' => ['available' => $available, 'spots' => $available ? $jobs->weakSpots($enrolment) : []]]);
    }

    public function roleplay(Request $request, Enrolment $enrolment, Activity $activity, Roleplay $roleplay, TenantContext $context): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::SCENARIO);
        $data = $request->validate(['step' => ['required', 'string', 'max:12'], 'said' => ['required', 'string', 'max:400'], 'locale' => ['sometimes', 'string'], 'variant' => ['nullable', 'string', 'max:12']]);
        try {
            $turn = $roleplay->turn($context->tenant() ?? throw new NotFoundHttpException, $enrolment, $activity, $data['step'], $data['said'], LearnContent::locale($data['locale'] ?? 'en'), $data['variant'] ?? null);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'The AI customer is not available right now. Pick a reply instead.'], 503);
        }

        return response()->json(['data' => ['turn' => $turn->id, 'ok' => $turn->ok, 'reply' => $turn->reply, 'feedback' => $turn->feedback]], 201);
    }

    /** The learner's 3-question rating of a simulator they have finished (1–5 each). */
    public function rate(Request $request, Enrolment $enrolment, Activity $activity): JsonResponse
    {
        $this->mineAndPublished($request, $enrolment, $activity, Activity::SCENARIO);
        $data = $request->validate(['easy' => ['required', 'integer', 'between:1,5'], 'real' => ['required', 'integer', 'between:1,5'], 'ready' => ['required', 'integer', 'between:1,5']]);
        if (! Attempt::query()->where('enrolment_id', $enrolment->id)->where('activity_id', $activity->id)->whereNotNull('finished_at')->exists()) {
            throw ValidationException::withMessages(['rating' => 'Finish the simulator first.']);
        }
        LearnerRating::query()->updateOrCreate(['enrolment_id' => $enrolment->id, 'activity_id' => $activity->id], $data);

        return response()->json(['data' => $data], 201);
    }

    private function mineAndPublished(Request $request, Enrolment $e, Activity $a, string $kind): void
    {
        if ($e->learner_id !== $this->learner($request)->id || $a->programme_version_id !== $e->programme_version_id || $a->status !== Activity::PUBLISHED || $a->kind !== $kind) {
            throw new NotFoundHttpException;
        }
    }

    /** My stars, XP, level, streak, weekly goal and badges in this programme (Sprint W3.2). */
    public function rewards(Request $request, Enrolment $enrolment, Rewards $rewards): JsonResponse
    {
        if ($enrolment->learner_id !== $this->learner($request)->id) {
            throw new NotFoundHttpException;
        }

        $data = $rewards->of($enrolment);
        // The outcome statements in plain words, for the strengths map.
        $words = DB::table('outcomes')->where('programme_version_id', $enrolment->programme_version_id)->get(['code', 'statement', 'plain_words'])->keyBy('code');
        $data['strengths'] = array_map(fn ($s) => $s + ['text' => (string) ($words[$s['outcome']]->plain_words ?? $words[$s['outcome']]->statement ?? '')], $data['strengths']);

        return response()->json(['data' => $data]);
    }

    /**
     * My class's league this week (Sprint W3.5): XP since Monday, for the learners in my class who joined the
     * league (first name and initial only), and my own place even if I have not joined (visible to me alone).
     */
    public function league(Request $request, Enrolment $enrolment, Rewards $rewards): JsonResponse
    {
        $me = $this->learner($request);
        if ($enrolment->learner_id !== $me->id) {
            throw new NotFoundHttpException;
        }
        $class = Enrolment::query()->where('cohort_id', $enrolment->cohort_id)->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])
            ->with('learner:id,first_names,surname,league_joined_at')->get();
        $xp = $rewards->weekly($enrolment->programme_version_id, $class->pluck('id')->all());
        $rows = $class->filter(fn (Enrolment $e) => $e->learner->league_joined_at !== null || $e->id === $enrolment->id)
            ->map(fn (Enrolment $e) => ['you' => $e->id === $enrolment->id, 'xp' => $xp[$e->id] ?? 0,
                'name' => $e->learner->league_joined_at !== null ? trim(strtok($e->learner->first_names, ' ').' '.mb_substr($e->learner->surname, 0, 1).'.') : null])
            ->sortByDesc('xp')->values();

        // W6.3: the most improved learner this week, and the rush-hour top five (league members only, plus me).
        $shown = fn (Enrolment $e): ?string => $e->learner->league_joined_at !== null ? trim(strtok($e->learner->first_names, ' ').' '.mb_substr($e->learner->surname, 0, 1).'.') : null;
        $improved = MostImproved::of($class->pluck('id')->all());
        $improvedE = $improved === null ? null : $class->firstWhere('id', $improved['enrolment_id']);
        $rush = RushScore::query()->whereIn('enrolment_id', $class->pluck('id'))->orderByDesc('best')->get()
            ->filter(fn (RushScore $r) => $r->enrolment_id === $enrolment->id || $class->firstWhere('id', $r->enrolment_id)?->learner->league_joined_at !== null)
            ->take(5)->values()->map(fn (RushScore $r, int $i) => ['rank' => $i + 1, 'best' => $r->best, 'you' => $r->enrolment_id === $enrolment->id,
                'name' => $shown($class->firstWhere('id', $r->enrolment_id))]);

        return response()->json(['data' => [
            'joined' => $me->league_joined_at !== null,
            'rows' => $rows->map(fn ($r, $i) => $r + ['rank' => $i + 1])->all(),
            'improved' => $improvedE === null || ($shown($improvedE) === null && $improvedE->id !== $enrolment->id) ? null
                : ['name' => $shown($improvedE), 'you' => $improvedE->id === $enrolment->id, 'gain' => $improved['gain']],
            'rush' => $rush->all(),
            'resets' => CarbonImmutable::now(Rewards::TZ)->startOfWeek()->addWeek()->toIso8601String(),
        ]]);
    }

    /** W6.3: my rush-hour score; only my best is kept. */
    public function rush(Request $request, Enrolment $enrolment): JsonResponse
    {
        if ($enrolment->learner_id !== $this->learner($request)->id) {
            throw new NotFoundHttpException;
        }
        $score = (int) $request->validate(['score' => ['required', 'integer', 'min:0', 'max:3000']])['score'];
        $row = RushScore::query()->firstOrNew(['enrolment_id' => $enrolment->id]);
        $better = ! $row->exists || $score > $row->best;
        $row->best = $better ? $score : $row->best;
        $row->plays = $row->exists ? $row->plays + 1 : 1;
        $row->save();

        return response()->json(['data' => ['best' => $row->best, 'new_best' => $better]]);
    }

    /** I join or leave my class league (consent is recorded; leaving removes my name at once). */
    public function joinLeague(Request $request, AuditLogger $audit): JsonResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $me = $this->learner($request);
        $me->update(['league_joined_at' => $on ? now() : null]);
        /** @var User $user */
        $user = $request->user();
        $audit->record($on ? 'learner.league_joined' : 'learner.league_left', $me, null, [], $user);

        return response()->json(['data' => ['joined' => $on]]);
    }

    /** My job-ready checklist: each QCTO outcome, shown / practised / not yet. */
    public function checklist(Request $request, Enrolment $enrolment, CohortProgress $progress): JsonResponse
    {
        if ($enrolment->learner_id !== $this->learner($request)->id) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => ['areas' => $progress->checklist($enrolment)]])->header('Cache-Control', 'private, no-cache');
    }

    /** Attempts from the device, online or queued offline. Safe to send again; see AttemptSync. */
    public function sync(Request $request, AttemptSync $sync): JsonResponse
    {
        $data = $request->validate(['attempts' => ['required', 'array', 'min:1', 'max:'.AttemptSync::MAX_BATCH], 'attempts.*' => ['array']]);
        /** @var list<array<string, mixed>> $items */
        $items = array_values($data['attempts']);

        return response()->json(['data' => $sync->sync($this->learner($request), $items)]);
    }

    public function qcto(Request $request): JsonResponse
    {
        // The learner's own details, including equity and disability.
        return response()->json(['data' => QctoDetails::present($this->learner($request), true, self: true)])->header('Cache-Control', 'no-store');
    }

    public function updateQcto(Request $request): JsonResponse
    {
        $input = $request->validate(QctoController::rules());
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => QctoDetails::present($this->details->update($this->learner($request), $input, $user), true, self: true)])->header('Cache-Control', 'no-store');
    }

    /** @return ($required is true ? Learner : Learner|null) */
    /** 5c-3: the learner's own name-correction request (the latest), and asking for one. */
    public function nameRequest(Request $request): JsonResponse
    {
        return response()->json(['data' => NameRequests::latest($this->learner($request))])->header('Cache-Control', 'no-store');
    }

    public function askName(Request $request, NameRequests $names, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['first_names' => ['required', 'string', 'max:120'], 'surname' => ['required', 'string', 'max:120'], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = $context->tenant();
        $names->ask($tenant, $this->learner($request), $data['first_names'], $data['surname'], $data['reason'], $user);

        return response()->json(['data' => NameRequests::latest($this->learner($request))], 201);
    }

    private function learner(Request $request, bool $required = true): ?Learner
    {
        /** @var User $user */
        $user = $request->user();
        $learner = Learner::query()->where('user_id', $user->id)->first();
        if ($learner === null && $required) {
            throw new NotFoundHttpException('Your provider has not added you to its learner register.');
        }

        return $learner;
    }

    /** @return array{status: string, label: string|null, at: string}|null the newest approved or waiting check-in phone */
    private static function checkInPhone(Learner $learner): ?array
    {
        $d = AttendanceDevice::query()->where('learner_id', $learner->id)->whereIn('status', [AttendanceDevice::ACTIVE, AttendanceDevice::PENDING])
            ->orderByRaw("case when status = 'active' then 0 else 1 end")->latest('created_at')->first();

        return $d === null ? null : ['status' => $d->status, 'label' => $d->label, 'at' => ($d->decided_at ?? $d->created_at)->toIso8601String()];
    }
}
