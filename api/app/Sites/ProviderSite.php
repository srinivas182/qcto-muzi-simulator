<?php

declare(strict_types=1);

namespace App\Sites;

use App\Audit\AuditLogger;
use App\Branding\BrandingService;
use App\Learning\SimulatorGallery;
use App\Models\Activity;
use App\Models\Centre;
use App\Models\DailyStat;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A provider's public website (Sprint 10). The provider edits a draft and publishes it; visitors only ever see the
 * published copy. Programme facts (outcomes, jobs, simulators) come from the platform, so the site never goes stale.
 */
final class ProviderSite
{
    public const LAYOUTS = ['bold', 'clean', 'warm', 'jacaranda', 'editorial', 'vivid', 'corporate', 'night'];

    /** WT-1: the photo-led website designs (Srini, 21 Dec 2026). The older three stay for academies that chose them. */
    public const THEMES = ['jacaranda', 'editorial', 'vivid', 'corporate', 'night'];

    /** WT-1: a default photo for each kind of programme, until the academy uploads its own (Pexels licence, see CREDITS.md). */
    private const PHOTOS = [
        'repair' => 'phone-repair-bench', 'drone' => 'technician-at-bench', 'robot' => 'technician-at-bench', 'cyber' => 'developer-at-desk',
        'javascript' => 'learner-at-laptop', 'python' => 'facilitator-helping-learner', 'development' => 'learner-at-laptop', 'data' => 'facilitator-at-laptop',
        'preneur' => 'business-women', 'outsourcing' => 'team-meeting-tablet', 'computing' => 'facilitator-at-whiteboard', 'support' => 'learners-in-library',
    ];

    /** WT-3: the home page sections of the photo-led designs an academy can reorder or hide (the hero always leads). */
    public const SECTIONS = ['doors', 'results', 'programmes', 'openings', 'why', 'employers', 'funding', 'graduates', 'path', 'questions'];

    /** WT-3: the photos an academy can replace on its website (each falls back to a default picture). */
    public const PHOTO_SLOTS = ['door_learners', 'door_employers', 'why', 'employers', 'graduates', 'about'];

    public const MAX_POINTS = 6;

    public const MAX_PROGRAMMES = 13;

    public const MAX_FAQS = 10;

    public const MAX_WHY = 4;

    public const IMAGE_KB = 300;

    public const HEARD = ['friend', 'social', 'whatsapp', 'search', 'school', 'employer', 'taster', 'other'];

    public const GRADES = ['below_10', 'grade_10', 'grade_11', 'grade_12', 'certificate', 'diploma', 'degree'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly BrandingService $branding,
        private readonly SimulatorGallery $gallery,
    ) {}

    /** @return array<string, mixed> */
    public function defaults(Tenant $tenant): array
    {
        return [
            'enabled' => true,
            // WT-1: a new academy starts on the Jacaranda design, written as the academy (not as the software).
            'layout' => 'jacaranda',
            'hero' => ['headline' => 'We train the people businesses hire.', 'subline' => "{$tenant->name}: accredited occupational programmes with workplace experience built in, for learners and for employers.", 'image_url' => null],
            'why' => [
                ['title' => 'Online lessons in your language', 'text' => 'Short lessons on your phone, in English, isiZulu, isiXhosa or Afrikaans.'],
                ['title' => 'Workplace simulators', 'text' => 'Practise every real task until it is easy, before you do it for real.'],
                ['title' => 'Quizzes and live progress', 'text' => 'You and your facilitator see exactly where you are, every week.'],
                ['title' => 'A coach, day and night', 'text' => 'Stuck late at night? Ask and get an answer in plain words.'],
            ],
            // WT-1: facts only the academy knows; each one stays hidden until it is filled in (never invented).
            'trust' => ['accreditation' => '', 'setas' => '', 'bbbee' => ''],
            // WT-3: empty means the design's own starter words (in the visitor's language) and its default photos.
            'sections' => [], 'photos' => [], 'employers' => ['headline' => '', 'text' => '', 'points' => []], 'about' => ['headline' => '', 'text' => ''],
            'programmes' => array_map(fn (string $code) => ['code' => $code, 'pitch' => '', 'cost' => '', 'intake' => '', 'requirements' => ''], $this->offered()),
            'faqs' => [
                ['q' => 'Do I need my own computer?', 'a' => 'No. The lessons and simulators work on a smartphone. Our centre has computers too.'],
                ['q' => 'Is the programme accredited?', 'a' => 'Yes. The programmes follow the QCTO occupational curriculum and lead to the external assessment.'],
            ],
            // 20 Dec 2026: the academy's own contact details from sign-up, so the starter site is usable at once.
            'contact' => ['phone' => (string) ($tenant->contact_phone ?? ''), 'email' => (string) ($tenant->contact_email ?? ''), 'whatsapp' => '',
                'address' => implode(', ', array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', array_intersect_key($tenant->address ?? [], array_flip(['line1', 'line2', 'city', 'province', 'postal_code']))))), 'hours' => ''],
            'show_stats' => true,
            'show_simulators' => true,
            'taster' => ['enabled' => true, 'code' => null, 'per' => []],
        ];
    }

    /**
     * The draft the builder edits, with the published state.
     *
     * @return array<string, mixed>
     */
    public function editor(Tenant $tenant): array
    {
        return [
            'draft' => $tenant->site_draft ?? $tenant->site ?? $this->defaults($tenant),
            'published' => $tenant->site !== null,
            'published_at' => $tenant->site_published_at?->toIso8601String(),
            'changed' => $tenant->site_draft !== null && $tenant->site_draft !== $tenant->site,
            'offered' => Programme::query()->whereIn('code', $this->offered())->orderBy('position')->get(['code', 'title'])->toArray(),
            'centres' => Centre::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'tasters' => $this->tasterChoices(),
        ];
    }

    /**
     * W6.2: simulators a visitor may try without signing up (the provider's programmes, shortest first).
     *
     * @return list<array{code: string, title: string, programme: string, programme_code: string, minutes: int, three_d: bool}>
     */
    public function tasterChoices(): array
    {
        $out = [];
        $offered = $this->offered();
        foreach ($this->gallery->index() as $p) {
            if (! in_array($p['code'], $offered, true)) {
                continue;
            }
            foreach ($p['simulators'] as $sim) {
                $out[] = ['code' => (string) $sim['code'], 'title' => (string) $sim['title'], 'programme' => (string) $p['title'], 'programme_code' => (string) $p['code'], 'minutes' => (int) $sim['minutes'],
                    'three_d' => ($sim['kit'] ?? null) === 'bench'];
            }
        }
        // 14 Dec 2026: where the academy has not picked one, a visitor's first try is a 3D workbench job (shortest first).
        usort($out, fn ($a, $b) => [$a['three_d'] ? 0 : 1, $a['minutes'], $a['code']] <=> [$b['three_d'] ? 0 : 1, $b['minutes'], $b['code']]);

        return $out;
    }

    /**
     * The simulator visitors can try on the published site (W6.2), or null when the taster is off.
     */
    public function taster(Tenant $tenant, ?string $programme = null): ?Activity
    {
        $code = $this->tasterCode($tenant->site, $programme);
        if ($code === null) {
            return null;
        }
        $versions = ProgrammeVersion::query()->where('status', 'published')->pluck('id');

        return Activity::query()->where('code', $code)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)->whereIn('programme_version_id', $versions)->first();
    }

    /**
     * W8: which simulator a visitor tries, for the whole site (null) or for one programme (its code). A programme
     * uses the academy's pick for it, else the site-wide pick when that is one of its simulators, else its shortest.
     * Null when the site or the taster is off, or the programme has no simulator yet.
     *
     * @param  array<string, mixed>|null  $site
     */
    public function tasterCode(?array $site, ?string $programme): ?string
    {
        if (! is_array($site) || ! ($site['enabled'] ?? true) || ! ($site['taster']['enabled'] ?? true)) {
            return null;
        }
        $choices = $this->tasterChoices();
        if ($programme !== null) {
            $choices = array_values(array_filter($choices, fn ($c) => $c['programme_code'] === $programme));
        }
        $codes = array_column($choices, 'code');
        foreach ([$programme === null ? null : ($site['taster']['per'][$programme] ?? null), $site['taster']['code'] ?? null] as $pick) {
            if (is_string($pick) && in_array($pick, $codes, true)) {
                return $pick;
            }
        }

        return $codes[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function saveDraft(Tenant $tenant, array $input, User $actor): array
    {
        $tenant->site_draft = $this->clean($input);
        $tenant->save();

        return $this->editor($tenant);
    }

    /** @return array<string, mixed> */
    public function publish(Tenant $tenant, User $actor): array
    {
        $tenant->site = $tenant->site_draft ?? $tenant->site ?? $this->defaults($tenant);
        $tenant->site_draft = null;
        $tenant->site_published_at = now();
        $tenant->save();
        $this->audit->record('site.published', $tenant, null, ['enabled' => (bool) ($tenant->site['enabled'] ?? true), 'layout' => $tenant->site['layout'] ?? 'bold'], $actor);

        return $this->editor($tenant);
    }

    /**
     * Srini, 20 Dec 2026: a new academy's address opens its own website, not the sign-in page. The starter site is
     * published when the academy is created (and for academies that never touched their website); they edit it later.
     * Returns true when it published one.
     */
    public function publishStarter(Tenant $tenant): bool
    {
        if ($tenant->site !== null || $tenant->site_draft !== null || $tenant->site_published_at !== null) {
            return false; // the academy has its own website, or chose to keep it off
        }
        $tenant->site = $this->defaults($tenant);
        $tenant->site_published_at = now();
        $tenant->save();
        app(TenantContext::class)->runAs($tenant, fn () => $this->audit->record('site.published_starter', $tenant, null, ['layout' => 'bold']));

        return true;
    }

    public function image(Tenant $tenant, UploadedFile $file): string
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['file' => 'Use a JPG, PNG or WebP picture.']);
        }
        if ($file->getSize() > self::IMAGE_KB * 1024) {
            throw ValidationException::withMessages(['file' => 'Keep the picture under '.self::IMAGE_KB.' KB so the site opens fast on phones.']);
        }
        $sha = (string) hash_file('sha256', (string) $file->getRealPath());
        $path = "sites/{$tenant->id}/".substr($sha, 0, 24).'.'.($file->guessExtension() ?? 'jpg');
        $disk = Storage::disk((string) config('content.disk'));
        $disk->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'public']);

        return '/storage/'.$path;
    }

    /**
     * The published site, ready for the public pages; null when it is off or was never published.
     *
     * @return array<string, mixed>|null
     */
    public function live(Tenant $tenant, bool $draft = false): ?array
    {
        $site = $draft ? ($tenant->site_draft ?? $tenant->site ?? $this->defaults($tenant)) : $tenant->site;
        if (! is_array($site) || (! $draft && ! ($site['enabled'] ?? true))) {
            return null;
        }
        $offered = $this->offered();
        $shown = array_values(array_filter((array) ($site['programmes'] ?? []), fn ($p) => is_array($p) && in_array($p['code'] ?? '', $offered, true)));
        // Srini, 21 Dec 2026: an academy whose site was made before its seats (a free trial started later, a programme
        // bought later) showed "0 programmes" and an empty Apply list. Every programme it holds seats in is on its site,
        // after the ones it has written up.
        foreach ($offered as $code) {
            in_array($code, array_column($shown, 'code'), true) || $shown[] = ['code' => $code, 'pitch' => '', 'cost' => '', 'intake' => '', 'requirements' => ''];
        }
        $list = $this->listFor($shown, (bool) ($site['show_stats'] ?? true));

        $taster = $draft ? null : $this->taster($tenant);
        // W8: every programme with a simulator gets its own guided taster.
        foreach ($list as $i => $p) {
            $list[$i]['try'] = $p['simulators'] !== [] && ($draft ? (bool) ($site['taster']['enabled'] ?? true) : $this->tasterCode($site, $p['code']) !== null);
        }

        return $site + ['list' => $list, 'try' => $draft ? (bool) ($site['taster']['enabled'] ?? true) : $taster !== null, 'brand' => $this->branding->present($tenant), 'stats' => ($site['show_stats'] ?? true) ? $this->stats() : null,
            'centres' => Centre::query()->orderBy('name')->get(['id', 'name'])->toArray(), 'centre_pages' => CentrePages::listed()]; // WT-4: centres with their own page
    }

    /**
     * The programme rows a site shows: facts from the platform (title, summary, occupations, simulators, photo) on top of
     * what the academy wrote. $counts adds real learner numbers (needs a tenant).
     *
     * @param  list<array<string, mixed>>  $shown
     * @return list<array<string, mixed>>
     */
    private function listFor(array $shown, bool $counts): array
    {
        $codes = array_column($shown, 'code');
        $programmes = Programme::query()->whereIn('code', $codes)->get()->keyBy('code');
        $versions = ProgrammeVersion::query()->where('status', 'published')->whereIn('programme_id', $programmes->pluck('id'))->get()->keyBy('programme_id');
        $sims = collect($this->gallery->index())->keyBy('code');
        // WT-1: real learner numbers per programme for the results chart (never sample figures).
        $learners = $counts ? Enrolment::query()->whereIn('status', ['enrolled', 'active', 'completed'])->whereIn('programme_id', $programmes->pluck('id'))
            ->selectRaw('programme_id, count(*) as n')->groupBy('programme_id')->pluck('n', 'programme_id') : collect();
        $list = [];
        foreach ($shown as $p) {
            $prog = $programmes->get($p['code']);
            if ($prog === null) {
                continue;
            }
            $v = $versions->get($prog->id);
            $list[] = $p + [
                'title' => $prog->title,
                'slug' => Str::slug($prog->title),
                'summary' => $v->summary ?? '',
                'purpose' => $v->purpose ?? '',
                'occupations' => $v->occupations ?? [],
                'simulators' => array_slice(array_map(fn ($s) => ['code' => $s['code'], 'title' => $s['title'], 'summary' => $s['summary'], 'minutes' => $s['minutes'],
                    // The site names three kinds of task: coding, Git, log and business desks are computer tasks.
                    'kit' => in_array($s['kit'], ['bench', 'desk', 'talk'], true) ? $s['kit'] : 'desk'], (array) ($sims->get($p['code'])['simulators'] ?? [])), 0, 6),
                'sim_count' => count((array) ($sims->get($p['code'])['simulators'] ?? [])),
                'photo' => self::photo($p['code']),
                'learners' => (int) ($learners->get($prog->id) ?? 0),
            ];
        }

        return $list;
    }

    /**
     * WT-2: the website a new academy will get, before it exists: the chosen design, its name, colours and programmes,
     * with the starter text. Nothing is saved and no tenant is touched.
     *
     * @param  list<string>  $codes
     * @return array{tenant: Tenant, site: array<string, mixed>}
     */
    public function preview(string $name, string $layout, array $codes, string $primary, string $accent): array
    {
        $tenant = new Tenant(['name' => $name, 'slug' => Str::slug($name) ?: 'academy']);
        $layout = in_array($layout, self::THEMES, true) ? $layout : 'jacaranda';
        $codes = Programme::query()->whereIn('code', $codes)->where('status', 'active')->orderBy('position')->limit(self::MAX_PROGRAMMES)->pluck('code')->all();
        $shown = array_map(fn (string $code) => ['code' => $code, 'pitch' => '', 'cost' => '', 'intake' => '', 'requirements' => ''], $codes);
        $site = ['layout' => $layout, 'programmes' => $shown] + $this->defaults($tenant);
        $list = array_map(fn (array $p) => $p + ['try' => false], $this->listFor($shown, false));

        return ['tenant' => $tenant, 'site' => $site + ['list' => $list, 'try' => false, 'stats' => null, 'centres' => [],
            'brand' => ['display_name' => $name, 'logo_url' => null, 'primary' => $primary, 'accent' => $accent, 'nav' => $primary, 'default_locale' => 'en']]];
    }

    /** WT-1: the default photo for a programme (by the words in its code). */
    public static function photo(string $code): string
    {
        foreach (self::PHOTOS as $word => $file) {
            if (str_contains($code, $word)) {
                return "/site-defaults/photos/{$file}.jpg";
            }
        }

        return '/site-defaults/photos/learners-with-facilitator.jpg';
    }

    /**
     * Honest numbers from real activity; a number that is still zero is left out.
     *
     * @return array{learners: int, runs: int, attendance: int|null}
     */
    public function stats(): array
    {
        $recent = DailyStat::query()->where('day', '>=', now()->subDays(30)->toDateString());
        $marks = (int) (clone $recent)->sum('marks');

        return [
            'learners' => Learner::query()->count(),
            'runs' => (int) DailyStat::query()->sum('runs'),
            'attendance' => $marks > 0 ? (int) round(100 * (int) $recent->sum('check_ins') / $marks) : null,
        ];
    }

    /**
     * Programmes the provider holds seats for (any current licence).
     *
     * @return list<string>
     */
    public function offered(): array
    {
        $ids = LicencePool::query()->whereIn('status', [LicencePool::ACTIVE, LicencePool::PENDING])->pluck('programme_id')->unique();

        // A paused programme leaves the academy's website (its classes carry on).
        return Programme::query()->whereIn('id', $ids)->where('status', 'active')->orderBy('position')->pluck('code')->all();
    }

    /**
     * Keep only known fields, trimmed and size-limited; text is escaped when shown, never trusted as HTML.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    private function clean(array $in): array
    {
        $s = fn (mixed $v, int $max): string => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);
        $layout = in_array($in['layout'] ?? null, self::LAYOUTS, true) ? $in['layout'] : 'bold';
        $hero = (array) ($in['hero'] ?? []);
        $image = $s($hero['image_url'] ?? '', 300);
        if ($image !== '' && preg_match('#^/storage/sites/[0-9a-f-]{36}/[0-9a-f]{24}\.(jpg|jpeg|png|webp)$#', $image) !== 1) {
            throw ValidationException::withMessages(['hero.image_url' => 'Upload the picture here first.']);
        }
        $headline = $s($hero['headline'] ?? '', 90);
        if ($headline === '') {
            throw ValidationException::withMessages(['hero.headline' => 'The headline is required.']);
        }
        $offered = $this->offered();
        $programmes = [];
        foreach (array_slice((array) ($in['programmes'] ?? []), 0, self::MAX_PROGRAMMES) as $p) {
            $p = (array) $p;
            $code = $s($p['code'] ?? '', 20);
            if (in_array($code, $offered, true) && ! in_array($code, array_column($programmes, 'code'), true)) {
                $programmes[] = ['code' => $code, 'pitch' => $s($p['pitch'] ?? '', 240), 'cost' => $s($p['cost'] ?? '', 60), 'intake' => $s($p['intake'] ?? '', 60), 'requirements' => $s($p['requirements'] ?? '', 200)];
            }
        }
        $pairs = function (mixed $rows, string $a, string $b, int $n, int $ma, int $mb) use ($s): array {
            $out = [];
            foreach (array_slice((array) $rows, 0, $n) as $r) {
                $r = (array) $r;
                if ($s($r[$a] ?? '', $ma) !== '') {
                    $out[] = [$a => $s($r[$a], $ma), $b => $s($r[$b] ?? '', $mb)];
                }
            }

            return $out;
        };
        $c = (array) ($in['contact'] ?? []);
        $email = $s($c['email'] ?? '', 190);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['contact.email' => 'Enter a valid email address.']);
        }
        $digits = fn (mixed $v): string => mb_substr(preg_replace('/[^0-9+ ]/', '', is_scalar($v) ? (string) $v : '') ?? '', 0, 20);

        $trust = (array) ($in['trust'] ?? []);
        $photo = function (mixed $url, string $field): ?string {
            $url = is_string($url) ? trim($url) : '';
            if ($url === '') {
                return null;
            }
            if (preg_match('#^/storage/sites/[0-9a-f-]{36}/[0-9a-f]{24}\.(jpg|jpeg|png|webp)$#', $url) !== 1) {
                throw ValidationException::withMessages([$field => 'Upload the picture here first.']);
            }

            return $url;
        };
        $sections = [];
        foreach ((array) ($in['sections'] ?? []) as $row) {
            $key = is_array($row) ? ($row['key'] ?? null) : null;
            if (in_array($key, self::SECTIONS, true) && ! in_array($key, array_column($sections, 'key'), true)) {
                $sections[] = ['key' => $key, 'on' => (bool) ($row['on'] ?? true)];
            }
        }
        if ($sections !== []) { // a section missing from the list keeps its place at the end, shown
            foreach (self::SECTIONS as $key) {
                in_array($key, array_column($sections, 'key'), true) || $sections[] = ['key' => $key, 'on' => true];
            }
        }
        $photos = [];
        foreach (self::PHOTO_SLOTS as $slot) {
            ($url = $photo($in['photos'][$slot] ?? null, "photos.{$slot}")) !== null && $photos[$slot] = $url;
        }
        $emp = (array) ($in['employers'] ?? []);
        $about = (array) ($in['about'] ?? []);

        return [
            'enabled' => (bool) ($in['enabled'] ?? true),
            'layout' => $layout,
            'trust' => ['accreditation' => $s($trust['accreditation'] ?? '', 60), 'setas' => $s($trust['setas'] ?? '', 120), 'bbbee' => $s($trust['bbbee'] ?? '', 60)],
            'sections' => $sections,
            'photos' => $photos,
            'employers' => ['headline' => $s($emp['headline'] ?? '', 90), 'text' => $s($emp['text'] ?? '', 300),
                'points' => array_values(array_filter(array_map(fn ($p) => $s($p, 120), array_slice((array) ($emp['points'] ?? []), 0, self::MAX_POINTS)), fn ($p) => $p !== ''))],
            'about' => ['headline' => $s($about['headline'] ?? '', 90), 'text' => mb_substr(trim(is_scalar($about['text'] ?? null) ? (string) $about['text'] : ''), 0, 2000)],
            'hero' => ['headline' => $headline, 'subline' => $s($hero['subline'] ?? '', 200), 'image_url' => $image === '' ? null : $image],
            'why' => $pairs($in['why'] ?? [], 'title', 'text', self::MAX_WHY, 60, 200),
            'programmes' => $programmes,
            'faqs' => $pairs($in['faqs'] ?? [], 'q', 'a', self::MAX_FAQS, 160, 600),
            'contact' => ['phone' => $digits($c['phone'] ?? ''), 'email' => $email, 'whatsapp' => $digits($c['whatsapp'] ?? ''), 'address' => $s($c['address'] ?? '', 200), 'hours' => $s($c['hours'] ?? '', 100)],
            'show_stats' => (bool) ($in['show_stats'] ?? true),
            'show_simulators' => (bool) ($in['show_simulators'] ?? true),
            'taster' => ['enabled' => (bool) ($in['taster']['enabled'] ?? true),
                'code' => in_array($in['taster']['code'] ?? null, array_column($this->tasterChoices(), 'code'), true) ? $in['taster']['code'] : null,
                'per' => $this->cleanPer($in['taster']['per'] ?? [])],
        ];
    }

    /**
     * W8: the academy's taster pick per programme, kept only where the simulator belongs to that programme.
     *
     * @return array<string, string>
     */
    private function cleanPer(mixed $per): array
    {
        $out = [];
        if (! is_array($per)) {
            return $out;
        }
        foreach ($this->tasterChoices() as $c) {
            if (($per[$c['programme_code']] ?? null) === $c['code']) {
                $out[$c['programme_code']] = $c['code'];
            }
        }

        return $out;
    }
}
