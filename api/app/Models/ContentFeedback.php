<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * U2-3b: a tester's feedback on one step of a course (a lesson, a simulator run, a topic quiz).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $enrolment_id
 * @property string|null $activity_id
 * @property string $step
 * @property string $verdict right · change · wrong
 * @property string|null $body
 * @property string|null $quote
 * @property string|null $author_id
 * @property Carbon|null $resolved_at
 * @property string|null $resolved_by
 * @property Carbon $created_at
 */
class ContentFeedback extends Model
{
    use BelongsToTenant, HasUuids;

    public const VERDICTS = ['right', 'change', 'wrong'];

    protected $table = 'content_feedback';

    protected $fillable = ['enrolment_id', 'activity_id', 'step', 'verdict', 'body', 'quote', 'author_id', 'resolved_at', 'resolved_by'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
