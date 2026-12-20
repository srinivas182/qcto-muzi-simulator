<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U7-3c: one person's signature on a contract.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $contract_id
 * @property string $role learner · employer · provider
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string $token_hash
 * @property string $status pending · signed · cancelled
 * @property string|null $signed_name
 * @property array<string, mixed>|null $evidence 5c-S: the signing record
 * @property Carbon|null $signed_at
 * @property string|null $ip
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $accuracy_m
 * @property string|null $location_flag far · abroad · in_person
 * @property int|null $distance_km
 * @property string|null $confirmed_by
 * @property Carbon $expires_at
 * @property Carbon|null $sent_at
 * @property-read Contract $contract
 */
final class SignatureRequest extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['contract_id', 'role', 'name', 'phone', 'email', 'token_hash', 'status', 'signed_name', 'signed_at', 'ip', 'latitude', 'longitude',
        'accuracy_m', 'location_flag', 'distance_km', 'confirmed_by', 'expires_at', 'sent_at', 'evidence'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'expires_at' => 'datetime', 'sent_at' => 'datetime', 'accuracy_m' => 'integer', 'distance_km' => 'integer', 'evidence' => 'array'];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
