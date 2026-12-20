<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Providers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\RealEmail;
use App\Tenancy\ProviderAdmin;
use App\Tenancy\ProviderPresenter;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The provider's own "Academy details": it sees everything HQ holds and edits its contact and billing details. */
final class AcademyController extends Controller
{
    /** 20 Dec 2026 (Srini): an accreditation that has already expired is not saved as the academy's current one. */
    public const EXPIRY_MESSAGES = [
        'accreditation_expires_at.after_or_equal' => 'The expiry date has passed. Enter the date on your current accreditation letter (renew with the QCTO first if it has expired).',
        'accreditation_expires_at.before' => 'Check the expiry date: accreditation runs for a few years, not more than ten.',
    ];

    public function __construct(
        private readonly ProviderAdmin $admin,
        private readonly ProviderPresenter $presenter,
        private readonly TenantContext $context,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->presenter->details($this->tenant())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(self::contactRules() + [
            'name' => ['sometimes', 'string', 'min:3', 'max:120'], 'legal_name' => ['nullable', 'string', 'max:160'],
            'registration_number' => ['nullable', 'string', 'max:40', 'regex:/^\d{4}\/\d{6}\/\d{2}$/'],
            'vat_number' => ['nullable', 'string', 'regex:/^4\d{9}$/'],
            'accreditation_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \/.-]{3,39}$/'],
            'accreditation_expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+11 years'], // 20 Dec 2026: not a date already past
        ], self::EXPIRY_MESSAGES);
        /** @var User $actor */
        $actor = $request->user();
        $this->admin->update($this->tenant(), $data, ProviderAdmin::ACADEMY_FIELDS, $actor);

        return response()->json(['data' => $this->presenter->details($this->tenant()->refresh())]);
    }

    /** @return array<string, list<string|RealEmail>> */
    public static function contactRules(): array
    {
        return [
            'contact_email' => ['nullable', 'max:190', new RealEmail],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'billing_email' => ['nullable', 'max:190', new RealEmail],
            'qcto_sdp_code' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'address' => ['sometimes', 'array'],
            'address.line1' => ['nullable', 'string', 'max:120'],
            'address.line2' => ['nullable', 'string', 'max:120'],
            'address.city' => ['nullable', 'string', 'max:80'],
            'address.province' => ['nullable', 'string', 'max:40'],
            'address.postal_code' => ['nullable', 'string', 'regex:/^\d{4}$/'],
        ];
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }
}
