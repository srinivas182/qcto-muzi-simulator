<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * OB-5: an interviewer's note and 1-5 scores on an interview.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $interview_id
 * @property string|null $author_id
 * @property string|null $company_id
 * @property string|null $body
 * @property array<string, int>|null $scores
 * @property bool $shared_with_company
 * @property Carbon $created_at
 * @property-read User|null $author
 * @property-read Company|null $company
 */
class InterviewNote extends Model
{
    use BelongsToTenant, HasUuids;

    /** The score sheet: what a learnership interviewer usually rates. */
    public const CRITERIA = ['communication', 'attitude', 'computer'];

    protected $fillable = ['interview_id', 'author_id', 'company_id', 'body', 'scores', 'shared_with_company'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'shared_with_company' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
