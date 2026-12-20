<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * OB-1: a demo request from the platform's landing page.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $academy
 * @property int|null $learners
 * @property string|null $message
 * @property string $status new · contacted · closed
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class DemoRequest extends Model
{
    use HasUuids;

    public const STATUSES = ['new', 'contacted', 'closed'];

    protected $fillable = ['name', 'email', 'phone', 'academy', 'learners', 'message', 'status'];

    protected function casts(): array
    {
        return ['learners' => 'integer'];
    }
}
