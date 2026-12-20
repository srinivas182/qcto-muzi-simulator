<?php

declare(strict_types=1);

namespace App\Documents;

use App\Mail\MailBrand;
use App\Models\Enrolment;
use App\Models\IssuedDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AcceptanceLetterIssued;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * SF-3b (Muzi, 19 Dec 2026): the letter of registration and acceptance. Made on the academy letterhead (the class's
 * centre) when a learner is placed in a class, numbered and QR-checkable, signed by the academy signatory, kept so it
 * can be downloaded again exactly as sent, and e-mailed to the learner when they have an e-mail address.
 */
final class AcceptanceLetter
{
    public const KIND = 'acceptance_letter';

    public function __construct(private readonly DocumentRegister $register) {}

    /** The letter that stands for this enrolment, if one was issued. */
    public static function current(Enrolment $e): ?IssuedDocument
    {
        return IssuedDocument::query()->where('kind', self::KIND)->where('subject_type', 'enrolment')->where('subject_id', $e->id)
            ->whereNull('withdrawn_at')->latest('issued_at')->first();
    }

    /** Issue a letter (replacing any earlier one) and send it. */
    public function issue(Tenant $tenant, Enrolment $e, ?User $actor = null, bool $send = true): IssuedDocument
    {
        $e->loadMissing(['learner', 'programme', 'cohort.centre', 'cohort.project']);
        $previous = self::current($e);
        $doc = $this->register->reserve($tenant, self::KIND, 'Letter of registration and acceptance', $e, $e->cohort->centre_id, $actor);
        $pdf = PdfDocument::render('documents.acceptance', [
            'e' => $e, 'learner' => $e->learner, 'programme' => $e->programme, 'cohort' => $e->cohort, 'centre' => $e->cohort->centre,
            'funder' => $e->cohort->project?->funding_seta, 'doc' => $doc,
            'lh' => Letterhead::for($tenant, $e->cohort->centre), 'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc)),
        ]);
        $this->register->seal($doc, $pdf, $actor, keep: true);
        if ($previous !== null && $actor !== null) {
            $this->register->withdraw($previous, "Replaced by {$doc->number}", $actor);
        } elseif ($previous !== null) {
            $previous->update(['withdrawn_at' => now(), 'withdrawn_reason' => "Replaced by {$doc->number}"]);
        }
        if ($send && $e->learner->email !== null) {
            MailBrand::as($tenant, fn () => Notification::route('mail', (string) $e->learner->email)->notify(new AcceptanceLetterIssued(
                $tenant->name, $e->learner->first_names, $e->programme->title, $doc->number, $pdf, 'https://'.DomainService::primaryHost($tenant).'/learn',
            )));
        }

        return $doc;
    }

    public static function file(IssuedDocument $doc): ?string
    {
        return $doc->path !== null && Storage::disk('local')->exists($doc->path) ? (string) Storage::disk('local')->get($doc->path) : null;
    }
}
