<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\People;

use App\Http\Controllers\Controller;
use App\Identity\PhoneCheck;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** OPS-2: the academy's phone numbers that can't receive a code or a message, and their fixes (thin: PhoneCheck). */
final class PhoneCheckController extends Controller
{
    public function __construct(private readonly PhoneCheck $check) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->check->items()]);
    }

    public function fixFormats(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => ['fixed' => $this->check->fixFormats($actor), 'items' => $this->check->items()]]);
    }

    public function update(Request $request, string $type, string $id): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30']]);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => ['phone' => $this->check->correct($type, $id, $data['phone'], $actor)]]);
    }

    /** HQ: counts per academy only. */
    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->check->perAcademy()]);
    }
}
