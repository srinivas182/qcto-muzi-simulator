<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Identity\AccountLock;
use App\Identity\Totp;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\SignInAttemptsLocked;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

final class PasswordAndTwoFactorTest extends IdentityTestCase
{
    private function staff(): User
    {
        return $this->userIn($this->ubuntu, ['email' => 'nomsa@ubuntuskills.co.za', 'name' => 'Nomsa Khumalo']);
    }

    public function test_staff_sign_in_with_email_and_password(): void
    {
        $this->staff();

        $this->postJson($this->url('/auth/login'), ['email' => 'Nomsa@UbuntuSkills.co.za', 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Nomsa Khumalo')
            ->assertJsonStructure(['token', 'expires_at']);
    }

    public function test_wrong_password_is_rejected_without_revealing_which_part_was_wrong(): void
    {
        $this->staff();

        $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'nope'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The email or password is incorrect.');
    }

    public function test_repeated_failures_are_slowed_down(): void
    {
        $this->staff();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'nope'])->assertStatus(422);
        }

        $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])
            ->assertStatus(429);
    }

    /** SEC-2: guesses spread over many IP addresses still lock the account's password sign-in, with one email. */
    public function test_many_wrong_passwords_from_many_addresses_lock_the_account_and_tell_the_owner(): void
    {
        Notification::fake();
        $user = $this->staff();
        for ($i = 0; $i < AccountLock::MAX; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'guess-'.$i])->assertStatus(422);
        }
        // From a fresh address, even the right password waits.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])
            ->assertStatus(429)->assertJsonPath('errors.email.0', 'Too many wrong passwords for this account. Try again in 15 minutes, or sign in with a code to your phone.');
        Notification::assertSentToTimes($user, SignInAttemptsLocked::class, 1);
        $this->assertTrue(app(TenantContext::class)->runAs(null, fn () => AuditLog::query()->where('action', 'auth.account_locked')->exists(), platform: true));
        app(TenantContext::class)->clear();

        // An email with no account behaves the same (no hint which emails exist), and no email is sent.
        for ($i = 0; $i < AccountLock::MAX; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.($i + 1)])
                ->postJson($this->url('/auth/login'), ['email' => 'nobody@ubuntuskills.co.za', 'password' => 'x'])->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.8'])
            ->postJson($this->url('/auth/login'), ['email' => 'nobody@ubuntuskills.co.za', 'password' => 'x'])->assertStatus(429);

        // After 15 minutes the right password works again.
        $this->travel(16)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])->assertOk();
    }

    public function test_disabled_accounts_cannot_sign_in(): void
    {
        $this->userIn($this->ubuntu, ['email' => 'gone@ubuntuskills.co.za', 'status' => User::STATUS_DISABLED]);

        $this->postJson($this->url('/auth/login'), ['email' => 'gone@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('account');
    }

    public function test_full_two_factor_flow_with_authenticator_and_recovery_code(): void
    {
        $this->staff();
        $token = $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])->json('token');

        $secret = $this->postJson($this->url('/auth/two-factor'), [], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('data.otpauth_uri', fn (string $uri) => str_starts_with($uri, 'otpauth://totp/'))
            ->json('data.secret');

        $this->postJson($this->url('/auth/two-factor/confirm'), ['code' => '000000'], $this->bearer($token))->assertStatus(422);

        $recovery = $this->postJson($this->url('/auth/two-factor/confirm'), ['code' => Totp::code($secret)], $this->bearer($token))
            ->assertOk()
            ->json('data.recovery_codes');
        $this->assertCount(8, $recovery);

        // Next sign-in needs the second factor.
        $challenge = $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertJsonPath('two_factor_required', true)
            ->assertJsonMissingPath('token')
            ->json('challenge_token');

        $this->postJson($this->url('/auth/two-factor/challenge'), ['challenge_token' => $challenge, 'code' => '000000'])->assertStatus(422);
        $this->postJson($this->url('/auth/two-factor/challenge'), ['challenge_token' => $challenge, 'code' => Totp::code($secret)])
            ->assertOk()
            ->assertJsonPath('user.two_factor_enabled', true);

        // A recovery code works once.
        $challenge2 = $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])->json('challenge_token');
        $this->postJson($this->url('/auth/two-factor/challenge'), ['challenge_token' => $challenge2, 'recovery_code' => $recovery[0]])->assertOk();

        $challenge3 = $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])->json('challenge_token');
        $this->postJson($this->url('/auth/two-factor/challenge'), ['challenge_token' => $challenge3, 'recovery_code' => $recovery[0]])->assertStatus(422);
    }

    public function test_totp_matches_the_rfc_6238_reference_vector(): void
    {
        // RFC 6238 SHA-1 secret "12345678901234567890" at T=59 → 94287082 (last 6 digits: 287082).
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertTrue(Totp::verify($secret, '287082', 59));
        $this->assertTrue(Totp::verify($secret, '287082', 59 + 30), 'one step of clock drift is allowed');
        $this->assertFalse(Totp::verify($secret, '287082', 59 + 90));
    }
}
