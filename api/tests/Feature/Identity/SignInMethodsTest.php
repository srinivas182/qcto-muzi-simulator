<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use Illuminate\Support\Facades\Notification;

/** OB-5c: set or change a password, and add an email confirmed with a code. */
final class SignInMethodsTest extends IdentityTestCase
{
    public function test_a_phone_only_learner_sets_a_password_and_adds_an_email(): void
    {
        Notification::fake();
        config(['identity.otp.test_code' => '123456']);
        $this->userIn($this->ubuntu, ['phone' => '+27821234567', 'password' => null, 'email' => null]);
        $this->userIn($this->ubuntu, ['email' => 'taken@example.com']);
        $this->postJson($this->url('/auth/otp/request'), ['phone' => '0821234567'])->assertStatus(202);
        $token = $this->postJson($this->url('/auth/otp/verify'), ['phone' => '0821234567', 'code' => '123456'])->assertOk()->json('token');
        $h = $this->bearer($token);

        $this->getJson($this->url('/auth/sign-in-methods'), $h)->assertOk()->assertJsonPath('data.has_password', false);
        $this->putJson($this->url('/auth/password'), ['password' => 'short'], $h)->assertUnprocessable();
        $this->putJson($this->url('/auth/password'), ['password' => 'first-passphrase'], $h)->assertOk(); // no current password needed the first time
        $this->putJson($this->url('/auth/password'), ['current_password' => 'wrong', 'password' => 'second-passphrase'], $h)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson($this->url('/auth/password'), ['current_password' => 'first-passphrase', 'password' => 'second-passphrase'], $h)->assertOk();

        $this->postJson($this->url('/auth/email/code'), ['email' => 'taken@example.com'], $h)->assertUnprocessable();
        $this->postJson($this->url('/auth/email/code'), ['email' => 'Me@Example.com'], $h)->assertStatus(202);
        $this->putJson($this->url('/auth/email'), ['email' => 'me@example.com', 'code' => '000000'], $h)->assertUnprocessable();
        $this->putJson($this->url('/auth/email'), ['email' => 'me@example.com', 'code' => '123456'], $h)->assertOk()->assertJsonPath('data.email', 'me@example.com');

        $this->postJson($this->url('/auth/login'), ['email' => 'me@example.com', 'password' => 'second-passphrase'])->assertOk();
    }
}
