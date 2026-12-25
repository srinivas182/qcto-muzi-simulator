<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Identity\Totp;
use App\Learners\IdNumbers;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TwoStepReminder;
use App\Notifications\TwoStepReset;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

/** SEC-1d: the go-live switch, grace period, staff shut out until set up, learners' new-phone check, resets, reminders. */
final class TwoStepRequiredTest extends AccessTestCase
{
    private function withTwoStep(User $user, ?Tenant $tenant): void
    {
        app(TenantContext::class)->runAs($tenant, fn () => $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now()])->save(), platform: $tenant === null);
        app(TenantContext::class)->clear();
    }

    /** HQ turns it on (the HQ admin already has two-step). @return array{0: User, 1: string} */
    private function turnOn(): array
    {
        [$hq, $hqToken] = $this->person(null, 'super_admin', ['email' => 'ops@simuwork.test']);
        $this->withTwoStep($hq, null);
        $this->fresh()->putJson($this->url('/platform/settings/two-step', self::HQ), ['on' => true], $this->bearer($hqToken))->assertOk()->assertJsonPath('data.on', true);

        return [$hq, $hqToken];
    }

    public function test_off_while_testing_nobody_is_asked(): void
    {
        [, $token] = $this->person($this->ubuntu, 'tp_admin');
        $this->fresh()->getJson($this->url('/session'), $this->bearer($token))->assertOk()->assertJsonPath('data.two_step.required', false);
        $this->fresh()->getJson($this->url('/learners'), $this->bearer($token))->assertOk();
    }

    public function test_hq_must_have_it_before_turning_it_on(): void
    {
        [, $token] = $this->person(null, 'super_admin');
        $this->fresh()->putJson($this->url('/platform/settings/two-step', self::HQ), ['on' => true], $this->bearer($token))->assertStatus(422)->assertJsonValidationErrors('on');
    }

    public function test_academy_staff_get_7_days_then_only_my_account(): void
    {
        [$admin, $token] = $this->person($this->ubuntu, 'centre_manager');
        $this->turnOn();

        $this->fresh()->getJson($this->url('/session'), $this->bearer($token))->assertOk()
            ->assertJsonPath('data.two_step.required', true)->assertJsonPath('data.two_step.blocked', false);
        $this->fresh()->getJson($this->url('/learners'), $this->bearer($token))->assertOk();

        $this->travel(8)->days();
        $this->fresh()->getJson($this->url('/learners'), $this->bearer($token))->assertStatus(403)->assertJsonPath('code', 'two_step_required');
        $this->fresh()->getJson($this->url('/session'), $this->bearer($token))->assertOk()->assertJsonPath('data.two_step.blocked', true);
        $this->fresh()->getJson($this->url('/auth/sessions'), $this->bearer($token))->assertOk(); // My account still works

        $this->withTwoStep($admin, $this->ubuntu);
        $this->fresh()->getJson($this->url('/learners'), $this->bearer($token))->assertOk();
    }

    public function test_hq_staff_and_money_access_get_no_grace(): void
    {
        [, $hqStaffToken] = $this->person(null, 'content_manager');
        [, $financeToken] = $this->person($this->ubuntu, 'tp_admin'); // tp_admin can pay invoices (billing.tenant)
        $this->turnOn();

        $this->fresh()->getJson($this->url('/platform/providers', self::HQ), $this->bearer($hqStaffToken))->assertStatus(403)->assertJsonPath('code', 'two_step_required');
        $this->fresh()->getJson($this->url('/session'), $this->bearer($financeToken))->assertJsonPath('data.two_step.blocked', true);
    }

    public function test_learners_confirm_a_new_phone_with_their_birth_date_or_a_facilitator_code(): void
    {
        Notification::fake();
        [$learnerUser] = $this->person($this->ubuntu, 'learner', ['phone' => '+27821110000']);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => Learner::query()->create(['first_names' => 'Sipho', 'surname' => 'Dlamini', 'id_type' => 'passport', 'status' => 'active', 'user_id' => $learnerUser->id, 'date_of_birth' => '2004-05-17'] + IdNumbers::protect('passport', 'A1234567')));
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $learnerUser->forceFill(['last_login_at' => now()->subDay()])->save());
        app(TenantContext::class)->clear();
        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->turnOn();

        $signIn = function (string $device): array {
            $this->travel(11)->minutes(); // 3 codes per number per 10 minutes
            $this->fresh()->postJson($this->url('/auth/otp/request'), ['phone' => '+27821110000'])->assertStatus(202);

            return $this->fresh()->postJson($this->url('/auth/otp/verify'), ['phone' => '+27821110000', 'code' => $this->lastCode('+27821110000'), 'device_id' => $device])->assertOk()->json();
        };

        $first = $signIn('phone-0000000000000001');
        $this->assertTrue($first['device_check_required']);
        $this->assertTrue($first['has_birth_date']);
        $this->fresh()->postJson($this->url('/auth/device-check'), ['challenge_token' => $first['challenge_token'], 'date_of_birth' => '2004-05-18'])->assertStatus(422);
        $this->fresh()->postJson($this->url('/auth/device-check'), ['challenge_token' => $first['challenge_token'], 'date_of_birth' => '2004-05-17'])->assertOk()->assertJsonStructure(['token']);

        // The same phone again: nothing more.
        $this->assertArrayHasKey('token', $signIn('phone-0000000000000001'));

        // Another new phone, with a code from the facilitator.
        $learnerId = app(TenantContext::class)->runAs($this->ubuntu, fn () => Learner::query()->where('user_id', $learnerUser->id)->value('id'));
        app(TenantContext::class)->clear();
        $code = $this->fresh()->postJson($this->url("/learners/{$learnerId}/new-phone-code"), [], $this->bearer($facilitator))->assertOk()->json('data.code');
        $second = $signIn('phone-0000000000000002');
        $this->fresh()->postJson($this->url('/auth/device-check'), ['challenge_token' => $second['challenge_token'], 'class_code' => $code])->assertOk();
        // A code works once.
        $third = $signIn('phone-0000000000000003');
        $this->fresh()->postJson($this->url('/auth/device-check'), ['challenge_token' => $third['challenge_token'], 'class_code' => $code])->assertStatus(422);
    }

    public function test_a_tp_admin_resets_a_colleague_but_not_themselves_or_another_academy(): void
    {
        Notification::fake();
        [$admin, $adminToken] = $this->person($this->ubuntu, 'tp_admin', ['email' => 'admin@ubuntu.test']);
        [$facilitator] = $this->person($this->ubuntu, 'facilitator', ['email' => 'fac@ubuntu.test']);
        [$other] = $this->person($this->lebone, 'facilitator', ['email' => 'fac@lebone.test']);
        $this->withTwoStep($facilitator, $this->ubuntu);

        $this->fresh()->getJson($this->url('/two-step/team'), $this->bearer($adminToken))->assertOk()->assertJsonPath('data.counts.staff', 2)->assertJsonPath('data.counts.set_up', 1);
        $this->fresh()->postJson($this->url("/users/{$facilitator->id}/two-step/reset"), [], $this->bearer($adminToken))->assertOk();
        $this->assertNull(app(TenantContext::class)->runAs($this->ubuntu, fn () => $facilitator->fresh()?->two_factor_confirmed_at));
        Notification::assertSentTo($facilitator, TwoStepReset::class);
        $this->assertAudited('auth.two_step_reset');

        $this->fresh()->postJson($this->url("/users/{$admin->id}/two-step/reset"), [], $this->bearer($adminToken))->assertStatus(422);
        $this->fresh()->postJson($this->url("/users/{$other->id}/two-step/reset"), [], $this->bearer($adminToken))->assertNotFound();
    }

    public function test_a_daily_reminder_goes_to_staff_in_the_grace_period(): void
    {
        Notification::fake();
        [$facilitator] = $this->person($this->ubuntu, 'facilitator', ['email' => 'fac@ubuntu.test']);
        [$learner] = $this->person($this->ubuntu, 'learner', ['email' => 'learner@ubuntu.test']);
        $this->turnOn();

        $this->artisan('two-step:remind')->assertSuccessful();
        Notification::assertSentTo($facilitator, TwoStepReminder::class);
        Notification::assertNotSentTo($learner, TwoStepReminder::class);
    }
}
