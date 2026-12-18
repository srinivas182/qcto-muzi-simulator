<?php

declare(strict_types=1);

namespace App\Projects;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Documents\DocumentFiller;
use App\Documents\GeneratedDocuments;
use App\Documents\TemplateLibrary;
use App\Models\AssessmentDecision;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Company;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\LogbookEntry;
use App\Models\Programme;
use App\Models\Project;
use App\Models\ProjectTranche;
use App\Models\StipendProof;
use App\Models\User;
use App\Models\Workplace;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

/**
 * U7-5a: a project's monitoring reports, filled from live records on the SETA's template, and the claim pack for a
 * tranche once its evidence is complete. Reports carry counts only (per centre in an annex), never names.
 */
final class ProjectReports
{
    public function __construct(
        private readonly GeneratedDocuments $documents,
        private readonly TemplateLibrary $library,
        private readonly Projects $projects,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The quarter an SLA report item covers: report_1 is the project's first three months.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function period(Project $project, string $key): array
    {
        $n = (int) substr($key, 7);
        $from = $project->starts_on->copy()->addMonthsNoOverflow(3 * ($n - 1));
        $to = $from->copy()->addMonthsNoOverflow(3)->subDay();

        return [$from, $to->lt($project->ends_on) ? $to : $project->ends_on->copy()];
    }

    /**
     * Generate the monitoring report for one SLA date (draft, or final; a final one ticks the date done).
     *
     * @param  array<string, string|null>  $typed  hand-typed fields by id
     * @param  string|null  $issues  "Issues and actions" in plain words, put in the form's issues field when it has one
     */
    public function monitoring(Project $project, string $key, array $typed, bool $final, User $actor, ?string $issues = null): GeneratedDocument
    {
        if ($issues !== null && trim($issues) !== '' && ($template = $this->library->current('monitoring_report')) !== null && ($version = $this->library->versionFor($template)) !== null) {
            foreach ($version->fields()->whereNull('source')->get() as $field) {
                if (preg_match('/issue|challenge|risk|action/i', $field->label.' '.json_encode($field->anchor)) === 1) {
                    $typed[$field->id] ??= mb_substr(trim($issues), 0, 3000);
                }
            }
        }
        $item = collect($project->sla)->firstWhere('key', $key);
        if ($item === null || preg_match('/^report_\d+$/', $key) !== 1) {
            throw ValidationException::withMessages(['key' => 'Choose one of the project\'s report dates.']);
        }
        [$from, $to] = self::period($project, $key);
        $f = $this->figures($project, $from, $to);
        $doc = $this->documents->make('monitoring_report', null, null, $typed, $final, $actor, [
            'project.name' => $project->name, 'project.funding_seta' => $project->funding_seta, 'project.contract_number' => $project->contract_number,
            'programme.title' => Programme::query()->whereIn('id', $project->programme_ids)->orderBy('title')->pluck('title')->implode(', '),
            'report.period' => $from->format('j M Y').' to '.$to->format('j M Y'), 'date.quarter' => (string) $item['label'],
            'class.learner_count' => (string) $f['registered'], 'report.active' => (string) $f['active'], 'report.left' => (string) $f['left'],
            'report.placed' => (string) $f['placed'], 'report.attendance' => $f['attendance'], 'report.hours' => (string) $f['hours'],
            'report.competent' => (string) $f['competent'], 'report.stipends' => $f['stipends'],
        ], [[
            'title' => 'Learners by training centre ('.$from->format('j M Y').' to '.$to->format('j M Y').')',
            'columns' => ['Training centre', 'Classes', 'Registered', 'Active', 'Left in period', 'Placed', 'Attendance'],
            'rows' => $f['centres'],
        ]], ['project_id' => $project->id, 'subject' => $key]);

        if ($final) {
            $project->update(['sla' => array_map(fn (array $s) => $s['key'] === $key && $s['done_on'] === null ? ['done_on' => today()->toDateString()] + $s : $s, $project->sla)]);
        }

        return $doc;
    }

    /** @return list<array{id: string, number: string, subject: string|null, status: string, missing: list<string>, created_at: string|null}> */
    public function list(Project $project): array
    {
        return GeneratedDocument::query()->where('project_id', $project->id)->where('status', '!=', 'replaced')->latest()->limit(40)->get()
            ->map(fn (GeneratedDocument $d) => ['id' => $d->id, 'number' => $d->number, 'subject' => $d->subject, 'status' => $d->status, 'missing' => $d->missing, 'created_at' => $d->created_at?->toIso8601String()])
            ->values()->all();
    }

    /**
     * A tranche's claim pack as a ZIP file on local disk (the caller streams and deletes it): a cover sheet, every
     * final learner agreement and, for finance, the stipend registers and statements.
     *
     * @return array{path: string, name: string}
     */
    public function claimPack(Project $project, ProjectTranche $tranche, bool $withStipends, User $actor): array
    {
        abort_if($tranche->project_id !== $project->id, 404);
        /** @var list<array{id: string, evidence: list<array{key: string, done: bool, counted: bool, count?: int, of?: int}>}> $tranches */
        $tranches = $this->projects->summary($project)['tranches'];
        $evidence = [];
        foreach ($tranches as $t) {
            if ($t['id'] === $tranche->id) {
                $evidence = $t['evidence'];
            }
        }
        $missing = array_values(array_map(fn (array $e) => $e['key'], array_filter($evidence, fn (array $e) => ! $e['done'])));
        if ($missing !== []) {
            throw ValidationException::withMessages(['evidence' => $missing]);
        }

        File::ensureDirectoryExists(storage_path('app/tmp'));
        $zipPath = storage_path('app/tmp/pack-'.Str::uuid()->toString().'.zip');
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('The claim pack could not be made.');
        }
        $zip->addFromString('00-cover.pdf', $this->cover($project, $tranche, $evidence));
        $cohorts = Cohort::query()->where('project_id', $project->id)->pluck('id');
        $agreementVersions = DocumentTemplateVersion::query()->whereIn('template_id', DocumentTemplate::query()->where('kind', 'learnership_agreement')->select('id'))->select('id');
        $agreements = GeneratedDocument::query()->where('status', 'final')->whereIn('version_id', $agreementVersions)
            ->whereIn('enrolment_id', Enrolment::query()->whereIn('cohort_id', $cohorts)->select('id'))->get();
        foreach ($agreements as $d) {
            if ($d->file_path !== null && Storage::disk('local')->exists($d->file_path)) {
                $zip->addFromString("agreements/{$d->number}.pdf", (string) Storage::disk('local')->get($d->file_path));
            }
        }
        $stipendFiles = 0;
        if ($withStipends) {
            $names = Company::query()->pluck('name', 'id');
            foreach (StipendProof::query()->where('project_id', $project->id)->orderBy('month')->get() as $p) {
                $payer = Str::slug($p->company_id !== null ? (string) ($names[$p->company_id] ?? 'company') : 'provider');
                foreach (['register' => $p->register_path, 'statement' => $p->statement_path] as $which => $path) {
                    if ($path !== null) {
                        $file = ApplyId::open($path);
                        $zip->addFromString("stipends/{$p->month->format('Y-m')}-{$payer}-{$which}.".$this->ext($file['mime']), $file['data']);
                        $stipendFiles++;
                    }
                }
            }
        }
        $zip->close();
        $tranche->update(['pack_downloaded_at' => now()]);
        $this->audit->record('projects.claim_pack', $tranche, null, ['agreements' => $agreements->count(), 'stipend_files' => $stipendFiles], $actor);

        return ['path' => $zipPath, 'name' => Str::slug($project->name.' '.$tranche->name).'-claim-pack.zip'];
    }

    /**
     * @return array{registered: int, active: int, left: int, placed: int, attendance: string, hours: int, competent: int, stipends: string, centres: list<list<string|int>>}
     */
    private function figures(Project $project, Carbon $from, Carbon $to): array
    {
        $cohorts = Cohort::query()->where('project_id', $project->id)->get(['id', 'centre_id']);
        $enrolments = Enrolment::query()->whereIn('cohort_id', $cohorts->pluck('id'))->where('status', '!=', Enrolment::NO_SHOW)->get(['id', 'cohort_id', 'status', 'ended_at']);
        $ids = $enrolments->pluck('id');
        $placed = Workplace::query()->whereIn('enrolment_id', $ids)->distinct()->pluck('enrolment_id')->flip();
        $sessions = AttendanceSession::query()->whereIn('cohort_id', $cohorts->pluck('id'))->whereBetween('starts_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->select('id');
        $marks = AttendanceMark::query()->whereIn('enrolment_id', $ids)->whereIn('session_id', $sessions)->get(['enrolment_id', 'status']);
        $rate = fn (Collection $m): string => $m->isEmpty() ? 'No sessions' : round(100 * $m->whereIn('status', ['present', 'late'])->count() / $m->count()).'%';
        $left = fn (Collection $e): int => $e->where('status', Enrolment::WITHDRAWN)->filter(fn (Enrolment $x) => $x->ended_at !== null && $x->ended_at->between($from->copy()->startOfDay(), $to->copy()->endOfDay()))->count();
        $stipends = app(Stipends::class)->evidence($project)['stipend_proof'];

        $centres = Centre::query()->whereIn('id', $cohorts->pluck('centre_id')->unique())->orderBy('name')->get()->map(function (Centre $c) use ($cohorts, $enrolments, $placed, $marks, $rate, $left): array {
            $mine = $enrolments->whereIn('cohort_id', $cohorts->where('centre_id', $c->id)->pluck('id'));

            return [$c->name, $cohorts->where('centre_id', $c->id)->count(), $mine->count(), $mine->whereIn('status', Enrolment::CURRENT)->count(),
                $left($mine), $mine->filter(fn (Enrolment $x) => isset($placed[$x->id]))->count(), $rate($marks->whereIn('enrolment_id', $mine->pluck('id')))];
        })->values()->all();

        return [
            'registered' => $enrolments->count(),
            'active' => $enrolments->whereIn('status', Enrolment::CURRENT)->count(), 'left' => $left($enrolments), 'placed' => $placed->count(), 'attendance' => $rate($marks),
            'hours' => (int) LogbookEntry::query()->whereIn('enrolment_id', $ids)->where('status', 'confirmed')->whereBetween('day', [$from->toDateString(), $to->toDateString()])->sum('hours'),
            'competent' => AssessmentDecision::query()->whereIn('enrolment_id', $ids)->where('result', 'competent')->whereNull('withdrawn_at')->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->count(),
            'stipends' => "{$stipends['count']} of {$stipends['of']}", 'centres' => $centres,
        ];
    }

    /** @param list<array<string, mixed>> $evidence */
    private function cover(Project $project, ProjectTranche $t, array $evidence): string
    {
        $esc = fn (mixed $s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $rows = implode('', array_map(fn (array $e) => '<tr><td>'.$esc(str_replace('_', ' ', (string) $e['key'])).'</td><td>'
            .(($e['counted'] ?? false) ? $esc($e['count'].' of '.$e['of']) : 'Confirmed by the provider').'</td></tr>', $evidence));
        $html = '<html><head><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:18px}table{border-collapse:collapse;width:100%}'
            .'td,th{border:0.5px solid #888;padding:4px;text-align:left}.f{position:fixed;bottom:0;left:0;right:0;font-size:7px;color:#555;border-top:0.5px solid #999;padding-top:2px}</style></head><body>'
            .'<h1>Claim pack: '.$esc($t->name).'</h1>'
            .'<p>Project: '.$esc($project->name).'<br>Funding SETA: '.$esc($project->funding_seta).'<br>Contract number: '.$esc($project->contract_number ?? 'not recorded')
            .'<br>Amount: '.($t->amount_cents !== null ? 'R '.number_format($t->amount_cents / 100, 2, '.', ' ') : ($t->percent !== null ? $esc($t->percent).'% of the contract' : 'not recorded'))
            .'<br>Prepared: '.today()->format('j M Y').'</p><h2>Evidence</h2><table><tr><th>Item</th><th>Status</th></tr>'.$rows.'</table>'
            .'<div class="f">'.$esc(DocumentFiller::FOOTER).'</div></body></html>';
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function ext(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', default => 'bin',
        };
    }
}
