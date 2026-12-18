<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * U7-4b: one month's stipend proof for a project (and company).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $project_id
 * @property string|null $company_id
 * @property Carbon $month
 * @property string|null $register_path
 * @property string|null $statement_path
 * @property int|null $learners_paid
 * @property int|null $amount_cents
 * @property string|null $uploaded_by
 * @property Carbon|null $updated_at
 */
final class StipendProof extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['project_id', 'company_id', 'month', 'register_path', 'statement_path', 'learners_paid', 'amount_cents', 'uploaded_by'];

    protected function casts(): array
    {
        return ['month' => 'date', 'learners_paid' => 'integer', 'amount_cents' => 'integer'];
    }
}
