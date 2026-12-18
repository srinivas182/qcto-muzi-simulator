<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\QualificationRef;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * U7-0 (18 Dec 2026): the route a programme follows to certification, set once by HQ and inherited by every training
 * provider and centre.
 *
 * - **QCTO:** Occupational Certificates (Muzi: "programmes that begin with Occupational Certificate (OC)"), with
 *   knowledge, practical and workplace modules (KM, PM, WM). They end with the Statement of Results, the Statement of
 *   Work Experience and the EISA at an assessment centre, certified by the QCTO.
 * - **Legacy:** unit-standard qualifications (FETC, NC). They end with SETA exit verification, certified by the SETA's
 *   ETQA, and take new enrolments only until the last enrolment date (Services SETA: 2028).
 *
 * The import suggests the route from the curriculum; HQ confirms or changes it. Who funds a programme is set per
 * project (a SETA contract).
 */
final class ProgrammeRoute
{
    public const ROUTES = ['qcto', 'legacy'];

    /** Quality bodies HQ can pick from; another can be typed. */
    public const BODIES = ['QCTO', 'MICT SETA', 'Services SETA', 'ETDP SETA', 'INSETA', 'BANKSETA', 'CETA', 'merSETA', 'W&RSETA'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * What the curriculum says, with the reason in plain words; null when it can't tell.
     *
     * @return array{route: string, body: string|null, reason: string}|null
     */
    public static function suggest(Programme $programme): ?array
    {
        $version = $programme->published()->first() ?? $programme->openDraft()->first();
        $quals = $version instanceof ProgrammeVersion ? QualificationRef::query()->where('programme_version_id', $version->id)->orderBy('position')->get(['kind', 'title', 'saqa_id']) : collect();
        $codes = $version instanceof ProgrammeVersion ? DB::table('outcomes')->where('programme_version_id', $version->id)->limit(200)->pluck('code')->all() : [];
        $titles = [$programme->title, ...$quals->pluck('title')->filter()->all()];
        foreach ($titles as $t) {
            if (preg_match('/^(?:OC\b|Occupational\s+Certificate)/i', trim((string) $t)) === 1) {
                return ['route' => 'qcto', 'body' => 'QCTO', 'reason' => 'It is an Occupational Certificate ('.Str::limit((string) $t, 80).').'];
            }
        }
        if (preg_grep('/-(?:KM|PM|WM)\d{2}-/', $codes) !== []) {
            return ['route' => 'qcto', 'body' => 'QCTO', 'reason' => 'Its curriculum has knowledge, practical and workplace modules (KM, PM, WM).'];
        }
        foreach ($quals as $q) {
            if (in_array(strtolower((string) $q->kind), ['fetc', 'nc', 'legacy'], true)
                || preg_match('/^(?:Further\s+Education\s+and\s+Training\s+Certificate|National\s+Certificate|FETC|NC\b)/i', trim((string) $q->title)) === 1) {
                return ['route' => 'legacy', 'body' => null, 'reason' => 'It is a unit-standard qualification'.($q->saqa_id ? " (SAQA {$q->saqa_id})" : '').'.'];
            }
        }
        if (preg_grep('/-US\d{4,6}|-M\d{2}-\d{4,6}/', $codes) !== []) {
            return ['route' => 'legacy', 'body' => null, 'reason' => 'Its curriculum is made of unit standards.'];
        }

        return null;
    }

    /** @return array<string, mixed> */
    public static function present(Programme $programme): array
    {
        return [
            'route' => $programme->route, 'quality_body' => $programme->quality_body, 'quality_partner' => $programme->quality_partner,
            'last_enrolment' => $programme->last_enrolment?->toDateString(), 'confirmed' => $programme->route_confirmed_at !== null,
            'suggested' => self::suggest($programme),
        ];
    }

    /**
     * HQ sets (or confirms) the route.
     *
     * @param  array{route: string, quality_body?: string|null, quality_partner?: string|null, last_enrolment?: string|null}  $data
     */
    public function set(Programme $programme, array $data, User $actor): Programme
    {
        $route = $data['route'];
        $body = trim((string) ($data['quality_body'] ?? '')) ?: ($route === 'qcto' ? 'QCTO' : '');
        if ($route === 'legacy' && $body === '') {
            throw ValidationException::withMessages(['quality_body' => 'Choose the SETA that certifies this legacy programme.']);
        }
        $before = self::present($programme);
        $programme->fill([
            'route' => $route, 'quality_body' => mb_substr($body, 0, 80),
            'quality_partner' => $route === 'qcto' ? (mb_substr(trim((string) ($data['quality_partner'] ?? '')), 0, 120) ?: null) : null,
            'last_enrolment' => $route === 'legacy' ? ($data['last_enrolment'] ?? null) : null,
            'route_confirmed_at' => now(),
        ])->save();
        $this->audit->record('programme.route_set', $programme, ['before' => array_intersect_key($before, array_flip(['route', 'quality_body', 'quality_partner', 'last_enrolment']))],
            ['route' => $route, 'quality_body' => $programme->quality_body], $actor);

        return $programme;
    }

    /** A legacy programme takes no new classes that start after its last enrolment date. */
    public static function assertOpen(Programme $programme, string $startsOn): void
    {
        if ($programme->route === 'legacy' && $programme->last_enrolment !== null && $startsOn > $programme->last_enrolment->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => "{$programme->title} is a legacy programme: new classes must start by {$programme->last_enrolment->toDateString()}, its last enrolment date."]);
        }
    }
}
