<?php

declare(strict_types=1);

namespace App\Verification;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Models\PractitionerRegistration;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * SF-4a-1: the documents a SETA verifier asks for about the academy and its people: the accreditation letter, and
 * each assessor's and moderator's registration (number, scope, expiry, letter) and signed SLA. Expiry is flagged 60
 * days ahead, so the academy renews before the verifier finds it. Files are PDF or images, stored encrypted.
 */
final class VerificationDocuments
{
    public const WARN_DAYS = 60;

    public const FILE_KINDS = ['letter', 'sla'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{accreditation: array<string, mixed>, people: list<array<string, mixed>>, problems: int}
     */
    public function overview(Tenant $tenant, string $seta = 'MICT'): array
    {
        $accreditation = $tenant->accreditationState() + [
            'number' => $tenant->accreditation_number, 'expires_at' => $tenant->accreditation_expires_at?->toDateString(),
            'scope' => $tenant->accreditation_scope, 'letter' => $tenant->accreditation_letter_path !== null,
        ];
        $regs = PractitionerRegistration::query()->where('seta', $seta)->get()->groupBy('user_id');
        $people = [];
        $problems = $accreditation['state'] === 'ok' && $accreditation['letter'] ? 0 : 1;
        foreach ($this->practitioners() as $user => $p) {
            $entry = ['user_id' => $user, 'name' => $p['name'], 'email' => $p['email'], 'roles' => []];
            foreach ($p['roles'] as $role) {
                $reg = ($regs->get($user) ?? collect())->firstWhere('role', $role);
                $row = $this->present($reg instanceof PractitionerRegistration ? $reg : null);
                $problems += $row['problems'] === [] ? 0 : 1;
                $entry['roles'][$role] = $row;
            }
            $people[] = $entry;
        }

        return ['accreditation' => $accreditation, 'people' => $people, 'problems' => $problems];
    }

    /**
     * @param  array{registration_number?: string|null, scope?: string|null, expires_on?: string|null, sla_signed_on?: string|null}  $data
     */
    public function save(User $practitioner, string $role, array $data, User $actor, string $seta = 'MICT'): PractitionerRegistration
    {
        $this->assertPractitioner($practitioner, $role);
        $reg = PractitionerRegistration::query()->firstOrNew(['user_id' => $practitioner->id, 'role' => $role, 'seta' => $seta]);
        $before = $reg->exists ? $reg->only(['registration_number', 'scope', 'expires_on', 'sla_signed_on']) : null;
        $reg->fill(array_intersect_key($data, array_flip(['registration_number', 'scope', 'expires_on', 'sla_signed_on'])) + ['updated_by' => $actor->id])->save();
        $this->audit->record('verification.registration_saved', $reg, ['before' => $before, 'after' => $reg->only(['registration_number', 'scope', 'expires_on', 'sla_signed_on'])],
            ['user' => $practitioner->name, 'role' => $role, 'seta' => $seta], $actor);

        return $reg;
    }

    /** Attaches the registration letter or the signed SLA; returns null when the file is not a PDF or image of at most 8 MB. */
    public function attach(User $practitioner, string $role, string $kind, UploadedFile $file, User $actor, string $seta = 'MICT'): ?PractitionerRegistration
    {
        $this->assertPractitioner($practitioner, $role);
        if (ApplyId::mime($file) === null) {
            return null;
        }
        $reg = PractitionerRegistration::query()->firstOrNew(['user_id' => $practitioner->id, 'role' => $role, 'seta' => $seta]);
        $column = $kind === 'sla' ? 'sla_path' : 'letter_path';
        $old = $reg->{$column};
        $reg->{$column} = $this->store($file);
        $reg->updated_by = $actor->id;
        $reg->save();
        if (is_string($old)) {
            Storage::disk('local')->delete($old);
        }
        $this->audit->record('verification.file_uploaded', $reg, null, ['user' => $practitioner->name, 'role' => $role, 'kind' => $kind], $actor);

        return $reg;
    }

    public function saveAccreditationScope(Tenant $tenant, ?string $scope, User $actor): void
    {
        $before = $tenant->accreditation_scope;
        $tenant->forceFill(['accreditation_scope' => $scope])->save();
        $this->audit->record('verification.accreditation_scope_saved', $tenant, ['before' => $before, 'after' => $scope], [], $actor);
    }

    public function attachAccreditationLetter(Tenant $tenant, UploadedFile $file, User $actor): bool
    {
        if (ApplyId::mime($file) === null) {
            return false;
        }
        $old = $tenant->accreditation_letter_path;
        $tenant->forceFill(['accreditation_letter_path' => $this->store($file)])->save();
        if ($old !== null) {
            Storage::disk('local')->delete($old);
        }
        $this->audit->record('verification.file_uploaded', $tenant, null, ['kind' => 'accreditation_letter'], $actor);

        return true;
    }

    /** @return array{mime: string, name: string, data: string}|null the decrypted file, audited as viewed */
    public function open(?string $path, string $what, User $actor): ?array
    {
        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $this->audit->record('verification.file_viewed', null, null, ['kind' => $what], $actor);

        return ApplyId::open($path);
    }

    public function registration(User $practitioner, string $role, string $seta = 'MICT'): ?PractitionerRegistration
    {
        return PractitionerRegistration::query()->where(['user_id' => $practitioner->id, 'role' => $role, 'seta' => $seta])->first();
    }

    /**
     * Registration numbers for NLRD and the verification report.
     *
     * @param  list<string>  $userIds
     * @return array<string, string> user id => number
     */
    public static function numbers(array $userIds, string $role, string $seta = 'MICT'): array
    {
        if ($userIds === []) {
            return [];
        }

        return PractitionerRegistration::query()->whereIn('user_id', array_values(array_unique($userIds)))->where(['role' => $role, 'seta' => $seta])
            ->whereNotNull('registration_number')->pluck('registration_number', 'user_id')->map(fn ($n) => (string) $n)->all();
    }

    /**
     * Staff who assess or moderate here, with the roles that need a registration.
     *
     * @return array<string, array{name: string, email: string, roles: list<string>}>
     */
    public function practitioners(): array
    {
        $out = [];
        $users = User::query()->whereHas('roles', fn ($q) => $q->whereIn('scope', [Role::SCOPE_TENANT, Role::SCOPE_EXTERNAL]))->with('roles')->orderBy('name')->get();
        foreach ($users as $u) {
            $perms = $u->roles->flatMap(fn (Role $r) => $r->effectivePermissions())->all();
            $roles = array_values(array_filter([
                in_array('assessments.review', $perms, true) ? 'assessor' : null,
                in_array('moderation.perform', $perms, true) ? 'moderator' : null,
            ]));
            if ($roles !== []) {
                $out[$u->id] = ['name' => $u->name, 'email' => $u->email, 'roles' => $roles];
            }
        }

        return $out;
    }

    /** @return array{registration_number: string|null, scope: string|null, expires_on: string|null, sla_signed_on: string|null, letter: bool, sla: bool, state: string, days_left: int|null, problems: list<string>} */
    private function present(?PractitionerRegistration $reg): array
    {
        $days = $reg?->expires_on === null ? null : (int) now()->startOfDay()->diffInDays(Carbon::parse($reg->expires_on)->startOfDay(), false);
        $state = $reg === null || blank($reg->registration_number) ? 'missing' : ($days === null ? 'no_expiry' : ($days < 0 ? 'expired' : ($days <= self::WARN_DAYS ? 'expiring' : 'ok')));
        $problems = array_values(array_filter([
            $state !== 'ok' ? $state : null,
            $reg?->letter_path === null ? 'no_letter' : null,
            $reg?->sla_path === null ? 'no_sla' : null,
        ]));

        return ['registration_number' => $reg?->registration_number, 'scope' => $reg?->scope, 'expires_on' => $reg?->expires_on?->toDateString(),
            'sla_signed_on' => $reg?->sla_signed_on?->toDateString(), 'letter' => $reg?->letter_path !== null, 'sla' => $reg?->sla_path !== null,
            'state' => $state, 'days_left' => $days, 'problems' => $problems];
    }

    private function assertPractitioner(User $practitioner, string $role): void
    {
        $roles = $this->practitioners()[$practitioner->id]['roles'] ?? [];
        abort_unless(in_array($role, PractitionerRegistration::ROLES, true) && in_array($role, $roles, true), 404);
    }

    /** Same encrypted format as other private uploads (ApplyId::open reads it). */
    private function store(UploadedFile $file): string
    {
        $path = 'verification/'.Str::uuid()->toString().'.bin';
        Storage::disk('local')->put($path, Crypt::encryptString((string) json_encode([
            'mime' => ApplyId::mime($file), 'name' => Str::limit($file->getClientOriginalName(), 120, ''), 'data' => base64_encode((string) file_get_contents((string) $file->getRealPath())),
        ])));

        return $path;
    }
}
