<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Authorization\Navigation;
use App\Authorization\PermissionRegistry;
use App\Branding\BrandingService;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureProviderOpen;
use App\Identity\Authenticator;
use App\Identity\OtpService;
use App\Identity\TwoStepPolicy;
use App\Models\Centre;
use App\Models\SupportSession;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything the app shell needs after sign-in, in one request: who you are, what you may do,
 * your menu, the provider's branding and any active HQ support view.
 */
final class SessionController extends Controller
{
    public function __construct(
        private readonly Authenticator $auth,
        private readonly TenantContext $context,
        private readonly BrandingService $branding,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenant = $this->context->tenant();
        $support = $request->attributes->get('support_session');

        if ($support instanceof SupportSession) {
            $area = 'tenant';
            $permissions = array_values(array_filter(
                PermissionRegistry::keys('tenant'),
                fn (string $p) => ! in_array($p, ['learning.use', 'review_pack.view', 'attendance.confirm_workplace'], true),
            ));
        } else {
            $area = $this->context->isPlatform() ? 'platform' : 'tenant';
            $permissions = $user->permissions();
        }

        return response()->json(['data' => [
            'area' => $area,
            'user' => $this->auth->present($user),
            'permissions' => $permissions,
            // Varad, 28 Dec 2026: the role is shown under the name in the account menu.
            'roles' => $support instanceof SupportSession ? [] : $user->roles()->pluck('name')->unique()->values()->all(),
            'navigation' => Navigation::for($area, $permissions),
            'otp_test_mode' => OtpService::testCode() !== null, // staff and HQ see a "test codes are on" banner
            'two_step' => $support instanceof SupportSession ? null : app(TwoStepPolicy::class)->present($user), // SEC-1d
            // CS-2: the centres this person works in, for the "All centres / one centre" picker (staff of 2+ centres).
            'centres' => $tenant !== null && ($user->hasPermission('classes.view') || $user->hasPermission('learners.view'))
                ? Centre::query()->orderBy('created_at')->get(['id', 'name'])->map(fn (Centre $c) => ['id' => $c->id, 'name' => $c->name])->values()->all() : [],
            'tenant' => $tenant === null ? null : [
                'id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug, 'status' => $tenant->status,
                // Staff of a suspended provider see "account on hold" instead of the app.
                'on_hold' => $tenant->isSuspended() && ! ($support instanceof SupportSession) && EnsureProviderOpen::isStaff($user),
                'branding' => $this->branding->present($tenant),
            ],
            'support' => $support instanceof SupportSession ? [
                'id' => $support->id,
                'staff_name' => $support->staff_name,
                'reason' => $support->reason,
                'expires_at' => $support->expires_at->toIso8601String(),
            ] : null,
            'locales' => config('app.locales'),
        ]]);
    }
}
