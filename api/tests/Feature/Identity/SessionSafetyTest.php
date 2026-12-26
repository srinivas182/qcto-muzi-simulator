<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Models\AuditLog;
use App\Models\User;
use App\Tenancy\TenantContext;
use Laravel\Sanctum\PersonalAccessToken;

/** SEC-3 (Srini, 26 Dec 2026): idle sign-ins end by themselves; risky actions ask "confirm it's you". */
final class SessionSafetyTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.idle' => ['privileged_minutes' => 120, 'staff_minutes' => 720, 'learner_days' => 14], 'identity.confirm_minutes' => 15]); // the real limits
    }

    private function staff(?string $phone = null): User
    {
        return $this->userIn($this->ubuntu, ['email' => 'nomsa@ubuntuskills.co.za', 'name' => 'Nomsa Khumalo', 'phone' => $phone]);
    }

    private function signIn(): string
    {
        return (string) $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])->assertOk()->json('token');
    }

    public function test_a_sign_in_left_idle_ends_by_itself_and_use_keeps_it_alive(): void
    {
        $this->staff();
        $token = $this->signIn();
        $this->travel(700)->minutes(); // under 12 hours: staff stay signed in
        $this->getJson($this->url('/auth/me'), $this->bearer($token))->assertOk();
        $this->resetAuthGuards();
        $this->travel(700)->minutes(); // 700 minutes after the last use: still fine
        $this->getJson($this->url('/auth/me'), $this->bearer($token))->assertOk();
        $this->resetAuthGuards();
        $this->travel(13)->hours(); // left alone too long
        $this->getJson($this->url('/auth/me'), $this->bearer($token))->assertUnauthorized();
        $this->assertSame(0, app(TenantContext::class)->runAs($this->ubuntu, fn () => PersonalAccessToken::query()->count())); // the token is gone
    }

    public function test_a_risky_action_asks_to_confirm_after_15_minutes_and_a_password_confirms(): void
    {
        $user = $this->staff();
        $token = $this->signIn();
        // Just signed in: no question.
        $this->putJson($this->url('/auth/email'), [], $this->bearer($token))->assertStatus(422);
        $this->resetAuthGuards();

        $this->travel(20)->minutes();
        $this->putJson($this->url('/auth/email'), [], $this->bearer($token))->assertStatus(428)
            ->assertJsonPath('code', 'confirm_needed')->assertJsonPath('methods', ['password']);
        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/confirm'), ['method' => 'password', 'secret' => 'wrong'], $this->bearer($token))->assertUnprocessable()->assertJsonValidationErrors('secret');
        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/confirm'), ['method' => 'password', 'secret' => 'correct-horse-battery'], $this->bearer($token))->assertOk();
        $this->resetAuthGuards();
        $this->putJson($this->url('/auth/email'), [], $this->bearer($token))->assertStatus(422); // passes the check, then validation
        $this->assertTrue(app(TenantContext::class)->runAs(null, fn () => AuditLog::query()->where('action', 'auth.confirmed')->where('actor_id', $user->id)->exists(), platform: true));
    }

    public function test_five_wrong_confirmations_wait_and_a_phone_code_also_confirms(): void
    {
        $this->staff('+27821234567');
        $token = $this->signIn();
        $this->travel(20)->minutes();
        $this->putJson($this->url('/auth/email'), [], $this->bearer($token))->assertStatus(428)->assertJsonPath('methods', ['password', 'phone']);
        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/confirm/code'), [], $this->bearer($token))->assertOk();
        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/confirm'), ['method' => 'phone', 'secret' => $this->lastCode('+27821234567')], $this->bearer($token))->assertOk();
        $this->resetAuthGuards();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($this->url('/auth/confirm'), ['method' => 'password', 'secret' => 'nope'], $this->bearer($token))->assertUnprocessable();
            $this->resetAuthGuards();
        }
        $this->postJson($this->url('/auth/confirm'), ['method' => 'password', 'secret' => 'correct-horse-battery'], $this->bearer($token))->assertStatus(429);
    }
}
