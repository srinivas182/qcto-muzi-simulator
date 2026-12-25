<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Identity\Totp;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

/** SEC-1b: "Trust this device for 30 days" after two-step sign-in (7 days for HQ staff). */
final class TrustedDeviceTest extends IdentityTestCase
{
    private const PASS = 'correct-horse-battery';

    private string $secret = '';

    private function withTwoStep(?Tenant $tenant = null, string $email = 'nomsa@ubuntuskills.co.za'): User
    {
        Notification::fake();
        $user = $this->userIn($tenant, ['email' => $email, 'name' => 'Nomsa Khumalo']);
        $this->secret = Totp::generateSecret();
        app(TenantContext::class)->runAs($tenant, fn () => $user->forceFill(['two_factor_secret' => $this->secret, 'two_factor_confirmed_at' => now()])->save(), platform: $tenant === null);
        app(TenantContext::class)->clear();

        return $user;
    }

    /** @param array<string, mixed> $extra */
    private function login(string $device, array $extra = [], string $host = 'ubuntu.simuwork.test', string $prefix = ''): array
    {
        $this->resetAuthGuards();

        return $this->postJson($this->url($prefix.'/auth/login', $host), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => self::PASS, 'device_id' => $device, ...$extra])->assertOk()->json();
    }

    /** @return array<string, mixed> */
    private function challenge(string $token, bool $remember, string $host = 'ubuntu.simuwork.test', string $prefix = ''): array
    {
        $this->resetAuthGuards();

        return $this->postJson($this->url($prefix.'/auth/two-factor/challenge', $host), ['challenge_token' => $token, 'code' => Totp::code($this->secret), 'remember' => $remember])->assertOk()->json();
    }

    public function test_a_trusted_device_skips_the_second_step_for_30_days(): void
    {
        $this->withTwoStep($this->ubuntu);
        $first = $this->login('laptop-0000000000000001');
        $this->assertTrue($first['two_factor_required']);
        $done = $this->challenge($first['challenge_token'], true);
        $this->assertNotEmpty($done['trust_token']);
        $this->assertStringStartsWith(now()->addDays(30)->toDateString(), $done['trusted_until']);

        $again = $this->login('laptop-0000000000000001', ['trust_token' => $done['trust_token']]);
        $this->assertArrayHasKey('token', $again);
        $this->assertArrayNotHasKey('two_factor_required', $again);

        $this->travel(31)->days();
        $this->assertTrue($this->login('laptop-0000000000000001', ['trust_token' => $done['trust_token']])['two_factor_required']);
    }

    public function test_trust_belongs_to_one_device_and_is_only_given_when_asked(): void
    {
        $this->withTwoStep($this->ubuntu);
        $done = $this->challenge($this->login('laptop-0000000000000001')['challenge_token'], true);

        // The same trust value on another device does nothing.
        $this->assertTrue($this->login('phone-00000000000000002', ['trust_token' => $done['trust_token']])['two_factor_required']);
        // Without "Trust this device", no trust is given.
        $this->assertArrayNotHasKey('trust_token', $this->challenge($this->login('tablet-0000000000000003')['challenge_token'], false));
    }

    public function test_hq_staff_are_trusted_for_7_days_at_most(): void
    {
        $this->withTwoStep(null);
        $first = $this->login('laptop-0000000000000001', [], 'admin.simuwork.test', '/platform');
        $done = $this->challenge($first['challenge_token'], true, 'admin.simuwork.test', '/platform');

        $this->assertStringStartsWith(now()->addDays(7)->toDateString(), $done['trusted_until']);
    }

    public function test_sign_out_everywhere_and_a_new_password_end_all_trust(): void
    {
        $this->withTwoStep($this->ubuntu);
        $done = $this->challenge($this->login('laptop-0000000000000001')['challenge_token'], true);
        $mine = (string) $done['token'];

        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/sessions/sign-out-others'), [], $this->bearer($mine))->assertOk();
        $this->assertTrue($this->login('laptop-0000000000000001', ['trust_token' => $done['trust_token']])['two_factor_required']);

        $done = $this->challenge($this->login('laptop-0000000000000001')['challenge_token'], true);
        $this->resetAuthGuards();
        $this->putJson($this->url('/auth/password'), ['current_password' => self::PASS, 'password' => 'kettle-mountain-river-42'], $this->bearer((string) $done['token']))->assertOk();
        $this->resetAuthGuards();
        $this->assertTrue($this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'kettle-mountain-river-42', 'device_id' => 'laptop-0000000000000001', 'trust_token' => $done['trust_token']])->assertOk()->json('two_factor_required'));
    }
}
