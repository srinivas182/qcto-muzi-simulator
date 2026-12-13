<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\Claude;
use App\Learning\LessonContent;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use Illuminate\Support\Facades\DB;

/**
 * The HQ production board (Sprint 6.4): one view of how far a programme's content has come.
 *
 * For each QCTO outcome, by duty area: the lesson that teaches it, the simulator steps that practise it, the
 * questions that test it, and whether the linked content is translated and reviewed. For each lesson and
 * scenario, the quality gates it must pass before it reaches learners. Everything is worked out from the content
 * itself, so the board can never drift from what learners actually get.
 */
final class ProductionBoard
{
    /** Translations a learner can choose (English is the source). */
    private const LOCALES = LessonContent::LOCALES;

    /** Reading level: average words per sentence above this is hard for a second-language reader. */
    public const MAX_WORDS_PER_SENTENCE = 20;

    /** …or more than this share of very long words (12+ letters). */
    public const MAX_LONG_WORDS = 0.12;

    /** @return array<string, mixed> */
    public function forProgramme(Programme $programme): array
    {
        $version = $programme->published()->first() ?? $programme->versions()->orderByDesc('number')->first();
        if (! $version instanceof ProgrammeVersion) {
            return ['version' => null, 'summary' => $this->summary([], []), 'duty_areas' => [], 'items' => []];
        }
        $areas = DB::table('duty_areas')->where('programme_version_id', $version->id)->orderBy('number')->get(['id', 'number', 'title']);
        $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('position')->get(['code', 'statement', 'duty_area_id']);
        $activities = Activity::query()->where('programme_version_id', $version->id)->orderBy('position')->get();
        $links = DB::table('activity_outcomes')->whereIn('activity_id', $activities->pluck('id'))->get(['activity_id', 'outcome_code'])->groupBy('activity_id');
        $tasks = AssessmentTask::query()->where('programme_version_id', $version->id)->get();

        $items = [];
        $byOutcome = [];
        foreach ($activities as $a) {
            $item = $this->item($a, $links->get($a->id, collect())->pluck('outcome_code')->all());
            $items[] = $item;
            foreach ($item['outcomes'] as $code) {
                $byOutcome[$code][$a->kind][] = $item;
            }
            foreach ($item['step_outcomes'] as $code) {
                $byOutcome[$code]['step'][] = $item;
            }
        }
        $questions = [];
        foreach ($tasks as $t) {
            $published = $t->status === 'published';
            foreach ((array) (($published ? $t->content : ($t->draft ?? $t->content))['questions'] ?? []) as $q) {
                if (is_array($q) && is_string($q['outcome'] ?? null)) {
                    $questions[$q['outcome']][$published ? 'published' : 'draft'] = ($questions[$q['outcome']][$published ? 'published' : 'draft'] ?? 0) + 1;
                }
            }
        }

        $rows = [];
        foreach ($outcomes as $o) {
            $lessons = $byOutcome[$o->code][Activity::LESSON] ?? [];
            $sims = array_merge($byOutcome[$o->code]['step'] ?? [], $byOutcome[$o->code][Activity::SCENARIO] ?? []);
            $linked = array_merge($lessons, $sims);
            $rows[] = [
                'code' => $o->code, 'statement' => $o->statement, 'duty_area' => $o->duty_area_id,
                'lesson' => $this->best($lessons), 'simulator' => $this->best($sims),
                'questions' => ['published' => $questions[$o->code]['published'] ?? 0, 'draft' => $questions[$o->code]['draft'] ?? 0],
                'translations' => $linked === [] ? null : (collect($linked)->every(fn ($i) => $i['languages'] === self::LOCALES) ? 'all' : (collect($linked)->contains(fn ($i) => $i['languages'] !== []) ? 'some' : 'none')),
                'items' => array_values(array_unique(array_column($linked, 'id'))),
            ];
        }

        return [
            'version' => $version->number,
            'summary' => $this->summary($rows, $items),
            'duty_areas' => $areas->map(fn ($d) => ['id' => $d->id, 'number' => $d->number, 'title' => $d->title, 'outcomes' => array_column(array_filter($rows, fn ($r) => $r['duty_area'] === $d->id), 'code'),
                'drafting' => BatchDrafting::progress($programme->id, (string) $d->id)])->all(),
            'ai_ready' => app(Claude::class)->configured(),
            'outcomes' => $rows,
            'items' => $items,
        ];
    }

    /**
     * One lesson or scenario: where it stands and which gates it still fails.
     *
     * @param  list<string>  $outcomes
     * @return array<string, mixed>
     */
    private function item(Activity $a, array $outcomes): array
    {
        $d = (array) ($a->draft ?? $a->content);
        $review = (array) ($d['review'] ?? []);
        $languages = array_values(array_filter(self::LOCALES, fn ($l) => isset($review[$l]['by'])));
        $texts = [];
        $stepOutcomes = [];
        $gates = [];
        if ($a->kind === Activity::SCENARIO) {
            $steps = array_values(array_filter((array) ($d['steps'] ?? []), 'is_array'));
            $noWhy = array_values(array_map(fn ($s) => (string) $s['id'], array_filter($steps, fn ($s) => trim((string) ($s['why'] ?? '')) === '')));
            $noWhy !== [] && $gates[] = ['gate' => 'why', 'steps' => $noWhy];
            $steps === [] && $gates[] = ['gate' => 'empty'];
            foreach ($steps as $s) {
                is_string($s['outcome'] ?? null) && $s['outcome'] !== '' && $stepOutcomes[] = $s['outcome'];
                array_push($texts, (string) ($s['prompt'] ?? ''), (string) ($s['why'] ?? ''), (string) ($s['line'] ?? ''), ...array_map('strval', (array) ($s['options'] ?? [])));
            }
        } else {
            $blocks = array_values(array_filter((array) ($d['blocks'] ?? []), 'is_array'));
            $blocks === [] && $gates[] = ['gate' => 'empty'];
            foreach ($blocks as $b) {
                foreach (LessonContent::TEXT_FIELDS[$b['type'] ?? ''] ?? [] as $f) {
                    array_push($texts, ...array_map('strval', (array) ($b[$f] ?? [])));
                }
            }
        }
        $reading = self::reading(implode('. ', array_filter($texts)));
        $reading['hard'] && $gates[] = ['gate' => 'reading', 'words_per_sentence' => $reading['words_per_sentence'], 'long_words' => $reading['long_words']];
        $outcomes === [] && $stepOutcomes === [] && $gates[] = ['gate' => 'outcome'];
        isset($review['en']['by']) || $gates[] = ['gate' => 'sme'];
        $languages !== self::LOCALES && $gates[] = ['gate' => 'languages', 'missing' => array_values(array_diff(self::LOCALES, $languages))];

        return [
            'id' => $a->id, 'kind' => $a->kind, 'code' => $a->code, 'title' => $a->title,
            'status' => $a->status === Activity::PUBLISHED ? ($a->draft !== null && empty($a->draft['live']) ? 'published_changes' : 'published') : ($a->draft !== null || $a->content !== [] ? 'draft' : 'empty'),
            'reviewed_by' => $review['en']['by'] ?? null, 'ai' => (bool) ($review['en']['ai'] ?? false) || (bool) ($d['ai'] ?? false),
            'outcomes' => $outcomes, 'step_outcomes' => array_values(array_unique($stepOutcomes)), 'languages' => $languages,
            'gates' => $gates, 'ready' => $gates === [],
        ];
    }

    /**
     * The furthest any linked item has got: published and passing every gate, published, reviewed draft, draft.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function best(array $items): ?string
    {
        if ($items === []) {
            return null;
        }
        $rank = fn (array $i): int => match (true) {
            str_starts_with((string) $i['status'], 'published') && $i['ready'] => 4,
            str_starts_with((string) $i['status'], 'published') => 3,
            $i['reviewed_by'] !== null => 2,
            default => 1,
        };

        return ['', 'draft', 'reviewed', 'published', 'ready'][max(array_map($rank, $items))];
    }

    /**
     * A plain-words reading check for second-language readers: average sentence length and share of very long
     * words. It is a warning for the SME, not a rule: some terms (multimeter, electrostatic) are the job's own words.
     *
     * @return array{words_per_sentence: float, long_words: float, hard: bool}
     */
    public static function reading(string $text): array
    {
        $sentences = array_values(array_filter(preg_split('/[.!?]+(\s|$)/u', $text) ?: [], fn ($s) => trim($s) !== ''));
        preg_match_all('/\p{L}[\p{L}\'’-]*/u', $text, $m);
        $words = $m[0];
        if ($words === [] || $sentences === []) {
            return ['words_per_sentence' => 0.0, 'long_words' => 0.0, 'hard' => false];
        }
        $wps = round(count($words) / count($sentences), 1);
        $long = round(count(array_filter($words, fn ($w) => mb_strlen($w) >= 12)) / count($words), 2);

        return ['words_per_sentence' => $wps, 'long_words' => $long, 'hard' => $wps > self::MAX_WORDS_PER_SENTENCE || $long > self::MAX_LONG_WORDS];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $items
     * @return array<string, int>
     */
    private function summary(array $rows, array $items): array
    {
        $count = fn (callable $f) => count(array_filter($rows, $f));

        return [
            'outcomes' => count($rows),
            'with_lesson' => $count(fn ($r) => $r['lesson'] !== null),
            'with_simulator' => $count(fn ($r) => $r['simulator'] !== null),
            'with_questions' => $count(fn ($r) => $r['questions']['published'] + $r['questions']['draft'] > 0),
            'ready' => $count(fn ($r) => $r['lesson'] === 'ready' && $r['simulator'] === 'ready' && $r['questions']['published'] > 0),
            'items' => count($items),
            'items_ready' => count(array_filter($items, fn ($i) => $i['ready'])),
        ];
    }
}
