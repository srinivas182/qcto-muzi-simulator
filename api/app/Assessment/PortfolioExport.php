<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Audit\AuditLogger;
use App\Models\AssessmentDecision;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\Moderation;
use App\Models\Tenant;
use App\Models\TestSitting;
use App\Models\User;
use App\Workplace\Logbook;
use App\Workplace\WorkExperienceStatement;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Portfolio of Evidence export (Sprint 5.5b): one ZIP per learner (or one per cohort, a folder per learner) for
 * the provider's records, the QCTO site visit or the AQP: a portfolio PDF, the statements, every judged
 * simulator run move by move (to check against its fingerprint) and the workplace photos.
 * Camera-check photos are never exported.
 */
final class PortfolioExport
{
    public const MAX_LEARNERS = 200;

    /** Cohorts bigger than this are built in the background (Sprint 5.6). */
    public const BACKGROUND_FROM = 30;

    public const EXPORTS_HOURS = 24;

    public function __construct(
        private readonly StatementOfResults $sor,
        private readonly WorkExperienceStatement $sowe,
        private readonly AuditLogger $audit,
    ) {}

    /** @return string path of a temporary ZIP file; the caller deletes it after sending */
    public function learner(Tenant $tenant, Enrolment $e, User $actor): string
    {
        [$path, $zip] = $this->open();
        $this->add($zip, $tenant, $e, $actor, '');
        $zip->close();
        $this->audit->record('results.poe_exported', $e, null, ['scope' => 'learner'], $actor);

        return $path;
    }

    public function cohort(Tenant $tenant, Cohort $c, User $actor): string
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $c->id)->whereIn('status', ['enrolled', 'active', 'completed'])->limit(self::MAX_LEARNERS)->get();
        [$path, $zip] = $this->open();
        foreach ($enrolments as $e) {
            $this->add($zip, $tenant, $e, $actor, Str::slug($e->learner->surname.' '.$e->learner->first_names).'-'.substr($e->id, 0, 6).'/');
        }
        $zip->close();
        $this->audit->record('results.poe_exported', $c, null, ['scope' => 'cohort', 'learners' => $enrolments->count()], $actor);

        return $path;
    }

    /** @return array{0: string, 1: ZipArchive} */
    private function open(): array
    {
        $path = tempnam(sys_get_temp_dir(), 'poe') ?: throw new RuntimeException('No temp file');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write the export.');
        }

        return [$path, $zip];
    }

    private function add(ZipArchive $zip, Tenant $tenant, Enrolment $e, User $actor, string $dir): void
    {
        $e->loadMissing(['learner', 'programme']);
        $decisions = AssessmentDecision::query()->withoutGlobalScope('active')->with(['task', 'assessor'])->where('enrolment_id', $e->id)->orderBy('created_at')->get();
        $workplace = Logbook::current($e);
        $html = view('assessment.portfolio', [
            'tenant' => $tenant, 'learner' => $e->learner, 'programme' => $e->programme, 'generated' => now(), 'readiness' => Readiness::of($e),
            'accommodations' => Accommodations::of($e),
            'sittings' => TestSitting::query()->with('task')->where('enrolment_id', $e->id)->orderBy('started_at')->get(),
            'decisions' => $decisions, 'moderations' => Moderation::query()->with('moderator')->where('enrolment_id', $e->id)->orderBy('created_at')->get(),
            'workplace' => $workplace, 'log' => Logbook::summary($e),
        ])->render();
        $zip->addFromString($dir.'portfolio.pdf', $this->pdf($html));

        if ($e->sor_number !== null) {
            $zip->addFromString($dir.'statement-of-results.pdf', $this->sor->pdf($tenant, $e, $actor, $actor->hasPermission('learners.reveal_id')));
        }
        if ($workplace !== null) {
            $zip->addFromString($dir.'statement-of-work-experience.pdf', $this->sowe->render($tenant, $e, $actor));
            foreach (LogbookEntry::query()->where('enrolment_id', $e->id)->whereNotNull('photo_path')->orderBy('day')->get() as $x) {
                $bytes = Storage::disk('local')->get((string) $x->photo_path);
                $bytes !== null && $zip->addFromString($dir.'logbook/'.$x->day->format('Y-m-d').'.'.pathinfo((string) $x->photo_path, PATHINFO_EXTENSION), $bytes);
            }
        }
        foreach ($decisions->whereNotNull('attempt_id') as $x) {
            $a = Attempt::query()->find($x->attempt_id);
            if ($a !== null) {
                $zip->addFromString($dir."evidence/runs/{$a->id}.json", (string) json_encode([
                    'task' => $x->task->code, 'simulator_version' => $a->content_version, 'mode' => $a->mode, 'started_at' => $a->started_at->toIso8601String(),
                    'finished_at' => $a->finished_at?->toIso8601String(), 'score' => $a->score, 'moves' => $a->result['events'] ?? [], 'variant' => $a->result['variant'] ?? null,
                    'fingerprint_at_decision' => $x->evidence_hash, 'fingerprint_now' => Decisions::hashOf($a),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
        }
    }

    private function pdf(string $html): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }
}
