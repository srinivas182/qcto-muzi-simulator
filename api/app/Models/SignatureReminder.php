<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SF-4e-1: one reminder to someone who still owes a signature.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $item contract:learner · contract:employer · contract:provider · induction · statement
 * @property string $channel whatsapp · sms · email · log
 * @property bool $automatic
 * @property string|null $sent_by
 * @property Carbon $sent_at
 */
final class SignatureReminder extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $fillable = ['enrolment_id', 'item', 'channel', 'automatic', 'sent_by', 'sent_at'];

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'sent_at' => 'datetime'];
    }
}
