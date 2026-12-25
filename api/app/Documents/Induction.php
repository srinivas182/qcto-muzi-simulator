<?php

declare(strict_types=1);

namespace App\Documents;

use App\Audit\AuditLogger;
use App\Learning\LearnerNotices;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SF-3c (Muzi, 19 Dec 2026: "there is no checklist, please develop for our internal use"): the induction checklist.
 * The learner reads and ticks each item and signs by typing their full name (time, IP and device recorded); the
 * academy countersigns, and the signed checklist is issued on the letterhead, numbered and QR-checkable.
 * Each academy can change the items (Letterhead card); these are the defaults.
 */
final class Induction
{
    public const KIND = 'induction_checklist';

    public const DEFAULT_ITEMS = [
        'I was welcomed and introduced to my facilitator, assessor and centre manager, and I know how to contact them.',
        'The programme, its modules (knowledge, practical and workplace), its duration and my timetable were explained to me.',
        'I understand how I will be assessed, including formative and summative assessments, re-assessment and moderation.',
        'I know my rights and responsibilities as a learner, including the learner code of conduct.',
        'The appeals and complaints procedure was explained to me and I know how to lodge an appeal.',
        'Attendance rules were explained: I must attend every session and sign the register, and absence may affect any stipend.',
        'Health and safety rules, emergency exits and the evacuation procedure at the centre were shown to me.',
        'I know how to use the learner app, my logbook and my portfolio of evidence, and where to get help.',
        'The workplace component, my workplace mentor and my logbook duties were explained to me.',
        'I agreed to how my personal information is used (POPIA) and know whom to ask about it.',
        'I received my learner agreement and understood what I sign.',
    ];

    public function __construct(private readonly DocumentRegister $register, private readonly AuditLogger $audit, private readonly LearnerNotices $notices) {}

    /** @return list<string> */
    public static function items(Tenant $tenant): array
    {
        $own = $tenant->settings['induction_items'] ?? null;

        return is_array($own) && $own !== [] ? array_values(array_map('strval', $own)) : self::DEFAULT_ITEMS;
    }

    /** @param list<string>|null $items null: back to the defaults */
    public static function setItems(Tenant $tenant, ?array $items): void
    {
        $clean = $items === null ? null : array_values(array_filter(array_map(fn (string $i) => trim($i), $items), fn (string $i) => $i !== ''));
        $tenant->settings = ['induction_items' => $clean === [] ? null : $clean] + $tenant->settings;
        $tenant->save();
    }

    /** 5c-3 (Srini): a learner signs the induction before starting, unless staff let them start first. */
    public static function blocks(Enrolment $e): bool
    {
        return $e->induction_waived_at === null && ! InductionRecord::query()->where('enrolment_id', $e->id)->exists();
    }

    /** 5c-3: staff let a learner start before signing (e.g. induction day is next week); the reason is audited. */
    public function waive(Enrolment $e, string $reason, User $staff): void
    {
        $e->update(['induction_waived_at' => now(), 'induction_waived_by' => $staff->id, 'induction_waived_reason' => mb_substr(trim($reason), 0, 300)]);
        $this->audit->record('induction.waived', $e, null, ['reason' => trim($reason)], $staff);
    }

    /** pending · learner_signed · complete */
    public static function status(?InductionRecord $r): string
    {
        return $r === null ? 'pending' : ($r->staff_signed_at === null ? 'learner_signed' : 'complete');
    }

    /**
     * The learner ticks every item and signs by typing their full name.
     *
     * @param  list<bool>  $ticks
     * @param  array<string, mixed>|null  $evidence  5c-S: the signing record
     */
    public function learnerSign(Tenant $tenant, Enrolment $e, array $ticks, string $typedName, ?string $ip, ?string $device, ?array $evidence = null): InductionRecord
    {
        if (InductionRecord::query()->where('enrolment_id', $e->id)->exists()) {
            throw ValidationException::withMessages(['induction' => 'You already signed your induction checklist.']);
        }
        $items = self::items($tenant);
        if (count($ticks) !== count($items) || in_array(false, $ticks, true)) {
            throw ValidationException::withMessages(['ticks' => 'Tick every item to confirm it was covered. If something was not covered, ask your facilitator before you sign.']);
        }
        $e->loadMissing('learner');
        $expected = Str::of($e->learner->fullName())->lower()->squish()->toString();
        if (Str::of($typedName)->lower()->squish()->toString() !== $expected) {
            throw ValidationException::withMessages(['name' => 'Type your full name exactly as it is on your learner profile: '.$e->learner->fullName().'.']);
        }
        $record = InductionRecord::query()->create([
            'enrolment_id' => $e->id, 'items' => array_map(fn (string $t) => ['text' => $t, 'ticked' => true], $items),
            'learner_name' => $e->learner->fullName(), 'learner_signed_at' => now(), 'learner_ip' => $ip,
            'learner_device' => $device === null ? null : Str::limit($device, 155, ''), 'learner_evidence' => $evidence,
        ]);
        $this->audit->record('induction.learner_signed', $e, null, ['items' => count($items)]);

        return $record;
    }

    /** The academy countersigns; the signed checklist is issued on the letterhead. */
    /** @param array<string, mixed>|null $evidence 5c-S: the signing record */
    public function countersign(Tenant $tenant, Enrolment $e, User $staff, ?array $evidence = null): InductionRecord
    {
        $record = InductionRecord::query()->where('enrolment_id', $e->id)->first();
        if ($record === null) {
            throw ValidationException::withMessages(['induction' => 'The learner has not signed their induction checklist yet.']);
        }
        if ($record->staff_signed_at !== null) {
            throw ValidationException::withMessages(['induction' => 'This induction checklist is already countersigned.']);
        }
        $record->fill(['staff_id' => $staff->id, 'staff_name' => $staff->name, 'staff_signed_at' => now(), 'staff_evidence' => $evidence])->save();
        $e->loadMissing(['learner', 'programme', 'cohort.centre']);
        $doc = $this->register->reserve($tenant, self::KIND, 'Induction checklist', $e, $e->cohort->centre_id, $staff);
        $pdf = PdfDocument::render('documents.induction', [
            'record' => $record, 'learner' => $e->learner, 'programme' => $e->programme, 'cohort' => $e->cohort, 'doc' => $doc,
            'lh' => Letterhead::for($tenant, $e->cohort->centre), 'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc)),
        ]);
        $this->register->seal($doc, $pdf, $staff, keep: true);
        $record->update(['issued_document_id' => $doc->id]);
        $this->audit->record('induction.countersigned', $e, null, ['document' => $doc->number], $staff);
        $this->notices->inductionReady($tenant, $e, $staff); // OB-17 (Varad #1): bell, SMS or WhatsApp, and email

        return $record;
    }
}
