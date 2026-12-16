<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Programme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * 16 Dec 2026 (Srini: "imported, still v3"): a module pack is imported by the background worker, not inside the web
 * request (a 259 MB pack takes longer than the web limit, and the page lost the error). This keeps the state HQ sees:
 * queued → reading → done (with the report) or failed (with the reason), kept for a day.
 */
final class PackImports
{
    public const STALL_MINUTES = 45;

    public const DIR = 'pack-imports';

    /** @return array<string, mixed>|null */
    public function state(Programme $programme): ?array
    {
        /** @var array<string, mixed>|null $s */
        $s = Cache::get(self::key($programme->id));
        if (is_array($s) && in_array($s['status'] ?? null, ['queued', 'reading'], true) && now()->diffInMinutes((string) $s['at']) >= self::STALL_MINUTES) {
            $s = ['status' => 'failed', 'message' => 'The import stopped before it finished. Upload the pack again.', 'at' => now()->toIso8601String()] + $s;
            $this->put($programme->id, $s);
        }

        return $s;
    }

    public function running(Programme $programme): bool
    {
        return in_array($this->state($programme)['status'] ?? null, ['queued', 'reading'], true);
    }

    /** @param array<string, mixed> $state */
    public function put(string $programmeId, array $state): void
    {
        Cache::put(self::key($programmeId), ['at' => now()->toIso8601String()] + $state, now()->addDay());
    }

    public static function key(string $programmeId): string
    {
        return "module-pack-import:{$programmeId}";
    }

    public static function forget(string $path): void
    {
        Storage::disk('local')->delete($path);
    }
}
