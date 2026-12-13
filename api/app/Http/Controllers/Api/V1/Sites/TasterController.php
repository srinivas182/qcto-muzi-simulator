<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Learning\LearnContent;
use App\Learning\ScenarioContent;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Programmes\WebsitePreview;
use App\Sites\PreviewSignups;
use App\Sites\ProviderSite;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * W6.2: "Try a simulator" on a provider's website. Anyone may play the chosen simulator in practice mode without
 * signing up; nothing about the visitor is stored. Off when the site or the taster is off.
 * C6a: the page also lists the programme's other jobs by skill family; the ones HQ offers without sign-up play here too.
 */
final class TasterController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly ProviderSite $sites, private readonly WebsitePreview $preview, private readonly PreviewSignups $signups) {}

    public function show(Request $request): JsonResponse
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        // W8: /try/<programme> plays that programme's guided taster; /try plays the site's featured one.
        $slug = $request->query('programme');
        $offered = Programme::query()->whereIn('code', $this->sites->offered())->orderBy('position')->get(['id', 'code', 'title', 'preview', 'pilot_live']);
        $wanted = is_string($slug) && $slug !== '' ? $offered->first(fn (Programme $p) => Str::slug($p->title) === $slug) : null;
        abort_if(is_string($slug) && $slug !== '' && $wanted === null, 404);
        $activity = $this->sites->taster($tenant, $wanted?->code);
        abort_if($activity === null, 404);
        // C6a: another job of this programme that HQ offers without sign-up (validated, practice only, nothing saved).
        $featured = $activity->code;
        // C6b: a free sign-up's key (from this browser or the emailed link) also opens the jobs offered with sign-up.
        $signup = $wanted === null ? null : $this->signups->byKey($request->header('X-Preview-Key'));
        if ($signup !== null && $signup->programme_id !== $wanted->id) {
            $signup = null;
        }
        $sim = $request->query('sim');
        if (is_string($sim) && $sim !== '') {
            abort_if($wanted === null, 404);
            $activity = $this->preview->open($wanted, $sim) ?? ($signup !== null ? $this->signups->playable($signup, $wanted, $sim) : null);
            abort_if($activity === null, 404);
        }
        $locale = LearnContent::locale($request->query('locale'));
        $version = ProgrammeVersion::query()->findOrFail($activity->programme_version_id);
        $programme = Programme::query()->findOrFail($version->programme_id);
        $content = ScenarioContent::localise($activity->content ?? [], $locale);
        $served = $locale === 'en' || isset($activity->content['review'][$locale]['by']) ? $locale : 'en';

        return response()->json(['data' => [
            'academy' => (string) ($tenant->branding['display_name'] ?? $tenant->name),
            'programme' => ['title' => $programme->title, 'slug' => Str::slug($programme->title)],
            // The other programmes a visitor can try next.
            'others' => $offered->filter(fn (Programme $p) => $p->id !== $programme->id && $this->sites->tasterCode($tenant->site, $p->code) !== null)
                ->map(fn (Programme $p) => ['title' => $p->title, 'slug' => Str::slug($p->title)])->values()->all(),
            // C6a: the programme's jobs by skill family, each open (play now), free (with sign-up) or locked.
            'featured' => $featured,
            'catalogue' => $this->preview->catalogue($programme),
            'me' => $signup !== null ? $this->signups->me($signup) : null,
            'scenario' => [
                'id' => $activity->id, 'code' => $activity->code, 'title' => $activity->title, 'summary' => $activity->summary, 'minutes' => $activity->minutes,
                'content_version' => $activity->content_version, 'locale' => $served, 'content' => $content, 'audio' => LearnContent::audio($content, $served),
                'lessons' => [], 'results' => ['practice' => null, 'job' => null], 'roleplay' => false,
            ],
        ]])->header('Cache-Control', $signup !== null ? 'private, no-store' : 'public, max-age=300')->setVary('X-Preview-Key');
    }
}
