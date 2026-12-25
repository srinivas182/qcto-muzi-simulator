<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Models\PracticalRecord;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * PE-1 decisions (Srini, 25 Dec 2026), the academy's settings for practical work from class:
 *  1. who may sign off: everyone with the sign-off permission (default), chosen roles, or chosen people; and whether
 *     the facilitator who recorded the work may also sign it off (off by default: the assessor is someone else);
 *  3. how many years the photos are kept (default 5).
 */
final class PracticalSettings
{
    public const WHO = ['permission', 'roles', 'people'];

    public const DEFAULT_YEARS = 5;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{who: string, role_keys: list<string>, user_ids: list<string>, recorder_may_sign: bool, photo_years: int} */
    public static function of(?Tenant $tenant = null): array
    {
        $tenant ??= app(TenantContext::class)->tenant();
        $s = (array) ($tenant?->settings['practical'] ?? []);
        $who = in_array($s['who'] ?? null, self::WHO, true) ? (string) $s['who'] : 'permission';

        return [
            'who' => $who,
            'role_keys' => array_values(array_map('strval', (array) ($s['role_keys'] ?? []))),
            'user_ids' => array_values(array_map('strval', (array) ($s['user_ids'] ?? []))),
            'recorder_may_sign' => (bool) ($s['recorder_may_sign'] ?? false),
            'photo_years' => max(1, min(10, (int) ($s['photo_years'] ?? self::DEFAULT_YEARS))),
        ];
    }

    /** May this person sign off practical work (and see the class review)? */
    public static function maySignOff(User $user): bool
    {
        $s = self::of();

        return match ($s['who']) {
            'roles' => $user->roles()->whereIn('scope', [Role::SCOPE_TENANT, Role::SCOPE_EXTERNAL])->whereIn('key', $s['role_keys'])->exists(),
            'people' => in_array($user->id, $s['user_ids'], true),
            default => $user->hasPermission('assessments.signoff'),
        };
    }

    /** May this person sign off this record? Not their own record unless the academy allows it. */
    public static function maySignOffRecord(User $user, PracticalRecord $record): bool
    {
        return self::maySignOff($user) && ($record->recorded_by !== $user->id || self::of()['recorder_may_sign']);
    }

    /** @param array<string, mixed> $in */
    public function configure(Tenant $tenant, array $in, User $by): void
    {
        $before = self::of($tenant);
        $next = array_merge($before, array_intersect_key($in, $before));
        if ($next['who'] === 'roles' && $next['role_keys'] === []) {
            throw ValidationException::withMessages(['role_keys' => 'Choose at least one role that may sign off.']);
        }
        if ($next['who'] === 'people' && $next['user_ids'] === []) {
            throw ValidationException::withMessages(['user_ids' => 'Choose at least one person who may sign off.']);
        }
        $settings = $tenant->settings;
        $settings['practical'] = $next;
        $tenant->forceFill(['settings' => $settings])->save();
        $this->audit->record('practical.settings_changed', $tenant, ['before' => $before, 'after' => self::of($tenant)], [], $by);
    }
}
