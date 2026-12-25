<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * PE-1a: a photo of the work, taken in class; one group photo can belong to several learners' records.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $attendance_session_id
 * @property string $path
 * @property string $sha256
 * @property int $bytes
 * @property Carbon|null $taken_at
 * @property list<string> $flags
 * @property string|null $taken_by
 * @property array<string, mixed> $capture
 * @property string|null $client_id
 * @property Carbon $created_at
 */
class PracticalPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['attendance_session_id', 'path', 'sha256', 'bytes', 'taken_at', 'flags', 'taken_by', 'capture', 'client_id'];

    protected function casts(): array
    {
        return ['taken_at' => 'datetime', 'flags' => 'array', 'capture' => 'array', 'bytes' => 'integer'];
    }

    /** @return BelongsToMany<PracticalRecord, $this> */
    public function records(): BelongsToMany
    {
        return $this->belongsToMany(PracticalRecord::class, 'practical_photo_record')->withPivot('tenant_id');
    }
}
