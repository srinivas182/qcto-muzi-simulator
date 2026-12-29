<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Assessment\AssessorWorkspace;
use App\Assessment\CameraChecks;
use App\Assessment\Decisions;
use App\Assessment\Moderations;
use App\Assessment\TestSittings;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\Moderation;
use App\Models\SittingPhoto;
use App\Models\Tenant;
use App\Models\TestSitting;
use App\Models\User;
use App\Tenancy\TenantContext;
use App\Workplace\Logbook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Learners take knowledge tests; assessors mark short answers (Sprint 5.1b). */
final class TestController extends Controller
{
    public function __construct(
        private readonly TestSittings $sittings,
        private readonly CameraChecks $camera,
        private readonly TenantContext $context,
    ) {}

    /** My summative tasks for a programme, with where I stand on each. */
    public function index(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->mine($request, $enrolment);
        $tasks = AssessmentTask::query()->where('programme_version_id', $enrolment->programme_version_id)->where('status', 'published')->orderBy('position')->get();
        $sittings = TestSitting::query()->where('enrolment_id', $enrolment->id)->orderBy('attempt')->get()->groupBy('assessment_task_id');
        $decisions = AssessmentDecision::query()->where('enrolment_id', $enrolment->id)->orderBy('round')->get()->groupBy('assessment_task_id');

        $appeals = Moderation::query()->where('enrolment_id', $enrolment->id)->where('reason', 'appeal')->get()->keyBy(fn (Moderation $m) => $m->subject_type.'|'.$m->subject_id);
        // The learner may appeal their latest not-yet-competent result, once, within the appeal window.
        $appeal = function (string $type, AssessmentDecision|TestSitting|null $s, ?Carbon $at) use ($appeals): ?array {
            if ($s === null || $s->result !== 'not_yet') {
                return null;
            }
            $m = $appeals->get($type.'|'.$s->id);

            return ['subject_type' => $type, 'subject_id' => $s->id, 'status' => $m?->status, 'note' => $m?->status === 'open' ? null : $m?->note,
                'can' => $m === null && $at !== null && $at->gte(now()->subDays(Moderations::APPEAL_DAYS))];
        };
        $lessonIds = Activity::query()->where('programme_version_id', $enrolment->programme_version_id)->where('kind', Activity::LESSON)->pluck('id', 'code');

        $items = $tasks->map(function (AssessmentTask $t) use ($sittings, $decisions, $lessonIds, $appeal): array {
            if (in_array($t->kind, ['simulator', 'observation'], true)) {
                // Practical tasks: the assessor's latest decision and feedback, linked to the step or lesson.
                $mine = $decisions->get($t->id, collect());
                $last = $mine->last();

                return [
                    'id' => $t->id, 'code' => $t->code, 'title' => $t->title, 'component' => $t->component, 'kind' => $t->kind, 'outcomes' => $t->outcomeCodes(),
                    'minutes' => null, 'questions' => null, 'pass_mark' => null, 'camera' => false, 'simulator_id' => $t->activity_id,
                    'attempts_allowed' => Decisions::roundsAllowed($t), 'attempts_used' => $mine->count(), 'open_sitting' => null, 'waiting_for_marking' => false,
                    'result' => AssessorWorkspace::resultOf($mine), 'best_score' => null,
                    'feedback' => $last === null ? null : ['text' => $last->feedback, 'at' => $last->created_at->toIso8601String(),
                        // where each link opens: the simulator (to practise that step) or the lesson
                        'links' => array_map(fn (array $l) => $l + ['activity_id' => $l['type'] === 'lesson' ? $lessonIds->get($l['ref']) : $t->activity_id], $last->links)],
                    'appeal' => $appeal('decision', $last, $last?->created_at),
                ];
            }
            $mine = $sittings->get($t->id, collect());
            $open = $mine->firstWhere('status', 'open');

            return [
                'id' => $t->id, 'code' => $t->code, 'title' => $t->title, 'component' => $t->component, 'kind' => $t->kind, 'outcomes' => $t->outcomeCodes(),
                'minutes' => $t->settings['minutes'] ?? null, 'questions' => $t->settings['pick'] ?? null, 'pass_mark' => $t->settings['pass_mark'] ?? null,
                'camera' => CameraChecks::required($this->tenant(), $t),
                'attempts_allowed' => $t->settings['attempts'] ?? null, 'attempts_used' => $mine->count(), 'open_sitting' => $open?->id,
                'waiting_for_marking' => $mine->contains('status', 'submitted'),
                'result' => $mine->contains('result', 'competent') ? 'competent' : ($mine->contains('result', 'not_yet') ? 'not_yet' : null),
                'best_score' => $mine->max('score'),
                'appeal' => ($lastMarked = $mine->where('status', 'marked')->sortBy('attempt')->last()) === null ? null : $appeal('sitting', $lastMarked, $lastMarked->marked_at ?? $lastMarked->submitted_at),
            ];
        })->all();
        // Varad, 29 Dec 2026: a learner who is placed at a workplace always finds the logbook here, even when the
        // programme has no logbook task yet (for example a unit-standard curriculum).
        if (! $tasks->contains(fn (AssessmentTask $t) => $t->kind === 'logbook') && Logbook::current($enrolment) !== null) {
            $items[] = ['id' => 'workplace', 'code' => 'WORKPLACE', 'title' => 'Workplace logbook', 'component' => 'workplace', 'kind' => 'logbook', 'outcomes' => [],
                'minutes' => null, 'questions' => null, 'pass_mark' => null, 'camera' => false, 'simulator_id' => null, 'attempts_allowed' => 0, 'attempts_used' => 0,
                'open_sitting' => null, 'waiting_for_marking' => false, 'result' => null, 'best_score' => null, 'appeal' => null];
        }

        return response()->json(['data' => $items]);
    }

    public function start(Request $request, Enrolment $enrolment, AssessmentTask $task): JsonResponse
    {
        $this->mine($request, $enrolment);
        $data = $request->validate(['locale' => ['sometimes', 'string', 'max:5'], 'device' => ['sometimes', 'nullable', 'string', 'max:40'], 'camera_consent' => ['sometimes', 'boolean']]);
        $sitting = $this->sittings->start($this->tenant(), $enrolment, $task, (string) ($data['locale'] ?? 'en'), $data['device'] ?? null, (bool) ($data['camera_consent'] ?? false), $this->user($request));

        return response()->json(['data' => TestSittings::paperFor($sitting)], 201)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, TestSitting $sitting): JsonResponse
    {
        $this->mine($request, $sitting->enrolment);
        $sitting = $this->sittings->closeIfExpired($sitting);

        return response()->json(['data' => $sitting->status === 'open' ? TestSittings::paperFor($sitting) : TestSittings::resultFor($sitting)])->header('Cache-Control', 'no-store');
    }

    /** Save answers; with submit=true, hand the test in. Safe to repeat (answers replace earlier ones). */
    public function save(Request $request, TestSitting $sitting): JsonResponse
    {
        $this->mine($request, $sitting->enrolment);
        $data = $request->validate(['answers' => ['present', 'array'], 'submit' => ['sometimes', 'boolean']]);
        $sitting = $this->sittings->save($sitting, $data['answers'], (bool) ($data['submit'] ?? false), $this->user($request));

        return response()->json(['data' => $sitting->status === 'open' ? TestSittings::paperFor($sitting) : TestSittings::resultFor($sitting)])->header('Cache-Control', 'no-store');
    }

    /** A small photo from a camera-checked sitting. */
    public function photo(Request $request, TestSitting $sitting): JsonResponse
    {
        $this->mine($request, $sitting->enrolment);
        $file = $request->validate(['photo' => ['required', 'file', 'max:60']])['photo'];
        $photo = $this->camera->photo($sitting, $file, $this->user($request));

        return response()->json(['data' => ['id' => $photo->id]], 201);
    }

    /** Assessors and moderators only: one photo of a camera-checked sitting. */
    public function showPhoto(TestSitting $sitting, SittingPhoto $photo): StreamedResponse
    {
        if ($photo->test_sitting_id !== $sitting->id) {
            throw new NotFoundHttpException;
        }

        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, no-store']);
    }

    /** Assessor view: the paper with the learner's answers, the answer key and model answers. */
    public function review(TestSitting $sitting): JsonResponse
    {
        $bank = collect((array) ($sitting->task->content['questions'] ?? []))->keyBy('id');

        return response()->json(['data' => TestSittings::resultFor($sitting) + [
            'enrolment_id' => $sitting->enrolment_id, 'accommodations' => $sitting->accommodations,
            'learner' => $sitting->enrolment->learner->fullName(), 'task' => ['code' => $sitting->task->code, 'title' => $sitting->task->title],
            'camera' => $sitting->camera, 'photos' => SittingPhoto::query()->where('test_sitting_id', $sitting->id)->orderBy('taken_at')->get()->map(fn (SittingPhoto $p) => ['id' => $p->id, 'taken_at' => $p->taken_at->toIso8601String()])->all(),
            'questions' => array_map(function (array $p) use ($bank, $sitting): array {
                $q = (array) $bank->get($p['id']);
                $a = $sitting->answers[$p['id']] ?? null;
                $shown = fn (int $i) => $q['options'][$p['options'][$i] ?? -1] ?? null;

                return ['id' => $p['id'], 'type' => $q['type'], 'prompt' => $q['prompt'], 'marks' => $q['marks'], 'outcome' => $q['outcome'],
                    'answer' => $q['type'] === 'short' ? $a : (is_array($a) ? array_map($shown, $a) : (is_int($a) ? $shown($a) : null)),
                    'key' => $q['type'] === 'short' ? $q['model_answer'] : (is_array($q['answer']) ? array_map(fn (int $i) => $q['options'][$i], $q['answer']) : $q['options'][$q['answer']]),
                    'awarded' => $sitting->marks[$p['id']] ?? null];
            }, $sitting->paper),
        ]]);
    }

    public function mark(Request $request, TestSitting $sitting): JsonResponse
    {
        $data = $request->validate(['marks' => ['required', 'array']]);
        $marked = $this->sittings->mark($sitting, $data['marks'], $this->user($request));

        return response()->json(['data' => TestSittings::resultFor($marked)]);
    }

    private function mine(Request $request, Enrolment $e): void
    {
        $learner = Learner::query()->where('user_id', $this->user($request)->id)->first();
        if ($learner === null || $e->learner_id !== $learner->id) {
            throw new NotFoundHttpException;
        }
    }

    private function tenant(): Tenant
    {
        return $this->context->tenant() ?? throw new NotFoundHttpException;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
