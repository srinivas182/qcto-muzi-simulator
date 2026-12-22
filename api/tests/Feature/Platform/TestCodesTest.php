<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Tests\Feature\Access\AccessTestCase;

/** OPS-1: HQ → Settings → Sign-in codes: test codes off (and on) without server access. */
final class TestCodesTest extends AccessTestCase
{
    public function test_ops1_hq_turns_test_codes_off_without_server_access_and_back_on(): void
    {
        config(['identity.otp.test_code' => '123456']);
        $this->userIn($this->ubuntu, ['phone' => '+27821234567']);
        [, $super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        $hq = fn (string $path) => $this->url($path, 'admin.simuwork.test');
        $this->fresh()->getJson($hq('/platform/settings/test-codes'), $this->bearer($super))->assertOk()->assertJsonPath('data.server', true)->assertJsonPath('data.on', true);

        $this->fresh()->putJson($hq('/platform/settings/test-codes'), ['on' => false], $this->bearer($super))->assertOk()->assertJsonPath('data.on', false)->assertJsonPath('data.changed.at', fn ($v) => is_string($v));
        $this->assertAudited('platform.setting_saved');
        // Real codes from now on: the app is no longer told a code, and a random code is sent.
        $this->fresh()->getJson($this->url('/tenant'))->assertOk()->assertJsonPath('data.otp_test_code', null);
        $this->fresh()->postJson($this->url('/auth/otp/request'), ['phone' => '0821234567'])->assertStatus(202);
        $this->assertArrayHasKey('+27821234567', $this->sentCodes);
        $this->fresh()->postJson($this->url('/auth/otp/verify'), ['phone' => '0821234567', 'code' => '123456', 'client' => 'mobile'])->assertStatus(422);

        $this->fresh()->putJson($hq('/platform/settings/test-codes'), ['on' => true], $this->bearer($super))->assertOk()->assertJsonPath('data.on', true);
        $this->fresh()->getJson($this->url('/tenant'))->assertOk()->assertJsonPath('data.otp_test_code', '123456');
    }
}
