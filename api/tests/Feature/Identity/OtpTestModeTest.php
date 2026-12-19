<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

/**
 * Test servers only: with OTP_TEST_CODE set, every one-time code is that number, nothing is sent, and the app is
 * told the code (so each screen that asks for one can show it) and that test mode is on (banner for staff).
 */
final class OtpTestModeTest extends IdentityTestCase
{
    public function test_every_code_is_the_test_code_nothing_is_sent_and_the_app_is_told(): void
    {
        config(['identity.otp.test_code' => '123456']);
        $this->userIn($this->ubuntu, ['phone' => '+27821234567']);

        $this->getJson($this->url('/tenant'))->assertOk()->assertJsonPath('data.otp_test_code', '123456');
        $this->postJson($this->url('/auth/otp/request'), ['phone' => '0821234567'])->assertStatus(202);
        $this->assertArrayNotHasKey('+27821234567', $this->sentCodes); // nothing goes out
        $token = $this->postJson($this->url('/auth/otp/verify'), ['phone' => '0821234567', 'code' => '123456', 'client' => 'mobile'])->assertOk()->json('token');

        $this->getJson($this->url('/session'), ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('data.otp_test_mode', true);
    }

    public function test_test_mode_is_off_without_a_valid_code(): void
    {
        foreach ([null, '', '12345', 'abcdef'] as $value) {
            config(['identity.otp.test_code' => $value]);
            $this->getJson($this->url('/tenant'))->assertOk()->assertJsonPath('data.otp_test_code', null);
        }
        $this->userIn($this->ubuntu, ['phone' => '+27821234567']);
        $this->postJson($this->url('/auth/otp/request'), ['phone' => '0821234567'])->assertStatus(202);
        $this->assertArrayHasKey('+27821234567', $this->sentCodes); // a real random code is sent
    }
}
