<?php

declare(strict_types=1);

namespace App\Avatar;

use App\Audit\AuditLogger;
use App\Jobs\MakeTrialVideo;
use App\Learning\ContentAssets;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\ContentAsset;
use App\Models\PresenterTrial;
use App\Models\User;
use App\Platform\PlatformSettings;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sprint A3 "Presenter trial": the same lesson intros made at HeyGen and at Synthesia, side by side, so the prospect
 * picks the service by watching rather than by price lists. The reviewer's link is blind (A and B in random order per
 * topic), needs no account, and expires. A side can also be an MP4 made in the service's own web editor, for a service
 * whose plan has no API access (Synthesia's API needs Pro).
 */
final class PresenterTrials
{
    public const SETTING_LINK = 'avatar.trial_link';

    public const LINK_DAYS = 14;

    public const MAX_TOPICS = 5;

    public function __construct(
        private readonly AvatarVideos $videos,
        private readonly ContentAssets $assets,
        private readonly PlatformSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<array<string, mixed>> every trial, newest first, with both sides (HQ view, not blind) */
    public function all(): array
    {
        return $this->trials()->map(fn (PresenterTrial $t) => [
            'id' => $t->id, 'title' => $t->title, 'script' => $t->script, 'presenter' => $t->presenter,
            'sides' => collect(AvatarVideos::PROVIDERS)->mapWithKeys(fn ($p) => [$p => $this->side($t, $p)])->all(),
            'choice' => $t->choice, 'comment' => $t->comment, 'chosen_at' => $t->chosen_at?->toIso8601String(),
        ])->values()->all();
    }

    /** @return array{heygen: int, synthesia: int} how many topics the reviewer gave each service */
    public function tally(): array
    {
        $counts = PresenterTrial::query()->whereNotNull('choice')->selectRaw('choice, count(*) as n')->groupBy('choice')->pluck('n', 'choice');

        return ['heygen' => (int) ($counts['heygen'] ?? 0), 'synthesia' => (int) ($counts['synthesia'] ?? 0)];
    }

    /**
     * Lesson intros already written (the avatar blocks of a programme's lessons), to try without typing a script.
     *
     * @return list<array{title: string, script: string, presenter: string}>
     */
    public function suggestions(string $programme): array
    {
        $out = [];
        $lessons = Activity::query()->where('kind', 'lesson')->where('status', '!=', 'retired')
            ->whereHas('version.programme', fn ($q) => $q->where('code', $programme))
            ->orderBy('position')->limit(200)->get();
        foreach ($lessons as $a) {
            foreach (LessonStudio::draftOf($a)['blocks'] as $b) {
                $script = trim((string) ($b['script'] ?? ''));
                if (($b['type'] ?? '') === 'avatar' && $script !== '') {
                    $out[$script] = ['title' => $a->title, 'script' => Str::limit($script, 900, ''), 'presenter' => (string) ($b['presenter'] ?? 'thandi')];
                    break;
                }
            }
            if (count($out) >= 8) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * Start the trial videos: each topic at every service that is set up. A service without an API key waits for an
     * uploaded MP4 instead.
     *
     * @param  list<array{title: string, script: string}>  $topics
     * @return list<PresenterTrial>
     */
    public function start(array $topics, string $presenter, User $actor): array
    {
        $ready = array_values(array_filter(AvatarVideos::PROVIDERS, fn ($p) => $this->videos->configuredFor($p)));
        if ($ready === []) {
            throw ValidationException::withMessages(['topics' => 'Add the HeyGen or Synthesia key in HQ Settings → Presenter videos first.']);
        }
        $made = [];
        foreach ($topics as $topic) {
            $sides = [];
            foreach (AvatarVideos::PROVIDERS as $p) {
                $sides[$p] = ['status' => in_array($p, $ready, true) ? 'making' : 'upload'];
            }
            $trial = PresenterTrial::query()->create([
                'title' => $topic['title'], 'script' => $topic['script'], 'presenter' => $presenter, 'sides' => $sides,
                'a_is' => random_int(0, 1) === 1 ? 'heygen' : 'synthesia', 'created_by' => $actor->id,
            ]);
            foreach ($ready as $p) {
                MakeTrialVideo::dispatch($trial->id, $p, $actor->id);
            }
            $made[] = $trial;
        }
        $this->audit->record('avatar.trial_started', null, null, ['topics' => count($made), 'services' => $ready], $actor);

        return $made;
    }

    /** A side made by hand in the service's web editor. */
    public function upload(PresenterTrial $trial, string $provider, UploadedFile $file, User $actor): void
    {
        $asset = $this->assets->store($file, 'video', $actor);
        $this->setSide($trial, $provider, ['status' => 'ready', 'asset_id' => $asset->id, 'uploaded' => true]);
        $this->audit->record('avatar.trial_uploaded', $trial, null, ['service' => $provider], $actor);
    }

    /** @param  array<string, mixed>  $side */
    public function setSide(PresenterTrial $trial, string $provider, array $side): void
    {
        DB::transaction(function () use ($trial, $provider, $side): void {
            $fresh = PresenterTrial::query()->lockForUpdate()->findOrFail($trial->id);
            $fresh->sides = [$provider => $side] + $fresh->sides;
            $fresh->save();
        });
    }

    public function remove(PresenterTrial $trial, User $actor): void
    {
        $trial->delete();
        $this->audit->record('avatar.trial_removed', null, null, ['title' => $trial->title], $actor);
    }

    /** A new reviewer link; any earlier link stops working. Only its hash is kept. */
    public function newLink(User $actor): string
    {
        $token = Str::random(40);
        $this->settings->put(self::SETTING_LINK, json_encode(['hash' => hash('sha256', $token), 'expires' => now()->addDays(self::LINK_DAYS)->toIso8601String()], JSON_THROW_ON_ERROR), $actor);

        return $token;
    }

    public function linkExpires(): ?string
    {
        $link = $this->link();

        return $link === null ? null : $link['expires'];
    }

    public function validToken(string $token): bool
    {
        $link = $this->link();

        return $link !== null && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 && hash_equals($link['hash'], hash('sha256', $token)) && now()->lt($link['expires']);
    }

    /** @return list<array<string, mixed>> the reviewer's blind view: "a" and "b", never the service names */
    public function blind(): array
    {
        return $this->trials()->map(function (PresenterTrial $t) {
            $b = $t->a_is === 'heygen' ? 'synthesia' : 'heygen';
            $url = fn (string $p) => ($this->side($t, $p)['status'] === 'ready') ? $this->side($t, $p)['url'] : null;

            return [
                'id' => $t->id, 'title' => $t->title, 'a' => $url($t->a_is), 'b' => $url($b),
                'choice' => $t->choice === null ? null : ($t->choice === $t->a_is ? 'a' : 'b'), 'comment' => $t->comment,
            ];
        })->values()->all();
    }

    /** The reviewer picks "a" or "b" for one topic. */
    public function choose(PresenterTrial $trial, string $letter, ?string $comment): void
    {
        $chosen = $letter === 'a' ? $trial->a_is : ($trial->a_is === 'heygen' ? 'synthesia' : 'heygen');
        $trial->forceFill(['choice' => $chosen, 'comment' => $comment, 'chosen_at' => now()])->save();
        // The reviewer has no account or provider: record it as HQ's own (platform) audit entry.
        app(TenantContext::class)->runAs(null, fn () => $this->audit->record('avatar.trial_chosen', $trial, null, ['service' => $chosen]), platform: true);
    }

    /** @return Collection<int, PresenterTrial> */
    private function trials(): Collection
    {
        return PresenterTrial::query()->latest()->limit(30)->get();
    }

    /** @return array{status: string, url: string|null, uploaded: bool} */
    private function side(PresenterTrial $t, string $provider): array
    {
        $s = $t->sides[$provider] ?? ['status' => 'upload'];
        $asset = isset($s['asset_id']) ? ContentAsset::query()->find($s['asset_id']) : null;

        return ['status' => (string) $s['status'], 'url' => $asset?->url(), 'uploaded' => (bool) ($s['uploaded'] ?? false)];
    }

    /** @return array{hash: string, expires: string}|null */
    private function link(): ?array
    {
        $raw = $this->settings->get(self::SETTING_LINK);
        $link = $raw === null ? null : json_decode($raw, true);

        return is_array($link) && is_string($link['hash'] ?? null) && is_string($link['expires'] ?? null) ? ['hash' => $link['hash'], 'expires' => $link['expires']] : null;
    }
}
