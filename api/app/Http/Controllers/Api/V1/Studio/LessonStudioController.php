<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Http\Controllers\Controller;
use App\Jobs\MakeAvatarVideo;
use App\Jobs\MakeClassroomVideo;
use App\Learning\ActivityCatalogue;
use App\Learning\ContentAssets;
use App\Learning\LessonContent;
use App\Learning\LessonStudio;
use App\Learning\ScenarioContent;
use App\Learning\ScenarioStudio;
use App\Learning\SimulatorLock;
use App\Models\Activity;
use App\Models\ContentAsset;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Programmes\SourceExcerpts;
use App\Video\ClassroomBatch;
use App\Video\ClassroomVideos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** HQ Course Studio: a programme's lessons and scenarios, lesson drafts, AI help, review and publishing. */
final class LessonStudioController extends Controller
{
    public function __construct(
        private readonly LessonStudio $studio,
        private readonly ScenarioStudio $scenarios,
        private readonly ActivityCatalogue $catalogue,
    ) {}

    public function index(Programme $programme): JsonResponse
    {
        $version = $this->publishedVersion($programme);
        $activities = Activity::query()->where('programme_version_id', $version->id)->orderBy('position')->get();

        return response()->json(['data' => [
            'version' => $version->number,
            'activities' => $activities->map(fn (Activity $a) => $this->summary($a))->all(),
            'outcomes' => DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('position')->get(['code', 'statement'])->all(),
        ]]);
    }

    /**
     * Srini, 21 Dec 2026: every live simulator of a programme with its content (published, and any draft being
     * edited), so HQ's "Check every simulator" can play each guided path and list a step a learner could not do.
     */
    public function simulatorCheck(Programme $programme): JsonResponse
    {
        $version = $this->publishedVersion($programme);
        $activities = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->where('status', '<>', 'retired')->orderBy('position')->get();

        return response()->json(['data' => $activities->map(fn (Activity $a) => [
            'id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'content' => $a->content, 'draft' => $a->draft,
        ])->values()->all()])->header('Cache-Control', 'no-store');
    }

    /** Scenario Studio and Course Studio home: every lesson or scenario of every published programme. */
    public function all(Request $request): JsonResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in([Activity::LESSON, Activity::SCENARIO])]])['kind'];
        $versions = ProgrammeVersion::query()->where('status', ProgrammeVersion::PUBLISHED)->with('programme:id,code,title,prefix')->get()->keyBy('id');
        $activities = Activity::query()->whereIn('programme_version_id', $versions->keys())->where('kind', $kind)->orderBy('position')->get();

        // Studio cards (13 Dec 2026): per programme, its outcomes and how many have content of this kind.
        $outcomes = DB::table('outcomes')->whereIn('programme_version_id', $versions->keys())->select('programme_version_id', DB::raw('count(*) as n'))->groupBy('programme_version_id')->pluck('n', 'programme_version_id');
        $covered = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
            ->whereIn('activities.programme_version_id', $versions->keys())->where('activities.kind', $kind)->where('activities.status', '<>', 'retired')
            ->select('activities.programme_version_id', DB::raw('count(distinct activity_outcomes.outcome_code) as n'))->groupBy('activities.programme_version_id')->pluck('n', 'programme_version_id');

        return response()->json(['data' => $versions->sortBy(fn (ProgrammeVersion $v) => $v->programme->title)->values()->map(fn (ProgrammeVersion $v) => [
            'code' => $v->programme->code, 'title' => $v->programme->title, 'prefix' => $v->programme->prefix,
            'outcomes' => (int) ($outcomes[$v->id] ?? 0), 'covered' => (int) ($covered[$v->id] ?? 0),
            'activities' => $activities->where('programme_version_id', $v->id)->values()->map(fn (Activity $a) => $this->summary($a))->all(),
        ])->all()]);
    }

    /**
     * Studio (13 Dec 2026): HQ drags lessons (or simulators) into the order learners meet them. Only the positions of
     * the items named change, among themselves; other kinds keep theirs.
     */
    public function order(Request $request, Programme $programme): JsonResponse
    {
        $version = $this->publishedVersion($programme);
        $data = $request->validate(['kind' => ['required', Rule::in([Activity::LESSON, Activity::SCENARIO])], 'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['uuid']]);
        $items = Activity::query()->where('programme_version_id', $version->id)->where('kind', $data['kind'])->whereIn('id', $data['ids'])->get()->keyBy('id');
        if ($items->count() !== count(array_unique($data['ids']))) {
            throw ValidationException::withMessages(['ids' => 'Reorder only this programme\'s items.']);
        }
        $slots = $items->pluck('position')->sort()->values();
        DB::transaction(function () use ($data, $items, $slots): void {
            foreach (array_values($data['ids']) as $i => $id) {
                $items[$id]->forceFill(['position' => $slots[$i]])->save();
            }
        });
        app(AuditLogger::class)->record('activities.reordered', $programme, null, ['kind' => $data['kind'], 'count' => count($data['ids'])], $this->actor($request));

        return response()->json(['data' => ['ok' => true]]);
    }

    public function store(Request $request, Programme $programme): JsonResponse
    {
        $version = $this->publishedVersion($programme);
        $data = $request->validate([
            'kind' => ['required', Rule::in([Activity::LESSON, Activity::SCENARIO])],
            'title' => ['required', 'string', 'max:200'], 'summary' => ['nullable', 'string', 'max:500'],
            'minutes' => ['sometimes', 'integer', 'min:1', 'max:120'], 'weight' => ['sometimes', 'integer', 'min:1', 'max:10'], 'required' => ['sometimes', 'boolean'],
            'outcomes' => ['required', 'array', 'min:1', 'max:12'], 'outcomes.*' => ['string', 'max:20'],
        ]);
        $data['kind'] === Activity::SCENARIO && app(SimulatorLock::class)->assertOpen();
        $letter = $data['kind'] === Activity::SCENARIO ? 'S' : 'L';
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', $data['kind'])->count() + 1;
        do {
            $code = sprintf('%s-%s%02d', $programme->prefix, $letter, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());
        /** @var list<string> $outcomes */
        $outcomes = array_values($data['outcomes']);
        $activity = DB::transaction(fn () => $this->catalogue->create($version, ['code' => $code] + array_intersect_key($data, array_flip(['kind', 'title', 'summary', 'minutes', 'weight', 'required'])), $outcomes, $this->actor($request)));

        return response()->json(['data' => $this->detail($activity)], 201);
    }

    public function show(Activity $activity): JsonResponse
    {
        return response()->json(['data' => $this->detail($activity)]);
    }

    /**
     * SS-2: the passages of the programme's own material (its module pack) that teach this activity's outcomes, the
     * same ones an AI draft is given. HQ content only.
     */
    public function material(Activity $activity, SourceExcerpts $excerpts): JsonResponse
    {
        $outcomes = DB::table('outcomes')->where('programme_version_id', $activity->programme_version_id)->whereIn('code', $activity->outcomeCodes())->get(['code', 'statement']);

        return response()->json(['data' => $excerpts->for($activity->version->programme_id, $outcomes, SourceExcerpts::LESSON_KINDS)]);
    }

    public function update(Request $request, Activity $activity): JsonResponse
    {
        $this->simulatorsOpen($activity);
        $input = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'], 'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'minutes' => ['sometimes', 'integer', 'min:1', 'max:120'], 'weight' => ['sometimes', 'integer', 'min:1', 'max:10'], 'required' => ['sometimes', 'boolean'],
            'blocks' => ['sometimes', 'array', 'max:'.LessonContent::MAX_BLOCKS], 'scenario' => ['sometimes', 'array'], 'i18n' => ['sometimes', 'array'], 'checked' => ['sometimes', 'boolean'], 'played' => ['sometimes', 'boolean'], // SC-3
            'family' => ['sometimes', 'nullable', 'string', 'max:60'], 'difficulty' => ['sometimes', 'nullable', 'in:'.implode(',', Activity::DIFFICULTIES)],
        ]);
        $saved = $activity->kind === Activity::SCENARIO
            ? $this->scenarios->save($activity, array_diff_key($input, ['blocks' => 1]), $this->actor($request))
            : $this->studio->save($activity, array_diff_key($input, ['scenario' => 1]), $this->actor($request));

        return response()->json(['data' => $this->detail($saved)]);
    }

    /** Make the presenter video for an avatar block (W4.1): queued; the lesson draft gets the video when it is ready. */
    public function avatar(Request $request, Activity $activity, AvatarVideos $heygen): JsonResponse
    {
        $data = $request->validate(['block_id' => ['required', 'string', 'regex:/^[a-z0-9]{6,12}$/']]);
        $block = collect(LessonStudio::draftOf($activity)['blocks'])->firstWhere('id', $data['block_id']);
        if (($block['type'] ?? '') !== 'avatar') {
            throw ValidationException::withMessages(['block_id' => 'Choose a presenter block.']);
        }
        if (! $heygen->configured()) {
            throw ValidationException::withMessages(['block_id' => 'Add the HeyGen or Synthesia key in HQ Settings first. Until then, learners see the animated narrator.']);
        }
        // One video per click: a second click while it is being made would pay for another (13 Dec 2026).
        $now = MakeAvatarVideo::statusOf($activity->id, $data['block_id']);
        if (($now['status'] ?? null) === 'making' && Carbon::parse($now['at'])->diffInMinutes(now()) < 70) {
            throw ValidationException::withMessages(['block_id' => 'This video is already being made. It appears here when it is ready.']);
        }
        /** @var User $actor */
        $actor = $request->user();
        Cache::put(MakeAvatarVideo::statusKey($activity->id, $data['block_id']), ['status' => 'making', 'at' => now()->toIso8601String()], now()->addDays(7));
        MakeAvatarVideo::dispatch($activity->id, $data['block_id'], $actor->id);
        app(AuditLogger::class)->record('activities.avatar_requested', $activity, null, ['block' => $data['block_id']], $actor);

        return response()->json(['data' => ['queued' => true]], 202);
    }

    public function aiDraft(Request $request, Activity $activity): JsonResponse
    {
        $this->lessonOnly($activity);

        return response()->json(['data' => $this->detail($this->studio->aiDraft($activity, $this->actor($request)))]);
    }

    /** 13 Dec 2026: "Write with AI" for a presenter block; the author reads it, edits it and saves. */
    public function avatarScript(Request $request, Activity $activity): JsonResponse
    {
        $this->lessonOnly($activity);
        $data = $request->validate(['presenter' => ['nullable', Rule::in(LessonContent::PRESENTERS)]]);
        $script = $this->studio->avatarScript($activity, $data['presenter'] ?? 'thandi');
        app(AuditLogger::class)->record('activities.avatar_script_drafted', $activity, null, [], $this->actor($request));

        return response()->json(['data' => ['script' => $script]]);
    }

    /**
     * V-1 "Write with AI" for the classroom video: writes the whole script (scenes with slides and spoken words) and
     * puts it in the lesson's classroom block, made at the top (after the presenter intro) when there is none.
     */
    public function classroomScript(Request $request, Activity $activity): JsonResponse
    {
        $this->lessonOnly($activity);
        $data = $request->validate(['presenter' => ['nullable', Rule::in(LessonContent::PRESENTERS)]]);
        $saved = $this->studio->writeClassroom($activity, $data['presenter'] ?? 'thandi', $this->actor($request));

        return response()->json(['data' => $this->detail($saved)]);
    }

    /** V-1: before "Make video": how long, what it should cost, HeyGen's live balance, and whether it can start. */
    public function classroomEstimate(Request $request, Activity $activity, ClassroomVideos $videos): JsonResponse
    {
        $block = $this->classroomBlock($request, $activity);

        return response()->json(['data' => $videos->check($block['scenes'], (string) ($block['presenter'] ?? 'thandi'))]);
    }

    /** V-1: make the classroom video once HQ has confirmed the estimate. Refused when HeyGen's balance is too low. */
    public function classroomVideo(Request $request, Activity $activity, ClassroomVideos $videos): JsonResponse
    {
        $block = $this->classroomBlock($request, $activity);
        $now = MakeClassroomVideo::statusOf($activity->id, (string) $block['id']);
        if (($now['status'] ?? null) === 'making' && Carbon::parse($now['at'])->diffInMinutes(now()) < 200) {
            throw ValidationException::withMessages(['block_id' => 'This video is already being made. It appears here when it is ready.']);
        }
        $check = $videos->check($block['scenes'], (string) ($block['presenter'] ?? 'thandi'));
        if (! $check['enough']) {
            throw ValidationException::withMessages(['balance' => (string) ($check['message'] ?? 'Your HeyGen balance is not sufficient.')]);
        }
        /** @var User $actor */
        $actor = $request->user();
        Cache::put(MakeClassroomVideo::statusKey($activity->id, (string) $block['id']), ['status' => 'making', 'at' => now()->toIso8601String()], now()->addDays(7));
        MakeClassroomVideo::dispatch($activity->id, (string) $block['id'], $actor->id);
        app(AuditLogger::class)->record('activities.classroom_video_requested', $activity, null, ['block' => $block['id'], 'estimate_usd' => $check['cost'], 'seconds' => $check['seconds']], $actor);

        return response()->json(['data' => ['queued' => true]], 202);
    }

    /** V-2: every lesson's classroom video state, the total length and cost still to make, and HeyGen's balance. */
    public function classroomAll(Programme $programme, ClassroomBatch $batch): JsonResponse
    {
        return response()->json(['data' => $batch->overview($programme)])->header('Cache-Control', 'private, no-cache');
    }

    /** V-2: queue the AI classroom script for every lesson that has none. */
    public function classroomWriteAll(Request $request, Programme $programme, ClassroomBatch $batch): JsonResponse
    {
        $data = $request->validate(['presenter' => ['nullable', Rule::in(LessonContent::PRESENTERS)]]);
        $n = $batch->writeAll($programme, $data['presenter'] ?? 'thandi', $this->actor($request));
        app(AuditLogger::class)->record('programmes.classroom_scripts_queued', $programme, null, ['lessons' => $n], $this->actor($request));

        return response()->json(['data' => ['queued' => $n] + $batch->overview($programme)], 202);
    }

    /** V-2: make every video that has a script and none yet, only when HeyGen's balance covers them all. */
    public function classroomMakeAll(Request $request, Programme $programme, ClassroomBatch $batch): JsonResponse
    {
        $n = $batch->makeAll($programme, $this->actor($request));
        app(AuditLogger::class)->record('programmes.classroom_videos_requested', $programme, null, ['videos' => $n], $this->actor($request));

        return response()->json(['data' => ['started' => $n] + $batch->overview($programme)], 202);
    }

    /** @return array<string, mixed> the classroom block named in the request, saved with its script */
    private function classroomBlock(Request $request, Activity $activity): array
    {
        $this->lessonOnly($activity);
        $data = $request->validate(['block_id' => ['required', 'string', 'regex:/^[a-z0-9]{6,12}$/']]);
        $block = collect(LessonStudio::draftOf($activity)['blocks'])->firstWhere('id', $data['block_id']);
        if (($block['type'] ?? '') !== 'classroom' || ($block['scenes'] ?? []) === []) {
            throw ValidationException::withMessages(['block_id' => 'Write the classroom script first (Write with AI), and save it.']);
        }

        return $block;
    }

    /** W11: a whole simulator from one description; created as an AI draft for preview, review and publishing. */
    public function describe(Request $request, Programme $programme): JsonResponse
    {
        app(SimulatorLock::class)->assertOpen();
        $data = $request->validate(['description' => ['required', 'string', 'min:20', 'max:1500']]);

        return response()->json(['data' => $this->detail($this->scenarios->fromDescription($programme, $data['description'], $this->actor($request)))], 201);
    }

    /** W11: improve a simulator's draft with feedback, instead of starting again. */
    public function improve(Request $request, Activity $activity): JsonResponse
    {
        $this->simulatorsOpen($activity);
        abort_unless($activity->kind === Activity::SCENARIO, 422, 'Only simulators can be improved this way.');
        $data = $request->validate(['feedback' => ['required', 'string', 'min:10', 'max:1500']]);

        return response()->json(['data' => $this->detail($this->scenarios->aiImprove($activity, $data['feedback'], $this->actor($request)))]);
    }

    public function translate(Request $request, Activity $activity): JsonResponse
    {
        $this->simulatorsOpen($activity);
        $data = $request->validate(['locales' => ['required', 'array', 'min:1'], 'locales.*' => [Rule::in(LessonContent::LOCALES)]]);
        /** @var list<string> $locales */
        $locales = array_values($data['locales']);

        $done = $activity->kind === Activity::SCENARIO ? $this->scenarios->aiTranslate($activity, $locales, $this->actor($request)) : $this->studio->aiTranslate($activity, $locales, $this->actor($request));

        return response()->json(['data' => $this->detail($done)]);
    }

    public function review(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(['en', ...LessonContent::LOCALES])], 'reviewed' => ['required', 'boolean']]);

        $done = $activity->kind === Activity::SCENARIO
            ? $this->scenarios->review($activity, $data['locale'], (bool) $data['reviewed'], $this->actor($request))
            : $this->studio->review($activity, $data['locale'], (bool) $data['reviewed'], $this->actor($request));

        return response()->json(['data' => $this->detail($done)]);
    }

    public function publish(Request $request, Activity $activity): JsonResponse
    {
        $this->simulatorsOpen($activity);
        $done = $activity->kind === Activity::SCENARIO ? $this->scenarios->publish($activity, $this->actor($request)) : $this->studio->publish($activity, $this->actor($request));

        return response()->json(['data' => $this->detail($done)]);
    }

    public function upload(Request $request, ContentAssets $assets): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['image', 'audio', 'video'])], 'file' => ['required', 'file', 'max:25600']]);

        return response()->json(['data' => $assets->store($data['file'], $data['kind'], $this->actor($request))->present()], 201);
    }

    /** @return array<string, mixed> */
    private function summary(Activity $a): array
    {
        $draft = $a->kind === Activity::SCENARIO ? ScenarioStudio::draftOf($a) + ['blocks' => []] : LessonStudio::draftOf($a);

        return [
            'id' => $a->id, 'kind' => $a->kind, 'code' => $a->code, 'title' => $a->title, 'summary' => $a->summary, 'minutes' => $a->minutes,
            'weight' => $a->weight, 'required' => $a->required, 'status' => $a->status, 'content_version' => $a->content_version,
            'has_draft' => $a->draft !== null && empty($a->draft['live']), 'blocks' => count($draft['blocks']),
            'awaiting_review' => $a->status === Activity::PUBLISHED && ! isset(((array) $a->content)['review']['en']['by']),
            // A lesson with a presenter (avatar) video made, live or in its draft.
            'has_video' => $a->kind === Activity::LESSON && collect([...(((array) $a->content)['blocks'] ?? []), ...(((array) $a->draft)['blocks'] ?? [])])
                ->contains(fn ($b) => is_array($b) && ($b['type'] ?? '') === 'avatar' && ! empty($b['video_asset_id'])), 'steps' => count($draft['scenario']['steps'] ?? []), 'outcomes' => $a->outcomeCodes(),
            'family' => $a->family, 'difficulty' => $a->difficulty, 'level' => $a->kind === Activity::SCENARIO ? $a->level() : null,
            'review' => array_map(fn ($r) => isset($r['by']) ? 'reviewed' : 'ai', $draft['review']),
            'published_at' => $a->published_at?->toIso8601String(),
        ];
    }

    /** SC-1: a simulator is changed only while HQ has editing unlocked. */
    private function simulatorsOpen(Activity $a): void
    {
        $a->kind === Activity::SCENARIO && app(SimulatorLock::class)->assertOpen();
    }

    /** @return array<string, mixed> */
    private function detail(Activity $a): array
    {
        if ($a->kind === Activity::SCENARIO) {
            $draft = ScenarioStudio::draftOf($a);

            return $this->summary($a) + [
                'draft' => $draft,
                'problems' => ScenarioStudio::problems($draft),
                'outcome_details' => DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->whereIn('code', $a->outcomeCodes())
                    ->orderBy('position')->get(['code', 'statement'])->all(),
                'lessons' => Activity::query()->where('programme_version_id', $a->programme_version_id)->where('kind', Activity::LESSON)->orderBy('position')->get(['code', 'title'])->all(),
                'scenes' => ScenarioContent::scenes(),
                'ai_ready' => app(Claude::class)->configured(),
                'locked' => app(SimulatorLock::class)->locked(), // SC-1
                // W11: the description it was made from, and the feedback applied since.
                'prompt' => ((array) ($a->draft ?? $a->content ?? []))['prompt'] ?? null,
                'feedback' => array_values((array) (((array) ($a->draft ?? $a->content ?? []))['feedback'] ?? [])),
            ];
        }
        $draft = LessonStudio::draftOf($a);
        $assetIds = collect($draft['blocks'])->flatMap(fn ($b) => [$b['asset_id'] ?? null, $b['low_asset_id'] ?? null, $b['audio_asset_id'] ?? null, $b['video_asset_id'] ?? null, $b['captions_asset_id'] ?? null])->filter()->unique()->values();

        return $this->summary($a) + [
            'draft' => $draft,
            'problems' => LessonContent::clean($draft['blocks'])[1],
            'outcome_details' => DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->whereIn('code', $a->outcomeCodes())
                ->orderBy('position')->get(['code', 'statement'])->all(),
            'scenarios' => Activity::query()->where('programme_version_id', $a->programme_version_id)->where('kind', Activity::SCENARIO)->orderBy('position')->get(['code', 'title'])->all(),
            'assets' => ContentAsset::query()->whereIn('id', $assetIds->filter(fn ($id) => preg_match('/^[0-9a-f-]{36}$/', (string) $id) === 1))->get()->mapWithKeys(fn (ContentAsset $x) => [$x->id => $x->present()]),
            'ai_ready' => app(Claude::class)->configured(),
            // Presenter videos: making (since when), ready, or failed with the service's reason, per avatar block.
            'videos' => (object) collect($draft['blocks'])->whereIn('type', ['avatar', 'classroom'])->mapWithKeys(fn ($b) => [$b['id'] => $b['type'] === 'classroom'
                ? MakeClassroomVideo::statusOf($a->id, (string) $b['id']) : MakeAvatarVideo::statusOf($a->id, (string) $b['id'])])->filter()->all(),
        ];
    }

    private function publishedVersion(Programme $programme): ProgrammeVersion
    {
        $v = ProgrammeVersion::query()->where('programme_id', $programme->id)->where('status', ProgrammeVersion::PUBLISHED)->first();
        if ($v === null) {
            throw ValidationException::withMessages(['programme' => 'Publish the programme first; lessons belong to a published version.']);
        }

        return $v;
    }

    private function lessonOnly(Activity $a): void
    {
        if ($a->kind !== Activity::LESSON) {
            throw ValidationException::withMessages(['activity' => 'Scenarios are built in Scenario Studio.']);
        }
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
