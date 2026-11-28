<?php

declare(strict_types=1);

namespace App\Workplace;

use App\Audit\AuditLogger;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\Tenant;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Validation\ValidationException;

/** The Statement of Work Experience (Sprint 5.3b): the mentor-confirmed days of a learner's placement, as a PDF. */
final class WorkExperienceStatement
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function render(Tenant $tenant, Enrolment $e, User $actor): string
    {
        $w = Logbook::current($e) ?? throw ValidationException::withMessages(['workplace' => 'This learner has no workplace yet.']);
        $entries = LogbookEntry::query()->where('enrolment_id', $e->id)->where('status', 'confirmed')->orderBy('day')->get();
        $e->loadMissing(['learner', 'programme']);
        $reference = strtoupper(substr(hash('sha256', $e->id.'|'.$entries->pluck('id')->implode(',').'|'.$entries->max('confirmed_at')), 0, 12));
        $html = view('workplace.statement', [
            'tenant' => $tenant, 'learner' => $e->learner, 'programme' => $e->programme, 'workplace' => $w, 'entries' => $entries,
            'summary' => Logbook::summary($e), 'outcomes' => Logbook::outcomes($e), 'first' => $entries->first()?->day, 'last' => $entries->last()?->day,
            'issued' => now(), 'reference' => $reference,
        ])->render();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4');
        $pdf->render();
        $this->audit->record('workplace.statement_issued', $e, null, ['days' => $entries->count(), 'reference' => $reference], $actor);

        return (string) $pdf->output();
    }
}
