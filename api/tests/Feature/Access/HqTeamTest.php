<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Models\User;
use App\Notifications\HqWelcome;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

/** Sprint V1b: HQ admins invite people to the HQ team by email; the person chooses their own password. */
final class HqTeamTest extends AccessTestCase
{
    public function test_an_hq_admin_invites_an_expert_reviewer_who_chooses_their_own_password_and_signs_in(): void
    {
        Notification::fake();
        [, $admin] = $this->person(null, 'super_admin', ['email' => 'srini@mayuraconsultancy.com', 'name' => 'Srini']);
        $team = $this->url('/platform/team', self::HQ);

        // Only HQ roles; never a provider role; one account per email.
        $this->fresh()->postJson($team, ['name' => 'Nomsa Dube', 'email' => 'nomsa@muzhi.test', 'role' => 'tp_admin'], $this->bearer($admin))->assertUnprocessable();
        $list = $this->fresh()->postJson($team, ['name' => 'Nomsa Dube', 'email' => 'Nomsa@Muzhi.test', 'role' => 'sme_reviewer'], $this->bearer($admin))->assertCreated()->json('data');
        $nomsa = collect($list)->firstWhere('email', 'nomsa@muzhi.test');
        $this->assertSame([['key' => 'sme_reviewer', 'name' => 'Subject Matter Expert Reviewer']], $nomsa['roles']);
        $this->assertFalse($nomsa['joined']);
        $this->fresh()->postJson($team, ['name' => 'Again', 'email' => 'nomsa@muzhi.test', 'role' => 'sme_reviewer'], $this->bearer($admin))->assertUnprocessable();
        $this->assertAudited('platform.staff_invited');

        // The email: a link on the HQ host to choose a password, valid for days; nobody else ever sees the password.
        $user = app(TenantContext::class)->runAs(null, fn () => User::query()->where('email', 'nomsa@muzhi.test')->firstOrFail(), platform: true);
        Notification::assertSentTo($user, HqWelcome::class);
        $url = Notification::sent($user, HqWelcome::class)->first()->url;
        $this->assertStringContainsString('/reset-password?token=', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->travel(3)->days(); // still valid days later
        $this->fresh()->postJson($this->url('/platform/auth/password/reset', self::HQ), ['token' => $q['token'], 'password' => 'nomsa-chooses-this', 'password_confirmation' => 'nomsa-chooses-this'])->assertOk();
        $this->fresh()->postJson($this->url('/platform/auth/login', self::HQ), ['email' => 'nomsa@muzhi.test', 'password' => 'nomsa-chooses-this'])->assertOk();

        // Once joined, no new link; and only HQ admins see or change the team.
        $this->assertTrue(collect($this->fresh()->getJson($team, $this->bearer($admin))->assertOk()->json('data'))->firstWhere('email', 'nomsa@muzhi.test')['joined']);
        $this->fresh()->postJson("{$team}/{$user->id}/resend", [], $this->bearer($admin))->assertUnprocessable();
        [, $designer] = $this->fresh()->person(null, 'scenario_designer', ['email' => 'lwazi@mayuraconsultancy.com']);
        $this->fresh()->getJson($team, $this->bearer($designer))->assertForbidden();
    }
}
