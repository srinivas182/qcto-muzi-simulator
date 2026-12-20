<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Models\DutyArea;
use App\Models\Programme;
use App\Models\QualificationRef;
use App\Programmes\GuideImporter;
use App\Programmes\ProgrammeRoute;
use App\Programmes\UnitStandards;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** SF-4a-6: the route (and a legacy programme's SETA) is set from the curriculum; HQ's own choice is never changed. */
final class RouteAutoTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishing_sets_the_route_from_the_curriculum_and_keeps_hqs_choice(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $ts = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $this->assertSame(['qcto', 'QCTO', null], [$ts->route, $ts->quality_body, $ts->route_confirmed_at]); // an Occupational Certificate
        $this->assertTrue(ProgrammeRoute::present($ts)['automatic']);
        $this->assertTrue(app(TenantContext::class)->runAs(null, fn () => DB::table('audit_logs')->where('action', 'programme.route_auto')->exists(), platform: true));

        // A curriculum that is only a legacy unit-standard qualification: legacy, and MICT SETA from the field.
        $eu = Programme::query()->create(['code' => 'it-support-legacy', 'prefix' => 'ITL', 'title' => 'IT Support (legacy)', 'family' => 'IT', 'position' => 99, 'status' => 'active']);
        $v = $eu->versions()->create(['number' => 1, 'status' => 'draft', 'summary' => '', 'purpose' => '']);
        QualificationRef::query()->create(['programme_version_id' => $v->id, 'position' => 1, 'kind' => 'legacy', 'saqa_id' => '78964',
            'title' => 'Further Education and Training Certificate: Information Technology: Technical Support', 'source_text' => 'From the curriculum document']);
        $this->assertTrue(app(ProgrammeRoute::class)->autoSet($eu->refresh()));
        $this->assertSame(['legacy', 'MICT SETA'], [$eu->route, $eu->quality_body]);

        // HQ's choice stays.
        $ts->forceFill(['route' => 'legacy', 'quality_body' => 'Services SETA', 'route_confirmed_at' => now()])->save();
        $this->assertFalse(app(ProgrammeRoute::class)->autoSet($ts->refresh()));
        $this->assertSame('Services SETA', $ts->quality_body);
        $this->assertFalse(ProgrammeRoute::present($ts)['automatic']);
    }

    public function test_the_seta_comes_from_the_curriculum_text_before_the_field(): void
    {
        $p = new Programme(['title' => 'Business Administration']);
        $named = collect([new QualificationRef(['title' => 'National Certificate: Business Administration Services', 'source_text' => 'Quality assurance body: Services SETA'])]);
        $this->assertSame('Services SETA', ProgrammeRoute::setaFor($p, $named));
        $this->assertSame('MICT SETA', ProgrammeRoute::setaFor(new Programme(['title' => 'End User Computing']), collect()));
        $this->assertSame('MICT SETA', ProgrammeRoute::setaFor(new Programme(['title' => 'Anything']), collect([new QualificationRef(['title' => 'FETC', 'source_text' => 'ETQA: MICT'])])));
        $this->assertNull(ProgrammeRoute::setaFor(new Programme(['title' => 'Drone piloting']), collect()));
    }

    public function test_unit_standards_fill_themselves_from_the_curriculum_and_gaps_are_flagged(): void
    {
        $p = Programme::query()->create(['code' => 'eu-computing', 'prefix' => 'EUC', 'title' => 'End User Computing', 'family' => 'IT', 'position' => 98, 'status' => 'active']);
        $v = $p->versions()->create(['number' => 1, 'status' => 'draft', 'summary' => '', 'purpose' => '']);
        QualificationRef::query()->create(['programme_version_id' => $v->id, 'position' => 1, 'kind' => 'legacy', 'saqa_id' => '61591', 'nqf_level' => 3,
            'title' => 'National Certificate: End User Computing', 'source_text' => 'From the curriculum document']);
        foreach ([['US 116932: Operate a personal computer system', 3], ['US 117924: Use a graphical user interface (GUI)-based spreadsheet application', 4], ['Workplace module', 10], ['US 116940: Use electronic mail', null]] as $n => [$title, $credits]) {
            DutyArea::query()->create(['programme_version_id' => $v->id, 'number' => $n + 1, 'title' => $title, 'credits' => $credits]);
        }
        $v->update(['status' => 'published', 'published_at' => now()]);

        $this->assertTrue(app(UnitStandards::class)->autoFill($p->refresh()));
        $list = app(UnitStandards::class)->for($p);
        $this->assertSame(['116932', '117924', '116940'], array_column($list, 'saqa_id')); // the workplace module is not a unit standard
        $this->assertSame([3, 3, 3], array_column($list, 'nqf_level')); // from the qualification
        $this->assertSame([3, 4, null], array_column($list, 'credits'));
        $this->assertSame(1, app(UnitStandards::class)->gaps($p)); // HQ completes the one without credits
        $this->assertFalse(app(UnitStandards::class)->autoFill($p)); // a list is never replaced
    }
}
