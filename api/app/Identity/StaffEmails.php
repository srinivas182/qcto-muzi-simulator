<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Invitation;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * OPS-3 (pending: "HQ correcting staff emails"): HQ corrects an academy staff member's email, or the email on a staff
 * invitation that never arrived (a typo, an old address), and the invitation goes out again to the right address.
 * Audited without the addresses.
 */
final class StaffEmails
{
    public function __construct(private readonly TenantContext $context, private readonly InvitationService $invitations, private readonly AuditLogger $audit) {}

    /** @return list<array{id: string, name: string, email: string|null, role: string, expires_at: string, mail: mixed}> the academy's open staff invitations */
    public function invited(Tenant $tenant): array
    {
        return $this->context->runAs($tenant, fn () => Invitation::query()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())
            ->whereNull('learner_id')->where('role', '!=', 'learner')->orderByDesc('created_at')->get()
            ->map(fn (Invitation $i) => ['id' => $i->id, 'name' => $i->name, 'email' => $i->email, 'role' => $i->role, 'expires_at' => $i->expires_at->toIso8601String(), 'mail' => InvitationMail::status($i)])
            ->values()->all());
    }

    public function correctUser(Tenant $tenant, string $userId, string $email, User $actor): void
    {
        $email = self::clean($email);
        $this->context->runAs($tenant, function () use ($userId, $email, $actor): void {
            $user = User::query()->findOrFail($userId);
            $this->assertFree($email, $user->id);
            $user->forceFill(['email' => $email, 'email_verified_at' => null])->save();
            $this->audit->record('staff.email_corrected', $user, null, ['by' => 'hq'], $actor);
        });
    }

    /** The invitation is replaced by one to the right address (the old link stops working) and sent. */
    public function correctInvitation(Tenant $tenant, string $invitationId, string $email, User $actor): void
    {
        $email = self::clean($email);
        $this->context->runAs($tenant, function () use ($tenant, $invitationId, $email, $actor): void {
            $old = Invitation::query()->findOrFail($invitationId);
            if ($old->accepted_at !== null || $old->revoked_at !== null || $old->role === 'learner') {
                throw ValidationException::withMessages(['email' => 'This invitation has already been used or cancelled.']);
            }
            $this->assertFree($email, null);
            $old->forceFill(['revoked_at' => now()])->save();
            $r = $this->invitations->create($tenant, $old->name, $old->role, null, $email, $actor, $old->centre_ids);
            InvitationMail::send($r['invitation'], $tenant->name, $r['url']);
            $this->audit->record('staff.invitation_email_corrected', $r['invitation'], null, ['by' => 'hq'], $actor);
        });
    }

    private function assertFree(string $email, ?string $except): void
    {
        $taken = User::query()->whereRaw('lower(email) = ?', [$email])->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'Someone at this academy already uses this email.']);
        }
    }

    private static function clean(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        }

        return $email;
    }
}
