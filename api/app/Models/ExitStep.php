<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * U7-5b: one step of a learner's exit (see App\Exit\ExitFiles::STEPS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $key
 * @property Carbon $done_on
 * @property string|null $reference
 * @property string|null $note
 * @property string|null $recorded_by
 */
class ExitStep extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'key', 'done_on', 'reference', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['done_on' => 'date'];
    }
}
