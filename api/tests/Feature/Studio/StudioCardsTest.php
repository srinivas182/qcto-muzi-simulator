<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Content\ContentWave;
use App\Models\Activity;
use App\Models\Programme;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Tests\Feature\Access\AccessTestCase;

/** Studio cards (13 Dec 2026): programme totals for the cards, and dragging lessons into order. */
final class StudioCardsTest extends AccessTestCase
{
    public function test_cards_show_each_programmes_totals_and_authors_reorder_its_lessons(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(ContentWave::class)->load('technical-support');
        app(TenantContext::class)->clear();
        [, $author] = $this->person(null, 'scenario_designer', ['email' => 'designer@mayuraconsultancy.com']);
        [, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);

        $cards = collect($this->fresh()->getJson($this->url('/platform/activities?kind=lesson', self::HQ), $this->bearer($author))->assertOk()->json('data'))->keyBy('code');
        $ts = $cards['technical-support'];
        $this->assertSame('TS', $ts['prefix']);
        $this->assertGreaterThan(0, $ts['outcomes']);
        $this->assertGreaterThan(0, $ts['covered']);
        $this->assertLessThanOrEqual($ts['outcomes'], $ts['covered']);
        $this->assertFalse($ts['activities'][0]['has_video']);

        // Drag: the last lesson first. Only lessons move; their positions are swapped among themselves.
        $version = Programme::query()->where('code', 'technical-support')->firstOrFail()->published()->firstOrFail();
        $lessons = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->orderBy('position')->pluck('id')->all();
        $sims = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->orderBy('position')->pluck('position', 'id')->all();
        $wanted = [end($lessons), ...array_slice($lessons, 0, -1)];
        $order = fn (array $ids, string $token) => $this->fresh()->putJson($this->url('/platform/programmes/technical-support/activities/order', self::HQ), ['kind' => 'lesson', 'ids' => $ids], $this->bearer($token));
        $order($wanted, $sme)->assertForbidden();
        $order([...$wanted, array_key_first($sims)], $author)->assertUnprocessable(); // a simulator is not a lesson
        $order($wanted, $author)->assertOk();
        $this->assertSame($wanted, Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->orderBy('position')->pluck('id')->all());
        $this->assertSame($sims, Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->orderBy('position')->pluck('position', 'id')->all());
    }
}
