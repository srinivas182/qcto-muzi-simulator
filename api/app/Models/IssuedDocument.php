<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SF-3a: one document the academy issued (a letter, statement, report). Its number is printed on the document and
 * its public code is behind the QR code anyone can scan to check the document is genuine.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $kind
 * @property string $title
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $centre_id
 * @property string $code
 * @property string|null $sha256
 * @property string|null $issued_by
 * @property array<string, mixed>|null $issued_evidence 5c-S: the academy's signing record
 * @property Carbon $issued_at
 * @property Carbon|null $withdrawn_at
 * @property string|null $withdrawn_reason
 * @property string|null $path SF-3b: the issued file (private storage), when it is kept
 */
class IssuedDocument extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['number', 'kind', 'title', 'subject_type', 'subject_id', 'centre_id', 'code', 'sha256', 'issued_by', 'issued_at', 'withdrawn_at', 'withdrawn_reason', 'path', 'issued_evidence'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'withdrawn_at' => 'datetime', 'issued_evidence' => 'array'];
    }
}
