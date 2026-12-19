<?php

declare(strict_types=1);

namespace App\Quality;

use App\Audit\AuditLogger;
use App\Documents\DocumentRegister;
use App\Documents\Letterhead;
use App\Documents\PdfDocument;
use App\Exit\ExitFiles;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\InductionRecord;
use App\Models\Moderation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VerificationCheck;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * SF-4d: is a class ready for the SETA's moderation and verification visit? Built from what MICT SETA moderators and
 * verifiers check (provider and people, assessment instruments, each learner's portfolio, internal moderation, the
 * visit itself). What the platform knows is checked for you, learner by learner; the rest staff tick with a note.
 */
final class VerificationReadiness
{
    /** Sections and their checks, in the order the visit goes. "auto" checks are worked out; the rest are ticked. */
    public const SECTIONS = [
        'provider' => ['accreditation' => 'auto', 'assessor_registered' => 'tick', 'moderator_registered' => 'tick', 'policies' => 'tick'],
        'instruments' => ['tools_aligned' => 'tick', 'tools_premoderated' => 'tick', 'guides_available' => 'tick'],
        'learners' => ['agreements' => 'auto', 'induction' => 'auto', 'assessment_plans' => 'auto', 'declarations' => 'auto', 'attendance' => 'auto', 'results' => 'auto', 'workplace' => 'auto', 'details' => 'auto'],
        'moderation' => ['sample' => 'auto', 'moderation_open' => 'auto', 'moderation_report' => 'tick', 'queries' => 'auto'],
        'visit' => ['visit_arranged' => 'tick', 'poe_organised' => 'tick'],
    ];

    /** The share of portfolios moderated internally that MICT SETA expects. */
    public const SAMPLE = 0.25;

    public function __construct(private readonly ExitFiles $exit, private readonly DocumentRegister $register, private readonly AuditLogger $audit) {}

    /** @return array{percent: int, ready: int, total: int, learners: int, sections: list<array{key: string, items: list<array<string, mixed>>}>} */
    public function for(Cohort $cohort, Tenant $tenant): array
    {
        $cohort->loadMissing('programme');
        $exit = collect($this->exit->cohort($cohort)['learners'])->filter(fn (array $r) => $r['state'] !== 'left')->values();
        $ids = $exit->pluck('enrolment_id')->all();
        $ticks = VerificationCheck::query()->where('cohort_id', $cohort->id)->get()->keyBy('key');
        $people = User::query()->whereIn('id', $ticks->pluck('by')->filter()->all())->pluck('name', 'id');
        $count = fn (callable $ok) => $exit->filter($ok)->count();
        $who = fn (callable $ok) => $exit->reject($ok)->pluck('learner')->take(8)->values()->all();
        $byItem = fn (string $k) => fn (array $r) => in_array($r['items'][$k] ?? 'ok', ['ok', 'na'], true);
        $docs = $this->finalDocs($ids, ['assessment_plan', 'declaration']);
        $inducted = InductionRecord::query()->whereIn('enrolment_id', $ids)->whereNotNull('staff_signed_at')->pluck('enrolment_id')->flip();
        $moderated = Moderation::query()->whereIn('enrolment_id', $ids)->where('status', 'agreed')->distinct()->count('enrolment_id');
        $open = Moderation::query()->whereIn('enrolment_id', $ids)->where('status', 'open')->count();
        $sessions = AttendanceSession::query()->where('cohort_id', $cohort->id)->count();
        $n = count($ids);
        $learnerCheck = fn (callable $ok) => ['done' => $n > 0 && $count($ok) === $n, 'detail' => ['have' => $count($ok), 'of' => $n], 'missing' => $who($ok)];
        $workplaceApplies = $exit->contains(fn (array $r) => ($r['items']['workplace'] ?? 'na') !== 'na');
        $auto = [
            'accreditation' => ['done' => $tenant->accreditation_number !== null && ($tenant->accreditation_expires_at === null || $tenant->accreditation_expires_at->isFuture()),
                'detail' => ['number' => $tenant->accreditation_number, 'expires' => $tenant->accreditation_expires_at?->toDateString()]],
            'agreements' => $learnerCheck($byItem('agreement')),
            'induction' => $learnerCheck(fn (array $r) => isset($inducted[$r['enrolment_id']])),
            'assessment_plans' => $learnerCheck(fn (array $r) => in_array('assessment_plan', $docs[$r['enrolment_id']] ?? [], true)),
            'declarations' => $learnerCheck(fn (array $r) => in_array('declaration', $docs[$r['enrolment_id']] ?? [], true)),
            'attendance' => ['done' => $sessions > 0, 'detail' => ['sessions' => $sessions]],
            'results' => $learnerCheck($byItem('results')),
            'workplace' => $workplaceApplies ? $learnerCheck($byItem('workplace')) : ['done' => true, 'na' => true],
            'details' => $learnerCheck($byItem('details')),
            'sample' => ['done' => $n > 0 && $moderated >= (int) ceil($n * self::SAMPLE), 'detail' => ['have' => $moderated, 'need' => (int) ceil($n * self::SAMPLE), 'of' => $n]],
            'moderation_open' => ['done' => $open === 0, 'detail' => ['open' => $open]],
            'queries' => $learnerCheck($byItem('queries')),
        ];
        $sections = [];
        $ready = 0;
        $total = 0;
        foreach (self::SECTIONS as $section => $items) {
            $list = [];
            foreach ($items as $key => $kind) {
                $tick = $ticks->get($key);
                $row = $kind === 'auto' ? ['key' => $key, 'kind' => 'auto'] + $auto[$key] : ['key' => $key, 'kind' => 'tick', 'done' => (bool) $tick?->done,
                    'note' => $tick?->note, 'by' => $tick?->by !== null ? ($people[$tick->by] ?? null) : null, 'at' => $tick?->updated_at?->toIso8601String()];
                if (! ($row['na'] ?? false)) {
                    $total++;
                    $ready += $row['done'] ? 1 : 0;
                }
                $list[] = $row;
            }
            $sections[] = ['key' => $section, 'items' => $list];
        }

        return ['percent' => (int) round(100 * $ready / max(1, $total)), 'ready' => $ready, 'total' => $total, 'learners' => $n, 'sections' => $sections];
    }

    public function tick(Cohort $cohort, string $key, bool $done, ?string $note, User $actor): void
    {
        $kind = array_merge(...array_values(self::SECTIONS))[$key] ?? null;
        if ($kind !== 'tick') {
            throw ValidationException::withMessages(['key' => 'This check is worked out for you; fix what it lists.']);
        }
        VerificationCheck::query()->updateOrCreate(['cohort_id' => $cohort->id, 'key' => $key], ['done' => $done, 'note' => $note !== null && trim($note) !== '' ? trim($note) : null, 'by' => $actor->id]);
        $this->audit->record('verification.checked', $cohort, null, ['key' => $key, 'done' => $done], $actor);
    }

    /** The checklist for the visit, on the letterhead, numbered. */
    public function pdf(Cohort $cohort, Tenant $tenant, User $actor): string
    {
        $cohort->loadMissing(['centre', 'programme']);
        $state = $this->for($cohort, $tenant);
        $doc = $this->register->reserve($tenant, 'verification_readiness', 'Moderation and verification readiness: '.$cohort->name, $cohort, $cohort->centre_id, $actor);
        $pdf = PdfDocument::render('documents.verification-readiness', ['state' => $state, 'cohort' => $cohort, 'labels' => self::LABELS, 'sectionLabels' => self::SECTION_LABELS,
            'doc' => $doc, 'lh' => Letterhead::for($tenant, $cohort->centre), 'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc))]);
        $this->register->seal($doc, $pdf, $actor);
        $this->audit->record('verification.checklist_printed', $cohort, null, ['percent' => $state['percent'], 'document' => $doc->number], $actor);

        return $pdf;
    }

    /** Section headings and check wording for the printed checklist (the web shows its own translations). */
    public const SECTION_LABELS = ['provider' => 'Provider and people', 'instruments' => 'Assessment instruments', 'learners' => 'Learner portfolios', 'moderation' => 'Internal moderation', 'visit' => 'The visit'];

    public const LABELS = [
        'accreditation' => 'Provider accreditation is current and covers the qualification', 'assessor_registered' => 'A registered assessor for the qualification (scope letter on file)',
        'moderator_registered' => 'A registered moderator for the qualification (scope letter on file)', 'policies' => 'QMS policies in place: assessment, moderation, appeals and grievances, confidentiality, record keeping',
        'tools_aligned' => 'Assessment tools match the specific outcomes and assessment criteria of the current version', 'tools_premoderated' => 'Assessment tools were moderated before assessment',
        'guides_available' => 'Assessment guides are available to learners, assessors and moderators', 'agreements' => 'Learner agreement signed', 'induction' => 'Induction checklist signed by learner and academy',
        'assessment_plans' => 'Assessment plan (pre-assessment) signed', 'declarations' => 'Declaration of authenticity signed', 'attendance' => 'Attendance registers kept for the whole programme',
        'results' => 'Formative and summative results recorded, with feedback', 'workplace' => 'Workplace logbook complete', 'details' => 'Learner details complete for the SETA',
        'sample' => 'At least 25% of portfolios moderated internally', 'moderation_open' => 'No moderation left open', 'moderation_report' => 'Internal moderation report available',
        'queries' => 'No SETA queries left open', 'visit_arranged' => 'Visit date, venue and resources agreed; role-players told', 'poe_organised' => 'Portfolios complete and filed: sections signed and dated',
    ];

    /**
     * One line of detail for the printed checklist.
     *
     * @param  array<string, mixed>  $item
     */
    public static function describe(array $item): string
    {
        $d = (array) ($item['detail'] ?? []);
        if ($item['kind'] === 'tick') {
            return trim((string) ($item['note'] ?? '').($item['by'] ? ' — '.$item['by'] : ''));
        }

        return match (true) {
            isset($d['need']) => "{$d['have']} moderated; {$d['need']} needed",
            isset($d['of']) => "{$d['have']} of {$d['of']} learners".((array) ($item['missing'] ?? []) !== [] ? '. Still to do: '.implode(', ', (array) $item['missing']).(count((array) $item['missing']) < $d['of'] - $d['have'] ? ' and more' : '') : ''),
            isset($d['sessions']) => "{$d['sessions']} sessions recorded",
            isset($d['open']) => "{$d['open']} open",
            array_key_exists('number', $d) => ($d['number'] ?? 'Not set').($d['expires'] ? ", expires {$d['expires']}" : ''),
            default => '',
        };
    }

    /**
     * The final generated documents of these kinds per enrolment.
     *
     * @param  list<string>  $ids
     * @param  list<string>  $kinds
     * @return array<string, list<string>>
     */
    private function finalDocs(array $ids, array $kinds): array
    {
        $versions = DocumentTemplateVersion::query()->whereIn('template_id', DocumentTemplate::query()->whereIn('kind', $kinds)->select('id'))->with('template:id,kind')->get(['id', 'template_id'])
            ->mapWithKeys(fn (DocumentTemplateVersion $v) => [$v->id => $v->template->kind]);

        return GeneratedDocument::query()->whereIn('enrolment_id', $ids)->where('status', 'final')->whereIn('version_id', $versions->keys())->get(['enrolment_id', 'version_id'])
            ->groupBy('enrolment_id')->map(fn (Collection $c) => $c->map(fn (GeneratedDocument $d) => (string) $versions[$d->version_id])->unique()->values()->all())->all();
    }
}
