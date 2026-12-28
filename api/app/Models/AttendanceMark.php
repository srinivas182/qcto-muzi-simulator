<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One learner's mark in an attendance register (Sprint 8.1).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $session_id
 * @property string $enrolment_id
 * @property string|null $client_id
 * @property string $status present · late · absent
 * @property list<string> $flags outside · no_location · offline
 * @property string $source learner · manual
 * @property Carbon|null $checked_in_at
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int|null $accuracy_m
 * @property int|null $distance_m
 * @property string|null $selfie_path
 * @property int|null $selfie_bytes
 * @property string|null $reason
 * @property string|null $marked_by
 * @property string|null $method phone · code · manual (5c-4)
 * @property string|null $device_id
 * @property Carbon|null $checked_out_at
 * @property list<string> $confirmations the "I'm still here" checks answered (ping ids)
 * @property Carbon|null $help_at HELP-1: the learner's open "I need help"
 * @property string|null $help_note
 * @property int $help_count
 * @property Carbon|null $helped_at
 * @property string|null $helped_by
 * @property array<string, list<string>> $reach PUSH-1: how the learner was reached per check (push, whatsapp, sms)
 * @property array<string, mixed>|null $evidence
 * @property-read Enrolment $enrolment
 */
class AttendanceMark extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUSES = ['present', 'late', 'absent'];

    /** @var array<string, mixed> */
    protected $attributes = ['confirmations' => '[]', 'reach' => '{}'];

    protected $fillable = ['session_id', 'enrolment_id', 'client_id', 'status', 'flags', 'source', 'checked_in_at', 'latitude', 'longitude', 'accuracy_m', 'distance_m', 'selfie_path', 'selfie_bytes', 'reason', 'marked_by', 'method', 'device_id', 'checked_out_at', 'confirmations', 'evidence', 'reach', 'help_at', 'help_note', 'help_count', 'helped_at', 'helped_by'];

    protected function casts(): array
    {
        return ['flags' => 'array', 'checked_in_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'accuracy_m' => 'integer', 'distance_m' => 'integer', 'selfie_bytes' => 'integer', 'checked_out_at' => 'datetime', 'confirmations' => 'array', 'evidence' => 'array', 'reach' => 'array', 'help_at' => 'datetime', 'help_count' => 'integer', 'helped_at' => 'datetime'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }
}
