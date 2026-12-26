<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Identity\Totp;
use App\Models\User;
use App\Models\UserDevice;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftAuthenticator;

/** SEC-1c: passkeys on the web (WebAuthn). A passkey is both sign-in steps. */
final class PasskeyTest extends IdentityTestCase
{
    private function staff(): User
    {
        Notification::fake();

        return $this->userIn($this->ubuntu, ['email' => 'nomsa@ubuntuskills.co.za', 'name' => 'Nomsa Khumalo']);
    }

    private function token(User $user): string
    {
        return app(TenantContext::class)->runAs($this->ubuntu, fn () => tap($user->createToken('laptop'), fn ($t) => $t->accessToken->forceFill(['confirmed_at' => now()])->save())->plainTextToken);
    }

    private function addPasskey(string $token, SoftAuthenticator $key): void
    {
        $this->resetAuthGuards();
        $options = $this->postJson($this->url('/auth/passkeys/options'), [], $this->bearer($token))->assertOk()->json('data.publicKey');
        $this->assertSame('ubuntu.simuwork.test', $options['rp']['id']);
        $this->assertSame('required', $options['authenticatorSelection']['userVerification']);
        $this->resetAuthGuards();
        $this->postJson($this->url('/auth/passkeys'), [...$key->create($options['challenge']), 'name' => 'My phone'], $this->bearer($token))->assertCreated();
    }

    /** @return array<string, mixed> */
    private function signInWith(SoftAuthenticator $key, string $host = 'ubuntu.simuwork.test'): TestResponse
    {
        $this->resetAuthGuards();
        $opts = $this->postJson($this->url('/auth/passkey/options', $host))->assertOk()->json('data');

        return $this->postJson($this->url('/auth/passkey', $host), ['challenge_id' => $opts['challenge_id'], ...$key->get($opts['options']['publicKey']['challenge'])]);
    }

    public function test_add_a_passkey_and_sign_in_with_it_without_password_or_code(): void
    {
        $user = $this->staff();
        // Two-step is on, but a passkey counts as both steps.
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now()])->save());
        app(TenantContext::class)->clear();
        $key = new SoftAuthenticator('https://ubuntu.simuwork.test', 'ubuntu.simuwork.test');
        $this->addPasskey($this->token($user), $key);

        $this->signInWith($key)->assertOk()->assertJsonStructure(['token'])->assertJsonMissing(['two_factor_required' => true]);
        $this->signInWith($key)->assertOk(); // the counter goes up each time
    }

    public function test_a_challenge_is_used_once_and_a_wrong_signature_fails(): void
    {
        $user = $this->staff();
        $key = new SoftAuthenticator('https://ubuntu.simuwork.test', 'ubuntu.simuwork.test');
        $this->addPasskey($this->token($user), $key);

        $this->resetAuthGuards();
        $opts = $this->postJson($this->url('/auth/passkey/options'))->json('data');
        $answer = $key->get($opts['options']['publicKey']['challenge']);
        $this->postJson($this->url('/auth/passkey'), ['challenge_id' => $opts['challenge_id'], ...$answer])->assertOk();
        $this->postJson($this->url('/auth/passkey'), ['challenge_id' => $opts['challenge_id'], ...$answer])->assertStatus(422);

        $opts = $this->postJson($this->url('/auth/passkey/options'))->json('data');
        $bad = $key->get($opts['options']['publicKey']['challenge']);
        $bad['signature'] = SoftAuthenticator::b64(random_bytes(70));
        $this->postJson($this->url('/auth/passkey'), ['challenge_id' => $opts['challenge_id'], ...$bad])->assertStatus(422);
    }

    public function test_a_passkey_only_works_on_the_address_it_was_made_for(): void
    {
        $user = $this->staff();
        $key = new SoftAuthenticator('https://ubuntu.simuwork.test', 'ubuntu.simuwork.test');
        $this->addPasskey($this->token($user), $key);

        // Another academy, even with a matching browser answer for its own address, does not know this passkey.
        $other = new SoftAuthenticator('https://lebone.simuwork.test', 'lebone.simuwork.test');
        $this->signInWith($other, 'lebone.simuwork.test')->assertStatus(422);
        $this->signInWith($key, 'lebone.simuwork.test')->assertStatus(422);
    }

    public function test_list_and_remove_a_passkey(): void
    {
        $user = $this->staff();
        $token = $this->token($user);
        $key = new SoftAuthenticator('https://ubuntu.simuwork.test', 'ubuntu.simuwork.test');
        $this->addPasskey($token, $key);

        $this->resetAuthGuards();
        $id = $this->getJson($this->url('/auth/passkeys'), $this->bearer($token))->assertOk()->assertJsonPath('data.0.name', 'My phone')->json('data.0.id');
        $this->resetAuthGuards();
        $this->deleteJson($this->url('/auth/passkeys/'.$id), [], $this->bearer($token))->assertOk();
        $this->signInWith($key)->assertStatus(422);
    }

    public function test_this_wasnt_me_removes_every_passkey(): void
    {
        $user = $this->staff();
        $key = new SoftAuthenticator('https://ubuntu.simuwork.test', 'ubuntu.simuwork.test');
        $this->addPasskey($this->token($user), $key);
        $device = app(TenantContext::class)->runAs($this->ubuntu, fn () => UserDevice::query()->create(['tenant_id' => $this->ubuntu->id, 'user_id' => $user->id, 'device_key' => str_repeat('a', 64), 'name' => 'Unknown', 'client' => 'web', 'first_seen_at' => now(), 'last_seen_at' => now()]));
        $device->forceFill(['secure_token_hash' => hash('sha256', 'tok'), 'secure_expires_at' => now()->addHour()]);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $device->save());
        app(TenantContext::class)->clear();

        $this->postJson($this->url('/auth/secure-account'), ['token' => 'tok'])->assertOk();
        $this->signInWith($key)->assertStatus(422);
    }
}
