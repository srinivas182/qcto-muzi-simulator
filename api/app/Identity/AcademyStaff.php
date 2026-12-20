<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Authorization\RoleService;
use App\Centres\CentreLimit;
use App\Models\Centre;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * CS-1: an academy's staff. The admin sees who works there (and who has not joined yet), invites a facilitator,
 * assessor, centre manager or other staff member by email with one role in every centre or in chosen centres, and
 * changes someone's role or centres later. Learners are not staff: they join through applications and classes.
 * Runs in the academy's context (row-level security keeps it to this academy).
 */
final class AcademyStaff
{
    /** Roles that are not staff. */
    private const NOT_STAFF = ['learner'];

    public function __construct(
        private readonly InvitationService $invitations,
        private readonly RoleService $roles,
        private readonly AuditLogger $audit,
        private readonly CentreLimit $limit,
    ) {}

    /** @return array{staff: list<array<string, mixed>>, invited: list<array<string, mixed>>, roles: list<array{key: string, name: string}>, centres: list<array{id: string, name: string}>} */
    public function list(): array
    {
        $centres = Centre::query()->orderBy('created_at')->get(['id', 'name']);
        $names = $centres->pluck('name', 'id');
        $staff = User::query()->whereHas('roles', fn ($q) => $q->whereIn('scope', [Role::SCOPE_TENANT, Role::SCOPE_EXTERNAL])->whereNotIn('key', self::NOT_STAFF))
            ->with('roles')->orderBy('name')->get()
            ->map(function (User $u) use ($names): array {
                $roles = $u->roles->filter(fn (Role $r) => ! in_array($r->key, self::NOT_STAFF, true));
                $centreIds = $roles->map(fn (Role $r) => $r->getRelationValue('pivot')?->centre_id)->all();

                return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'joined' => $u->last_login_at !== null,
                    'roles' => $roles->unique('key')->map(fn (Role $r) => ['key' => $r->key, 'name' => $r->name])->values()->all(),
                    // Every centre when any role has no centre; else the centres on the roles.
                    'centres' => in_array(null, $centreIds, true) ? null : collect($centreIds)->unique()->map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? ''])->values()->all()];
            })->filter(fn (array $p) => $this->mine($p['centres'] === null ? null : array_column($p['centres'], 'id')))->values()->all();
        $invited = Invitation::query()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->whereNotIn('role', self::NOT_STAFF)
            ->whereNull('learner_id')->orderByDesc('created_at')->get()
            ->map(fn (Invitation $i) => ['id' => $i->id, 'name' => $i->name, 'email' => $i->email, 'role' => $i->role,
                'centres' => $i->centre_ids === null ? null : array_map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? ''], $i->centre_ids),
                'expires_at' => $i->expires_at->toIso8601String(), 'mail' => InvitationMail::status($i)])->filter(fn (array $i) => $this->mine($i['centres'] === null ? null : array_column($i['centres'], 'id')))->values()->all();

        return ['staff' => $staff, 'invited' => $invited, 'roles' => $this->staffRoles(), 'centres' => $centres->map(fn (Centre $c) => ['id' => $c->id, 'name' => $c->name])->values()->all()];
    }

    /** 20 Dec 2026: the link of the invitation just made, to copy and share (WhatsApp) if the email does not arrive. */
    public ?string $lastUrl = null;

    /** @param list<string>|null $centreIds null: every centre */
    public function invite(Tenant $tenant, string $name, string $email, string $roleKey, ?array $centreIds, User $actor): Invitation
    {
        $role = $this->assignable($roleKey, $actor);
        $centreIds = $this->centres($centreIds);
        if (User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->exists()) {
            throw ValidationException::withMessages(['email' => 'Someone at this academy already has this email. Change their role or centres instead.']);
        }
        // Inviting the same email again replaces the earlier invitation (its link stops working).
        Invitation::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $r = $this->invitations->create($tenant, trim($name), $role->key, null, $email, $actor, $centreIds);
        InvitationMail::send($r['invitation'], $tenant->name, $r['url']);
        $this->audit->record('staff.invited', $r['invitation'], null, ['role' => $role->key, 'centres' => $centreIds === null ? 'all' : count($centreIds)], $actor);

        $this->lastUrl = $r['url'];

        return $r['invitation'];
    }

    /** 20 Dec 2026: send the invitation again (a new link; the earlier one stops working). */
    public function resend(Tenant $tenant, Invitation $invitation, User $actor): Invitation
    {
        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null || $invitation->email === null || $invitation->role === 'learner') {
            throw ValidationException::withMessages(['invitation' => 'This invitation can no longer be sent again.']);
        }

        return $this->invite($tenant, $invitation->name, $invitation->email, $invitation->role, $invitation->centre_ids, $actor);
    }

    /**
     * A staff member's role and centres.
     *
     * @param  list<string>|null  $centreIds  null: every centre
     */
    public function change(User $user, string $roleKey, ?array $centreIds, User $actor): void
    {
        $role = $this->assignable($roleKey, $actor);
        $centreIds = $this->centres($centreIds);
        $current = $user->roles()->get()->reject(fn (Role $r) => in_array($r->key, self::NOT_STAFF, true))
            ->map(fn (Role $r) => $r->getRelationValue('pivot')?->centre_id)->all();
        if (! $this->mine(in_array(null, $current, true) ? null : array_values(array_unique($current)), whole: true)) {
            throw ValidationException::withMessages(['centres' => 'This person also works in centres you do not manage. Ask an academy administrator.']);
        }
        $keep = $user->roles()->get()->filter(fn (Role $r) => in_array($r->key, self::NOT_STAFF, true))
            ->map(fn (Role $r) => ['role_id' => $r->id, 'centre_id' => $r->getRelationValue('pivot')?->centre_id])->values()->all();
        $assign = $centreIds === null ? [['role_id' => $role->id, 'centre_id' => null]] : array_map(fn (string $c) => ['role_id' => $role->id, 'centre_id' => $c], $centreIds);
        $this->roles->assign($actor, $user, [...$keep, ...$assign]);
    }

    /** @return list<array{key: string, name: string}> */
    private function staffRoles(): array
    {
        return Role::query()->whereIn('scope', [Role::SCOPE_TENANT, Role::SCOPE_EXTERNAL])->whereNotIn('key', self::NOT_STAFF)->orderBy('name')->get(['key', 'name'])
            ->map(fn (Role $r) => ['key' => $r->key, 'name' => $r->name])->values()->all();
    }

    private function assignable(string $key, User $actor): Role
    {
        $role = Role::query()->where('key', $key)->whereIn('scope', [Role::SCOPE_TENANT, Role::SCOPE_EXTERNAL])->first();
        if ($role === null || in_array($key, self::NOT_STAFF, true)) {
            throw ValidationException::withMessages(['role' => 'Choose a staff role.']);
        }
        foreach ($role->effectivePermissions() as $p) {
            if (! $actor->hasPermission($p) && ! in_array($p, RoleService::FUNCTIONAL_PERMISSIONS, true)) {
                throw ValidationException::withMessages(['role' => "You cannot give the role “{$role->name}” because it has permissions you do not have."]);
            }
        }

        return $role;
    }

    /**
     * @param  list<string>|null  $ids
     * @return list<string>|null
     */
    private function centres(?array $ids): ?array
    {
        if ($ids === null) {
            if ($this->limit->allowed() !== null) {
                throw ValidationException::withMessages(['centres' => 'Choose one or more of your centres.']);
            }

            return null;
        }
        $ids = array_values(array_unique($ids));
        if ($ids === [] || Centre::query()->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['centres' => 'Choose one or more of your centres, or every centre.']);
        }

        return $ids;
    }

    /**
     * CS-2: whether a staff member (their centres; null = every centre) is visible to (any overlap) or fully managed by
     * (`whole`) the signed-in person. Academy-wide people see and manage everyone.
     *
     * @param  list<string>|null  $centres
     */
    private function mine(?array $centres, bool $whole = false): bool
    {
        $allowed = $this->limit->allowed();
        if ($allowed === null) {
            return true;
        }
        if ($centres === null) {
            return false;
        }

        return $whole ? array_diff($centres, $allowed) === [] : array_intersect($centres, $allowed) !== [];
    }
}
