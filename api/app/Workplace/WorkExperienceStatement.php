<?php

declare(strict_types=1);

namespace App\Workplace;

use App\Audit\AuditLogger;
use App\Documents\DocumentRegister;
use App\Documents\Letterhead;
use App\Documents\PdfDocument;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** The Statement of Work Experience (Sprint 5.3b): the mentor-confirmed days of a learner's placement, as a PDF. */
final class WorkExperienceStatement
{
    public function __construct(private readonly AuditLogger $audit, private readonly DocumentRegister $register) {}

    public function render(Tenant $tenant, Enrolment $e, User $actor): string
    {
        $w = Logbook::current($e) ?? throw ValidationException::withMessages(['workplace' => 'This learner has no workplace yet.']);
        $entries = LogbookEntry::query()->where('enrolment_id', $e->id)->where('status', 'confirmed')->orderBy('day')->get();
        $e->loadMissing(['learner', 'programme']);
        $e->loadMissing('cohort.centre');
        // SF-3a: on the academy letterhead (the class's centre), numbered and checkable by QR.
        $doc = $this->register->reserve($tenant, 'work_experience', 'Statement of Work Experience', $e, $e->cohort->centre_id, $actor);
        $pdf = PdfDocument::render('workplace.statement', [
            'tenant' => $tenant, 'learner' => $e->learner, 'programme' => $e->programme, 'workplace' => $w, 'entries' => $entries,
            'summary' => Logbook::summary($e), 'outcomes' => Logbook::outcomes($e), 'first' => $entries->first()?->day, 'last' => $entries->last()?->day,
            'issued' => now(), 'doc' => $doc, 'lh' => Letterhead::for($tenant, $e->cohort->centre), 'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc)),
        ]);
        $this->register->seal($doc, $pdf, $actor);
        $this->audit->record('workplace.statement_issued', $e, null, ['days' => $entries->count(), 'reference' => $doc->number], $actor);

        return $pdf;
    }
}
