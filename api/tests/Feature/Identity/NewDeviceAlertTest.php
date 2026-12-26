<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\AccountSecured;
use App\Notifications\NewDeviceSignIn;
use App\Tenancy\TenantContext;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/** SEC-1a: new-device alert, "This wasn't me", sign out everywhere else and the leaked-password check. */
final class NewDeviceAlertTest extends IdentityTestCase
{
    private function staff(): User
    {
        return $this->userIn($this->ubuntu, ['email' => 'nomsa@ubuntuskills.co.za', 'name' => 'Nomsa Khumalo']);
    }

    private function signIn(string $deviceId, string $name = 'Chrome on Windows'): string
    {
        $this->resetAuthGuards();

        return (string) $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery', 'device_id' => $deviceId, 'device_name' => $name])
            ->assertOk()->json('token');
    }

    private function secureUrl(User $user): string
    {
        $url = '';
        Notification::assertSentTo($user, NewDeviceSignIn::class, function (NewDeviceSignIn $n) use (&$url): bool {
            $url = $n->secureUrl;

            return true;
        });

        return $url;
    }

    public function test_the_first_sign_in_and_a_known_device_send_no_alert(): void
    {
        Notification::fake();
        $user = $this->staff();

        $this->signIn('laptop-0000000000000001');
        $this->signIn('laptop-0000000000000001');

        Notification::assertNotSentTo($user, NewDeviceSignIn::class);
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => UserDevice::query()->count()));
    }

    public function test_a_new_device_sends_one_alert_with_a_secure_link(): void
    {
        Notification::fake();
        $user = $this->staff();
        $this->signIn('laptop-0000000000000001');

        $this->signIn('phone-00000000000000002', 'Safari on iPhone');
        $this->signIn('phone-00000000000000002', 'Safari on iPhone');

        Notification::assertSentToTimes($user, NewDeviceSignIn::class, 1);
        $this->assertStringStartsWith('http://ubuntu.simuwork.test/secure-account?token=', $this->secureUrl($user));
    }

    public function test_a_browser_update_is_not_a_new_device_when_no_id_is_sent(): void
    {
        Notification::fake();
        $user = $this->staff();
        foreach (['Chrome 130 on Android 14', 'Chrome 131.0.1 on Android 14'] as $name) {
            $this->resetAuthGuards();
            $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery', 'device_name' => $name])->assertOk();
        }

        Notification::assertNotSentTo($user, NewDeviceSignIn::class);
    }

    public function test_this_wasnt_me_signs_out_everywhere_and_locks_the_password(): void
    {
        Notification::fake();
        config(['identity.security_alert_email' => 'security@julocodesimulators.com']);
        $user = $this->staff();
        $this->signIn('laptop-0000000000000001');
        $this->signIn('phone-00000000000000002', 'Unknown phone');
        $token = (string) str($this->secureUrl($user))->after('token=');

        $this->postJson($this->url('/auth/secure-account'), ['token' => $token])->assertOk()->assertJsonPath('data.secured', true);

        $this->assertSame(0, $user->tokens()->count());
        Notification::assertSentTo(new AnonymousNotifiable, AccountSecured::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'security@julocodesimulators.com');
        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])
            ->assertStatus(422)->assertJsonPath('errors.email.0', fn (string $m) => str_contains($m, 'locked'));

        // The link works once.
        $this->postJson($this->url('/auth/secure-account'), ['token' => $token])->assertStatus(422);
    }

    public function test_the_secure_link_expires_after_24_hours(): void
    {
        Notification::fake();
        $user = $this->staff();
        $this->signIn('laptop-0000000000000001');
        $this->signIn('phone-00000000000000002');
        $token = (string) str($this->secureUrl($user))->after('token=');

        $this->travel(25)->hours();
        $this->postJson($this->url('/auth/secure-account'), ['token' => $token])->assertStatus(422);
        $this->assertGreaterThan(0, $user->tokens()->count());
    }

    public function test_another_academy_cannot_use_the_link(): void
    {
        Notification::fake();
        $user = $this->staff();
        $this->signIn('laptop-0000000000000001');
        $this->signIn('phone-00000000000000002');
        $token = (string) str($this->secureUrl($user))->after('token=');

        $this->postJson($this->url('/auth/secure-account', 'lebone.simuwork.test'), ['token' => $token])->assertStatus(422);
        $this->assertGreaterThan(0, $user->tokens()->count());
    }

    public function test_sign_out_everywhere_else_keeps_only_this_device(): void
    {
        Notification::fake();
        $this->staff();
        $this->signIn('laptop-0000000000000001');
        $this->signIn('phone-00000000000000002');
        $mine = $this->signIn('tablet-0000000000000003');

        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/sessions/sign-out-others'), [], $this->bearer($mine))->assertOk()->assertJsonPath('data.signed_out', 2);
        $this->resetAuthGuards();
        $this->getJson($this->url('/auth/sessions'), $this->bearer($mine))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_new_password_unlocks_and_a_leaked_password_is_refused(): void
    {
        config(['identity.breached_password_check' => true]);
        // "password1234" is in every leak list; the fake answers with its hash suffix.
        $suffix = strtoupper(substr(sha1('password1234'), 5));
        Http::fake(['api.pwnedpasswords.com/*' => Http::response($suffix.":9999\r\n", 200)]);
        $user = $this->staff();
        $user->forceFill(['password_locked_at' => now()])->save();
        $token = $this->userToken($user);

        $this->putJson($this->url('/auth/password'), ['current_password' => 'correct-horse-battery', 'password' => 'password1234'], $this->bearer($token))
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->resetAuthGuards();
        $this->putJson($this->url('/auth/password'), ['current_password' => 'correct-horse-battery', 'password' => 'kettle-mountain-river-42'], $this->bearer($token))->assertOk();

        $this->assertNull($user->fresh()?->password_locked_at);
    }

    private function userToken(User $user): string
    {
        return app(TenantContext::class)->runAs($this->ubuntu, fn () => tap($user->createToken('test'), fn ($t) => $t->accessToken->forceFill(['confirmed_at' => now()])->save())->plainTextToken);
    }
}
