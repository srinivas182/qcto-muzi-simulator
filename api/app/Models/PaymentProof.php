<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * OB-4: an academy's proof of EFT payment for an invoice, and HQ's check of it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string $path
 * @property string $status pending · confirmed · rejected
 * @property Carbon $paid_on
 * @property string|null $reference
 * @property string|null $note
 * @property string|null $uploaded_by
 * @property string|null $checked_by
 * @property Carbon|null $checked_at
 * @property Carbon $created_at
 * @property-read Invoice $invoice
 */
class PaymentProof extends Model
{
    use BelongsToTenant, HasUuids;

    public const PENDING = 'pending';

    public const CONFIRMED = 'confirmed';

    public const REJECTED = 'rejected';

    protected $fillable = ['invoice_id', 'path', 'status', 'paid_on', 'reference', 'note', 'uploaded_by', 'checked_by', 'checked_at'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'checked_at' => 'datetime'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
