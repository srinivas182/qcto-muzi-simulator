<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserConsent;
use App\Sites\LegalPages;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;

/**
 * POPIA consent records. Each purpose has a version; when the version changes, people are asked
 * again at their next sign-in. Every decision is stored with time, IP address and device.
 */
final class ConsentService
{
    /**
     * @return array<string, string> purpose => current version. OB-5b: an academy that edits its terms or POPIA notice
     *                               adds its own edit number, so its people are asked to agree again.
     */
    public function current(?User $user = null): array
    {
        /** @var array<string, string> $versions */
        $versions = config('identity.consents', []);
        $tenant = $user !== null && $user->tenant_id !== null ? Tenant::query()->find($user->tenant_id) : app(TenantContext::class)->tenant();
        $out = [];
        foreach ($versions as $purpose => $base) {
            $out[$purpose] = LegalPages::consentVersion($tenant, $purpose, $base);
        }

        return $out;
    }

    /** @return list<string> purposes the user still has to agree to */
    public function outstanding(User $user): array
    {
        $outstanding = [];

        foreach ($this->current($user) as $purpose => $version) {
            $latest = UserConsent::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->latest()
                ->orderByDesc('id') // two decisions in the same second: the later one (ids are time-ordered)
                ->first();

            if ($latest === null || ! $latest->granted || $latest->version !== $version) {
                $outstanding[] = $purpose;
            }
        }

        return $outstanding;
    }

    public function record(User $user, string $purpose, bool $granted, ?Request $request = null): UserConsent
    {
        $consent = new UserConsent([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'version' => $this->current($user)[$purpose] ?? config('identity.optional_consents.'.$purpose, 'unversioned'),
            'granted' => $granted,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
        ]);
        $consent->tenant_id = $user->tenant_id;
        $consent->save();
        app(AuditLogger::class)->record($granted ? 'consent.granted' : 'consent.withdrawn', $user, null, ['purpose' => $purpose, 'version' => $consent->version], $user);

        return $consent;
    }
}
