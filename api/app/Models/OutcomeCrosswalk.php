<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sprint C6c: an earlier outcome (from_code) serves a curriculum outcome (to_code). Proposed by the AI or confirmed by
 * an expert; only confirmed entries link content.
 *
 * @property string $id
 * @property string $programme_id
 * @property string $from_code
 * @property string $to_code
 * @property string $status proposed · ai (linked, awaiting an expert) · mcs (U2-4e: linked from the MCS map, awaiting an expert) · confirmed
 * @property string|null $reason
 * @property string|null $confirmed_by
 * @property Carbon|null $confirmed_at
 */
class OutcomeCrosswalk extends Model
{
    use HasUuids;

    public const PROPOSED = 'proposed';

    public const CONFIRMED = 'confirmed';

    /** Launch (pilot): applied as the AI proposed it, linking content now; an expert still confirms or removes it. */
    public const AI = 'ai';

    /** U2-4e: applied from the links MCS drew (CrosswalkMaps), linking content now; an expert still confirms or removes it. */
    public const MCS = 'mcs';

    /** Statuses that link content. */
    public const LINKING = [self::CONFIRMED, self::AI, self::MCS];

    protected $fillable = ['programme_id', 'from_code', 'to_code', 'status', 'reason', 'confirmed_by', 'confirmed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }
}
