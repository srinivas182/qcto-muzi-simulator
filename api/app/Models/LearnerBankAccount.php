<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * U7-3c: a learner's bank account for stipends, encrypted; only finance (stipends.manage) may open it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $learner_id
 * @property array{holder: string, bank: string, account: string, branch: string, type: string} $details_encrypted
 * @property string $account_last4
 * @property string $bank
 */
final class LearnerBankAccount extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['learner_id', 'details_encrypted', 'account_last4', 'bank'];

    protected function casts(): array
    {
        return ['details_encrypted' => 'encrypted:array'];
    }
}
