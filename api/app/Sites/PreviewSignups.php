<?php

declare(strict_types=1);

namespace App\Sites;

use App\Models\Activity;
use App\Models\PreviewRun;
use App\Models\PreviewSignup;
use App\Models\Programme;
use App\Models\Tenant;
use App\Notifications\PreviewLink;
use App\Programmes\WebsitePreview;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Sprint C6b: a visitor signs up free on an academy's Try page (first name, email, consent) to play the jobs HQ offers
 * with sign-up and keep their best results. Each sign-up is a lead for the academy.
 *
 * The visitor's key is derived from the sign-up and the app key, never stored: the database keeps only its hash.
 * The same key opens the progress from the emailed link on any device. An address that already signed up for the
 * programme gets the link by email, never a key in the page, so nobody sees another person's progress by typing
 * their address.
 */
final class PreviewSignups
{
    public const CONSENT_VERSION = '2026-12';

    public function __construct(private readonly WebsitePreview $preview) {}

    /**
     * @return array{key: string|null, signup: PreviewSignup}
     */
    public function signUp(Tenant $tenant, Programme $programme, string $name, string $email, string $locale): array
    {
        $email = Str::lower(trim($email));
        $existing = PreviewSignup::query()->where('programme_id', $programme->id)->where('email', $email)->first();
        if ($existing !== null) {
            $this->sendLink($tenant, $existing);

            return ['key' => null, 'signup' => $existing];
        }
        $signup = new PreviewSignup(['programme_id' => $programme->id, 'name' => trim($name), 'email' => $email, 'locale' => $locale,
            'consent_version' => self::CONSENT_VERSION, 'key_hash' => Str::random(64), 'last_seen_at' => now()]);
        $signup->id = (string) Str::uuid();
        $key = $this->keyFor($signup);
        $signup->key_hash = hash('sha256', $key);
        $signup->save();
        $this->sendLink($tenant, $signup);

        return ['key' => $key, 'signup' => $signup];
    }

    /** The sign-up a key belongs to (in this academy, by row-level security), and a note that the visitor was here. */
    public function byKey(?string $key): ?PreviewSignup
    {
        if (! is_string($key) || preg_match('/^[a-f0-9]{64}$/', $key) !== 1) {
            return null;
        }
        $signup = PreviewSignup::query()->where('key_hash', hash('sha256', $key))->first();
        if ($signup !== null && $signup->last_seen_at->lt(now()->subHour())) {
            $signup->forceFill(['last_seen_at' => now()])->save();
        }

        return $signup;
    }

    /** The visitor opened the emailed link: the address is theirs. */
    public function confirm(PreviewSignup $signup): void
    {
        if ($signup->confirmed_at === null) {
            $signup->forceFill(['confirmed_at' => now(), 'last_seen_at' => now()])->save();
        }
    }

    /** A job the sign-up may play: one HQ offers free or open, still validated, in their programme. */
    public function playable(PreviewSignup $signup, Programme $programme, string $code): ?Activity
    {
        return $signup->programme_id === $programme->id ? $this->preview->playable($programme, $code, [WebsitePreview::OPEN, WebsitePreview::FREE]) : null;
    }

    /** Keeps the best result of each job, and how often it was played. */
    public function record(PreviewSignup $signup, string $code, int $score, int $stars): void
    {
        $run = PreviewRun::query()->firstOrNew(['signup_id' => $signup->id, 'activity_code' => $code]);
        $run->fill($run->exists
            ? ['best_score' => max($run->best_score, $score), 'stars' => max($run->stars, $stars), 'plays' => $run->plays + 1]
            : ['best_score' => $score, 'stars' => $stars, 'plays' => 1])->save();
        $signup->forceFill(['last_seen_at' => now()])->save();
    }

    /** @return array{name: string, confirmed: bool, runs: array<string, array{score: int, stars: int, plays: int}>} */
    public function me(PreviewSignup $signup): array
    {
        $runs = [];
        foreach ($signup->runs()->get() as $r) {
            $runs[$r->activity_code] = ['score' => $r->best_score, 'stars' => $r->stars, 'plays' => $r->plays];
        }

        return ['name' => $signup->name, 'confirmed' => $signup->confirmed_at !== null, 'runs' => $runs];
    }

    /**
     * The academy's free sign-ups, newest visit first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return PreviewSignup::query()->with(['programme:id,code,title', 'runs'])->orderByDesc('last_seen_at')->limit(500)->get()
            ->map(fn (PreviewSignup $s) => [
                'id' => $s->id, 'name' => $s->name, 'email' => $s->email, 'confirmed' => $s->confirmed_at !== null,
                'programme' => ['code' => $s->programme->code, 'title' => $s->programme->title, 'slug' => Str::slug($s->programme->title)],
                'jobs' => $s->runs->count(), 'best' => $s->runs->max('best_score'),
                'signed_up_at' => $s->created_at->toIso8601String(), 'last_seen_at' => $s->last_seen_at->toIso8601String(),
            ])->values()->all();
    }

    /** POPIA: sign-ups are deleted 12 months after the last visit (run with the applications purge, for every academy). */
    public function purge(): int
    {
        return PreviewSignup::query()->where('last_seen_at', '<', now()->subMonths(12))->delete();
    }

    private function keyFor(PreviewSignup $signup): string
    {
        return hash_hmac('sha256', 'preview-signup|'.$signup->id, (string) config('app.key'));
    }

    private function sendLink(Tenant $tenant, PreviewSignup $signup): void
    {
        $programme = $signup->programme()->firstOrFail();
        $url = 'https://'.DomainService::primaryHost($tenant).'/try/'.Str::slug($programme->title).'?key='.$this->keyFor($signup);
        Notification::route('mail', $signup->email)->notify(new PreviewLink((string) ($tenant->branding['display_name'] ?? $tenant->name), $signup->name, $programme->title, $url, $signup->locale));
    }
}
