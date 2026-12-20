<?php

declare(strict_types=1);

namespace App\Centres;

use App\Audit\AuditLogger;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\LicencePool;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The academy's training centres: where each one is, how to reach it (printed on its documents), the check-in radius
 * for attendance, and what runs there (staff, classes, learners, seats). Adding a centre is a purchase (Plan & seats).
 */
final class CentreDirectory
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{centres: list<array<string, mixed>>, all_centre_staff: int} */
    public function list(): array
    {
        $centres = Centre::query()->orderBy('name')->get();
        $ids = $centres->pluck('id')->all();
        $staffRoles = Role::query()->where('key', '!=', 'learner')->pluck('id'); // learners hold a role too, but are not staff
        $staff = RoleAssignment::query()->whereIn('centre_id', $ids)->whereIn('role_id', $staffRoles)->selectRaw('centre_id, count(distinct user_id) as n')->groupBy('centre_id')->pluck('n', 'centre_id');
        $classes = Cohort::query()->whereIn('centre_id', $ids)->selectRaw('centre_id, count(*) as n')->groupBy('centre_id')->pluck('n', 'centre_id');
        $learners = Enrolment::query()->join('cohorts', 'cohorts.id', '=', 'enrolments.cohort_id')->whereIn('cohorts.centre_id', $ids)
            ->whereIn('enrolments.status', Enrolment::CURRENT)->selectRaw('cohorts.centre_id as centre_id, count(*) as n')->groupBy('cohorts.centre_id')->pluck('n', 'centre_id');
        $seats = LicencePool::query()->whereIn('centre_id', $ids)->where('status', 'active')->selectRaw('centre_id, sum(seats) as n')->groupBy('centre_id')->pluck('n', 'centre_id');
        $allCentres = RoleAssignment::query()->whereNull('centre_id')->whereNotNull('tenant_id')->whereIn('role_id', $staffRoles)->distinct()->count('user_id');

        return ['all_centre_staff' => $allCentres, 'centres' => $centres->map(fn (Centre $c) => [
            'id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'address' => $c->address, 'phone' => $c->phone, 'email' => $c->email,
            'geofence_radius_m' => $c->geofence_radius_m, 'latitude' => $c->latitude, 'longitude' => $c->longitude, 'plan_until' => $c->plan_until?->toDateString(),
            'staff' => (int) ($staff[$c->id] ?? 0), 'classes' => (int) ($classes[$c->id] ?? 0), 'learners' => (int) ($learners[$c->id] ?? 0), 'seats' => (int) ($seats[$c->id] ?? 0),
        ])->all()];
    }

    /** @param  array{name: string, address?: string|null, phone?: string|null, email?: string|null, geofence_radius_m?: int|null, latitude?: float|null, longitude?: float|null}  $data */
    public function update(Centre $centre, array $data, User $actor): Centre
    {
        $fields = ['name', 'address', 'phone', 'email', 'geofence_radius_m', 'latitude', 'longitude'];
        $before = $centre->only($fields);
        $clean = fn (?string $v) => $v !== null && trim($v) !== '' ? trim($v) : null;
        DB::transaction(fn () => $centre->update([
            'name' => trim($data['name']), 'address' => $clean($data['address'] ?? null), 'phone' => $clean($data['phone'] ?? null), 'email' => $clean($data['email'] ?? null),
            'geofence_radius_m' => $data['geofence_radius_m'] ?? $centre->geofence_radius_m,
            // 20 Dec 2026: the centre's point on the map (from the address or a dragged pin) for the check-in radius.
            ...(array_key_exists('latitude', $data) ? ['latitude' => $data['latitude'], 'longitude' => $data['longitude'] ?? null] : []),
        ]));
        $this->audit->record('centres.changed', $centre, ['before' => $before, 'after' => $centre->only($fields)], [], $actor);

        return $centre;
    }
}
