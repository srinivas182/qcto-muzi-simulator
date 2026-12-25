<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Models\PracticalPhoto;
use App\Models\PracticalReply;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * PE-1c (decision 3, Srini 25 Dec 2026; POPIA): photos of practical work are kept for the academy's chosen number of
 * years (default 5), then deleted with their files. Photos no longer on any learner's record (the learner's record was
 * deleted, or a photo was taken and never used) are deleted after a day.
 */
final class PracticalPhotoPurge
{
    public static function run(): int
    {
        $n = 0;
        foreach (Tenant::query()->get(['id', 'settings']) as $tenant) {
            $before = CarbonImmutable::now()->subYears(PracticalSettings::of($tenant)['photo_years']);
            $old = PracticalPhoto::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)
                ->where(fn ($q) => $q->where('created_at', '<', $before)->orWhere(fn ($q) => $q->where('created_at', '<', now()->subDay())->whereDoesntHave('records')))
                ->get(['id', 'path']);
            foreach ($old as $p) {
                Storage::disk('local')->delete($p->path);
                PracticalPhoto::query()->withoutGlobalScopes()->whereKey($p->id)->delete();
                $n++;
            }
            foreach (PracticalReply::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNotNull('photo_path')->where('created_at', '<', $before)->get(['id', 'photo_path']) as $r) {
                Storage::disk('local')->delete((string) $r->photo_path);
                PracticalReply::query()->withoutGlobalScopes()->whereKey($r->id)->update(['photo_path' => null, 'photo_sha256' => null]);
                $n++;
            }
        }

        return $n;
    }
}
