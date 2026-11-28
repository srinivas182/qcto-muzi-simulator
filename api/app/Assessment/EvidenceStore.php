<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\MentorLink;
use App\Models\SittingPhoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Evidence storage and retention for one provider (Sprint 5.6). Photo storage is capped per provider, and
 * evidence is deleted on time: logbook photos some years after the learner finishes (the entries stay),
 * camera-check photos after 90 days (CameraChecks), and old mentor links. Run daily by `learning:daily`.
 */
final class EvidenceStore
{
    /** @return array{used_bytes: int, quota_bytes: int} */
    public static function usage(): array
    {
        return ['used_bytes' => (int) LogbookEntry::query()->sum('photo_bytes') + (int) SittingPhoto::query()->sum('bytes'), 'quota_bytes' => (int) config('evidence.quota_mb') * 1024 * 1024];
    }

    /** Refuse an upload that would take the provider over its photo storage. */
    public static function assertRoom(int $bytes, string $field = 'photo'): void
    {
        $u = self::usage();
        if ($u['quota_bytes'] < $u['used_bytes'] + $bytes) {
            throw ValidationException::withMessages([$field => 'Your training provider’s photo storage is full. Ask them to contact support.']);
        }
    }

    /** @return array{logbook_photos: int, mentor_links: int} what was deleted */
    public function purge(string $tenantId): array
    {
        $years = max(1, (int) config('evidence.logbook_photo_years'));
        $ended = Enrolment::query()->whereNotNull('ended_at')->where('ended_at', '<', now()->subYears($years))->pluck('id');
        $photos = 0;
        LogbookEntry::query()->whereIn('enrolment_id', $ended)->whereNotNull('photo_path')->chunkById(200, function ($entries) use (&$photos): void {
            foreach ($entries as $x) {
                Storage::disk('local')->delete((string) $x->photo_path);
                $x->update(['photo_path' => null, 'photo_bytes' => null]);
                $photos++;
            }
        });
        $links = MentorLink::query()->where(fn ($q) => $q->whereNotNull('revoked_at')->orWhere('expires_at', '<', now()))
            ->where('updated_at', '<', now()->subDays((int) config('evidence.mentor_link_days')))->delete();

        // Background PoE exports are kept a day.
        foreach (Storage::disk('local')->allFiles("exports/{$tenantId}") as $file) {
            if (Storage::disk('local')->lastModified($file) < now()->subHours(PortfolioExport::EXPORTS_HOURS)->getTimestamp()) {
                Storage::disk('local')->delete($file);
            }
        }

        return ['logbook_photos' => $photos, 'mentor_links' => (int) $links];
    }
}
