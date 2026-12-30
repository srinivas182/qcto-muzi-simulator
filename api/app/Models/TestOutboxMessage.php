<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message the platform would have sent, kept on a test server only (see TestOutbox).
 *
 * @property string $id
 * @property string $channel
 * @property string $recipient
 * @property string|null $subject
 * @property string $body
 * @property Carbon $created_at
 */
class TestOutboxMessage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'test_outbox';

    protected $fillable = ['channel', 'recipient', 'subject', 'body'];
}
