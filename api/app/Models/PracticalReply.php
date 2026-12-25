<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE-1b: a message on a practical record, from the learner or from staff, optionally with a photo.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $practical_record_id
 * @property string|null $author_id
 * @property string $author learner · staff
 * @property string $body
 * @property bool $not_right
 * @property string|null $photo_path
 * @property string|null $photo_sha256
 * @property array<string, mixed> $capture
 * @property string|null $client_id
 * @property Carbon $created_at
 */
class PracticalReply extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['practical_record_id', 'author_id', 'author', 'body', 'not_right', 'photo_path', 'photo_sha256', 'capture', 'client_id'];

    protected function casts(): array
    {
        return ['not_right' => 'boolean', 'capture' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
