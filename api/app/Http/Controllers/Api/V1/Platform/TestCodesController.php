<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Identity\OtpService;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OPS-1 (pending since 5c: "remove OTP_TEST_CODE before real learners"): HQ → Settings → Sign-in codes. While the
 * server has a test code, every one-time code is that number and none is sent. HQ turns test codes off here, without
 * server access, before real learners sign in (and back on for a test day). The change is audited.
 */
final class TestCodesController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        /** @var User $actor */
        $actor = $request->user();
        $this->settings->put(OtpService::SETTING_OFF, $data['on'] ? null : '1', $actor);
        $this->settings->forget();

        return response()->json(['data' => $this->present()]);
    }

    /** @return array{server: bool, on: bool, changed: array{by: string|null, at: string|null}|null} */
    private function present(): array
    {
        return ['server' => trim((string) config('identity.otp.test_code')) !== '', 'on' => OtpService::testCode() !== null, 'changed' => $this->settings->meta(OtpService::SETTING_OFF)];
    }
}
