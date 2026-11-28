<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Learning\ActivityCatalogue;
use App\Learning\LessonContent;
use App\Learning\ScenarioContent;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Programmes\ProductionBoard;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 6.4: the HQ production board — outcomes × content, and the quality gates before publishing. */
final class ProductionBoardTest extends AccessTestCase
{
    public function test_the_board_shows_each_outcome_its_content_and_the_gates_still_to_pass(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $author] = $this->person(null, 'scenario_designer');
        $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
        $catalogue = app(ActivityCatalogue::class);
        app(TenantContext::class)->runAs(null, function () use ($catalogue, $version): void {
            // A published lesson, reviewed in English only.
            $lesson = $catalogue->create($version, ['kind' => 'lesson', 'code' => 'TS-L01', 'title' => 'Working safely', 'weight' => 1], ['TS-2.2']);
            $lesson->update(['content' => ['blocks' => LessonContent::clean([['id' => 'b1', 'type' => 'text', 'body' => 'Switch off at the wall. Then put on the strap.']])[0], 'review' => ['en' => ['by' => 'Zanele (SME)']]]]);
            $catalogue->publish($lesson);
            // A draft scenario from the AI, not yet reviewed, with a step that has no "why" and hard words.
            $sim = $catalogue->create($version, ['kind' => 'scenario', 'code' => 'TS-S01', 'title' => 'A PC won’t boot', 'weight' => 2], []);
            $sim->update(['draft' => ScenarioContent::clean(['scene' => 'pc-bench', 'steps' => [
                ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make it safe.', 'why' => 'Live PCs shock.', 'outcome' => 'TS-2.2'],
                ['id' => 'cause', 'type' => 'choose', 'prompt' => 'Determine the electrostatically compromised componentry configuration responsible.', 'options' => ['PSU', 'RAM'], 'answer' => 1, 'outcome' => 'TS-3.2'],
            ]])[0] + ['review' => ['en' => ['ai' => true]]]]);
        }, platform: true);

        $board = $this->fresh()->getJson($this->url('/platform/programmes/technical-support/production', self::HQ), $this->bearer($author))->assertOk()->json('data');
        $row = collect($board['outcomes'])->keyBy('code');
        $this->assertSame(['lesson' => 'published', 'simulator' => 'draft', 'translations' => 'none'], array_intersect_key($row['TS-2.2'], ['lesson' => 1, 'simulator' => 1, 'translations' => 1]));
        $this->assertSame(['lesson' => null, 'simulator' => 'draft'], array_intersect_key($row['TS-3.2'], ['lesson' => 1, 'simulator' => 1]));
        $this->assertNull(collect($board['outcomes'])->firstWhere('code', 'TS-1.1')['lesson']); // a gap: shown in red
        $this->assertGreaterThan(5, $board['summary']['outcomes']);
        $this->assertSame([1, 2, 0, 0], [$board['summary']['with_lesson'], $board['summary']['with_simulator'], $board['summary']['with_questions'], $board['summary']['ready']]);
        $this->assertSame(array_sum(array_map(fn ($d) => count($d['outcomes']), $board['duty_areas'])), $board['summary']['outcomes']); // every outcome sits in a duty area

        $items = collect($board['items'])->keyBy('code');
        $this->assertSame(['languages'], array_column($items['TS-L01']['gates'], 'gate')); // only the translations are left
        $this->assertSame(['missing' => ['zu', 'xh', 'af']], array_intersect_key($items['TS-L01']['gates'][0], ['missing' => 1]));
        $sim = $items['TS-S01'];
        $this->assertSame(['draft', true, false], [$sim['status'], $sim['ai'], $sim['ready']]);
        $this->assertSame(['why', 'reading', 'sme', 'languages'], array_column($sim['gates'], 'gate'));
        $this->assertSame(['cause'], $sim['gates'][0]['steps']);
        $this->assertSame(['TS-2.2', 'TS-3.2'], $sim['step_outcomes']);

        // Providers can't see HQ's production board.
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->fresh()->getJson($this->url('/platform/programmes/technical-support/production', self::HQ), $this->bearer($admin))->assertUnauthorized(); // a provider token is not valid at HQ
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'like', 'production%')->count()); // reading the board changes nothing
    }

    public function test_the_reading_check_flags_long_sentences_and_long_words_only(): void
    {
        $this->assertFalse(ProductionBoard::reading('Switch off at the wall. Put on the antistatic strap. Open the case.')['hard']);
        $this->assertTrue(ProductionBoard::reading('When you have made absolutely sure that the computer is switched off at the wall and that the strap is on your wrist and clipped to the frame you may open it.')['hard']);
        $this->assertTrue(ProductionBoard::reading('Electrostatically compromised componentry necessitates troubleshooting.')['hard']);
        $this->assertSame(['words_per_sentence' => 0.0, 'long_words' => 0.0, 'hard' => false], ProductionBoard::reading(''));
    }
}
