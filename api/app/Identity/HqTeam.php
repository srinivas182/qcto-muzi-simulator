<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sprint V1b: the HQ team. HQ admins see who has HQ access and invite new people (for example a provider's subject
 * experts as reviewers) by email. The new person chooses their own password from the emailed link; nobody else ever
 * sees it. HQ roles only: provider and learner roles are never given here.
 */
final class HqTeam
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PasswordResetService $resets,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<array{id: string, name: string, email: string|null, roles: list<array{key: string, name: string}>, status: string, joined: bool}> */
    public function list(): array
    {
        return $this->context->runAs(null, fn (): array => User::query()->whereNull('tenant_id')
            ->whereHas('roles', fn ($q) => $q->where('scope', Role::SCOPE_PLATFORM))
            ->with(['roles' => fn ($q) => $q->where('scope', Role::SCOPE_PLATFORM)])->orderBy('name')->get()
            ->map(fn (User $u): array => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status,
                'roles' => $u->roles->map(fn (Role $r) => ['key' => $r->key, 'name' => $r->name])->values()->all(),
                // Joined: they chose their password and signed in at least once.
                'joined' => $u->last_login_at !== null,
            ])->values()->all(), platform: true);
    }

    /** Add someone to HQ with one HQ role and email them a link to choose their password. */
    public function invite(string $name, string $email, string $roleKey, string $baseUrl, User $actor): User
    {
        $email = Str::lower(trim($email));
        $role = Role::query()->whereNull('tenant_id')->where('scope', Role::SCOPE_PLATFORM)->where('key', $roleKey)->first();
        if ($role === null) {
            throw ValidationException::withMessages(['role' => 'Choose an HQ role.']);
        }
        $user = $this->context->runAs(null, function () use ($name, $email, $role): User {
            if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages(['email' => 'Someone already has an account with this email.']);
            }
            $u = User::query()->create([
                // A long random password nobody knows: the person sets their own from the email.
                'name' => trim($name), 'email' => $email, 'password' => Str::password(40), 'email_verified_at' => now(),
            ]);
            $u->roles()->attach($role->id, ['tenant_id' => null]);

            return $u;
        }, platform: true);
        $this->resets->welcome($user, $baseUrl, $role->name, $actor->name);
        $this->audit->record('platform.staff_invited', $user, null, ['role' => $role->key], $actor);

        return $user;
    }

    /** A fresh link for someone who has not joined yet (the first one expired or got lost). */
    public function resend(User $user, string $baseUrl, User $actor): void
    {
        if ($user->tenant_id !== null || $user->last_login_at !== null) {
            throw ValidationException::withMessages(['user' => 'Only HQ people who have not joined yet can get a new link.']);
        }
        $role = $user->roles()->where('scope', Role::SCOPE_PLATFORM)->first();
        abort_if($role === null, 404);
        $this->resets->welcome($user, $baseUrl, $role->name, $actor->name);
        $this->audit->record('platform.staff_invite_resent', $user, null, [], $actor);
    }
}
