<?php

declare(strict_types=1);

namespace App\Learning;

use App\Avatar\TrainerPresenters;
use App\CodeRun\PracticeJobs;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\ContentAsset;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Speech\Speech;
use App\Speech\SpeechTexts;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * What a learner's device receives: one lesson, one scenario, or a whole programme as an offline pack.
 * The same shapes are used online and offline, so the apps render them the same way.
 */
final class LearnContent
{
    /** Pack format version: raise it when the shape changes so devices fetch a fresh pack. */
    public const PACK_FORMAT = 1;

    public static function locale(mixed $requested): string
    {
        return in_array($requested, LessonContent::LOCALES, true) ? (string) $requested : 'en';
    }

    /**
     * @param  Collection<int, Activity>|null  $scenarios
     * @return array<string, mixed>
     */
    public static function lesson(Activity $a, string $locale, ?Collection $scenarios = null): array
    {
        // P3-1: the question bank is practised in the unit's tests, not read in the lesson.
        $blocks = array_values(array_filter(LessonContent::localise($a->content ?? [], $locale), fn (array $b) => ($b['bank'] ?? false) !== true));
        $scenarios ??= self::published($a->programme_version_id, Activity::SCENARIO);
        $served = $locale === 'en' || isset($a->content['review'][$locale]['by']) ? $locale : 'en';
        if ($served === 'en') {
            // A4: the academy's own trainer presents the intro where they made it (English, like the stock videos).
            [$blocks] = TrainerPresenters::apply($a, $blocks, $a->content ?? []);
        }
        $assetIds = collect($blocks)->flatMap(fn ($b) => [$b['asset_id'] ?? null, $b['low_asset_id'] ?? null, $b['audio_asset_id'] ?? null, $b['video_asset_id'] ?? null, $b['captions_asset_id'] ?? null])
            ->filter(fn ($id) => preg_match('/^[0-9a-f-]{36}$/', (string) $id) === 1)->unique();

        return [
            'id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'minutes' => $a->minutes, 'content_version' => $a->content_version,
            'locale' => $served, 'blocks' => $blocks,
            // Natural voices (W2.4): per block, its clips in reading order, only when every piece was made.
            'audio' => self::lessonAudio($blocks, $served),
            'assets' => ContentAsset::query()->whereIn('id', $assetIds)->get()->mapWithKeys(fn (ContentAsset $x) => [$x->id => $x->present()])->all(),
            'scenarios' => $scenarios->map(fn (Activity $s) => ['id' => $s->id, 'code' => $s->code, 'title' => $s->title])->keyBy('code')->all(),
        ];
    }

    /**
     * @param  Collection<int, Activity>|null  $lessons
     * @return array<string, mixed>
     */
    public static function scenario(Enrolment $e, Activity $a, string $locale, ?Collection $lessons = null): array
    {
        $best = Attempt::query()->where('enrolment_id', $e->id)->where('activity_id', $a->id)->whereNotNull('finished_at')
            ->get(['mode', 'score', 'result'])->groupBy('mode')
            ->map(fn ($list) => ['best' => (int) $list->max('score'), 'tries' => $list->count(), 'passed' => $list->contains(fn (Attempt $x) => (bool) ($x->result['passed'] ?? false))]);
        $lessons ??= self::published($a->programme_version_id, Activity::LESSON);

        $served = $locale === 'en' || isset($a->content['review'][$locale]['by']) ? $locale : 'en';
        $content = ScenarioContent::localise($a->content ?? [], $locale);

        return [
            'id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'summary' => $a->summary, 'minutes' => $a->minutes, 'content_version' => $a->content_version,
            'locale' => $served,
            'content' => $content,
            // Natural voices (W2.3): the clip for each instruction and customer line, where one was made.
            'audio' => self::audio($content, $served),
            'lessons' => $lessons->pluck('id', 'code')->all(),
            'results' => ['practice' => $best->get('practice'), 'job' => $best->get('job')],
            // Sprint 6.3b: the learner may type their own words to an AI customer (conversations only, needs a connection).
            // P2d: new coding practice jobs by AI, proven by the code runner (build and fix jobs).
            'ai_practice' => PracticeJobs::eligible($a) && app(PracticeJobs::class)->available(),
            'roleplay' => (ScenarioContent::sceneKits()[$a->content['scene'] ?? ''] ?? '') === 'talk' && app(Roleplay::class)->available(app(TenantContext::class)->tenant()),
        ];
    }

    /**
     * Voice clips for a simulator: per step, the instruction (narrator) and the customer's line (customer's voice).
     * Only clips already made; none are made while a learner waits.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, array{prompt: string|null, line: string|null}>
     */
    public static function audio(array $content, string $lang): array
    {
        $customer = ($content['voice'] ?? 'female') === 'male' ? 'male' : 'female';
        $wanted = [];
        foreach ((array) ($content['steps'] ?? []) as $step) {
            $id = (string) ($step['id'] ?? '');
            $wanted["{$id}\0prompt"] = ['text' => (string) ($step['prompt'] ?? ''), 'lang' => $lang, 'gender' => 'female'];
            $wanted["{$id}\0line"] = ['text' => (string) ($step['line'] ?? ''), 'lang' => $lang, 'gender' => $customer];
        }
        $out = [];
        foreach (app(Speech::class)->existingMany($wanted) as $key => $url) {
            [$id, $field] = explode("\0", $key);
            $out[$id][$field] = $url;
        }

        return array_filter($out, fn (array $a) => ($a['prompt'] ?? null) !== null || ($a['line'] ?? null) !== null);
    }

    /**
     * Voice clips for a lesson: per block, the clips for its pieces in order. A block is left out unless all of
     * its pieces have a clip, so the app never reads half a paragraph in one voice and the rest in another.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, list<string>>
     */
    public static function lessonAudio(array $blocks, string $lang): array
    {
        $wanted = [];
        foreach ($blocks as $b) {
            foreach (SpeechTexts::blockPieces($b) as $i => $piece) {
                $wanted[$b['id']."\0".$i] = ['text' => $piece, 'lang' => $lang, 'gender' => 'female'];
            }
        }
        $out = [];
        $missing = [];
        foreach (app(Speech::class)->existingMany($wanted) as $key => $url) {
            [$id] = explode("\0", $key);
            $url === null ? $missing[$id] = true : $out[$id][] = $url;
        }

        return array_diff_key($out, $missing);
    }

    /**
     * A whole programme for offline use: every published lesson and scenario in one language, the files they
     * use, and the app's 3D view. `version` changes whenever any of it does, so a device can ask "anything new?"
     * with If-None-Match and get a 304 back.
     *
     * @return array<string, mixed>
     */
    public static function pack(Tenant $tenant, Enrolment $e, string $locale): array
    {
        $lessons = self::published($e->programme_version_id, Activity::LESSON);
        $scenarios = self::published($e->programme_version_id, Activity::SCENARIO);
        $lessonData = $lessons->map(fn (Activity $a) => self::lesson($a, $locale, $scenarios))->keyBy('id')->all();
        $scenarioData = $scenarios->map(fn (Activity $a) => array_diff_key(self::scenario($e, $a, $locale, $lessons), ['results' => 1]))->keyBy('id')->all();
        $assets = collect($lessonData)->flatMap(fn ($l) => array_values($l['assets']))->unique('id')->values()->all();
        $host = 'https://'.DomainService::primaryHost($tenant);
        $runtime = ['url' => $host.'/embed/sim-3d.html', 'desk_url' => $host.'/embed/sim-desk.html', 'scenes' => array_keys(ScenarioContent::scenes())];
        // J2: practice tests and recaps work offline too (questions only; the phone marks and syncs later).
        $body = ['lessons' => $lessonData, 'scenarios' => $scenarioData, 'assets' => $assets, 'runtime' => $runtime, 'practice' => LearningPath::offline($e, $locale)];

        return [
            'format' => self::PACK_FORMAT, 'enrolment_id' => $e->id, 'locale' => $locale,
            'version' => substr(hash('sha256', self::PACK_FORMAT.'|'.json_encode($body)), 0, 16),
            'built_at' => now()->toIso8601String(),
            'bytes' => strlen((string) json_encode($body)) + (int) collect($assets)->sum('bytes'),
        ] + $body;
    }

    /** @return Collection<int, Activity> */
    private static function published(string $versionId, string $kind): Collection
    {
        return Activity::query()->where('programme_version_id', $versionId)->where('kind', $kind)->where('status', Activity::PUBLISHED)->orderBy('position')->get();
    }
}
