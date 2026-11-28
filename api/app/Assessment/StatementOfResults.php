<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Audit\AuditLogger;
use App\Learners\IdNumbers;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Statement of Results (Sprint 5.5), on the QCTO layout: provider, learner, qualification, every knowledge,
 * practical and work experience result, and the words "This Statement of Results is not an Occupational
 * Certificate". Issued once per enrolment, when every component is done and nothing waits for moderation.
 */
final class StatementOfResults
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function issue(Tenant $tenant, Enrolment $e, User $actor): Enrolment
    {
        if ($e->sor_number !== null) {
            return $e;
        }
        $r = Readiness::of($e->loadMissing('learner'));
        if (! $r['sor_ready']) {
            throw ValidationException::withMessages(['sor' => 'Not every component is competent yet, or a judgement is waiting for moderation.']);
        }

        return DB::transaction(function () use ($tenant, $e, $actor): Enrolment {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first(); // one number at a time per provider
            $n = Enrolment::query()->whereNotNull('sor_number')->count() + 1;
            $number = Str::upper(Str::substr($tenant->slug, 0, 8)).'-SOR-'.now()->format('Y').'-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            $e->update(['sor_number' => $number, 'sor_issued_on' => now()->toDateString(), 'sor_issued_by' => $actor->id]);
            $this->audit->record('results.sor_issued', $e, null, ['number' => $number], $actor);

            return $e;
        });
    }

    /** The PDF. The full ID number appears only for the learner themself or staff allowed to see ID numbers. */
    public function pdf(Tenant $tenant, Enrolment $e, User $actor, bool $fullId): string
    {
        if ($e->sor_number === null) {
            throw ValidationException::withMessages(['sor' => 'The Statement of Results has not been issued yet.']);
        }
        $e->loadMissing(['learner', 'programme', 'cohort']);
        $l = $e->learner;
        $html = view('assessment.sor', [
            'tenant' => $tenant, 'learner' => $l, 'programme' => $e->programme, 'qualificationId' => $e->cohort->qcto_qualification_id,
            'idNumber' => $fullId ? IdNumbers::reveal($l->id_number_encrypted) : '••••••'.$l->id_last4,
            'readiness' => Readiness::of($e), 'number' => $e->sor_number, 'issued' => $e->sor_issued_on,
        ])->render();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4');
        $pdf->render();
        $this->audit->record('results.sor_downloaded', $e, null, ['number' => $e->sor_number, 'full_id' => $fullId], $actor);

        return (string) $pdf->output();
    }
}
