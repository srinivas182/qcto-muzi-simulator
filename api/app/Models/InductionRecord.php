<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SF-3c: a learner's signed induction checklist.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property list<array{text: string, ticked: bool}> $items
 * @property string $learner_name
 * @property Carbon $learner_signed_at
 * @property array<string, mixed>|null $learner_evidence 5c-S: the signing record
 * @property array<string, mixed>|null $staff_evidence
 * @property string|null $learner_ip
 * @property string|null $learner_device
 * @property string|null $staff_id
 * @property string|null $staff_name
 * @property Carbon|null $staff_signed_at
 * @property string|null $issued_document_id
 */
class InductionRecord extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'items', 'learner_name', 'learner_signed_at', 'learner_ip', 'learner_device', 'staff_id', 'staff_name', 'staff_signed_at', 'issued_document_id', 'learner_evidence', 'staff_evidence'];

    protected function casts(): array
    {
        return ['items' => 'array', 'learner_signed_at' => 'datetime', 'staff_signed_at' => 'datetime', 'learner_evidence' => 'array', 'staff_evidence' => 'array'];
    }
}
