<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Centres;

use App\Centres\CentreDirectory;
use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The academy's Centres page: every training centre and its details (adding one is a purchase in Plan & seats). */
final class CentreController extends Controller
{
    public function __construct(private readonly CentreDirectory $centres) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->centres->list()]);
    }

    public function update(Request $request, Centre $centre): JsonResponse
    {
        /** @var array{name: string, address?: string|null, phone?: string|null, email?: string|null, geofence_radius_m?: int|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'address' => ['nullable', 'string', 'max:250'], 'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email:rfc', 'max:190'], 'geofence_radius_m' => ['nullable', 'integer', 'min:50', 'max:5000'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $this->centres->update($centre, $data, $user);

        return $this->index();
    }
}
