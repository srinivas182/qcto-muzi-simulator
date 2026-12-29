<?php

declare(strict_types=1);

namespace App\Sites;

use App\Apply\ApplyId;
use App\Apply\Contracts;
use App\Apply\IdReader;
use App\Apply\Interviews;
use App\Audit\AuditLogger;
use App\Cohorts\Enrolments;
use App\Identity\PhoneNumber;
use App\Learners\IdNumbers;
use App\Learners\LearnerDirectory;
use App\Learners\SaIdNumber;
use App\Models\Application;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Interview;
use App\Models\Learner;
use App\Models\Opening;
use App\Models\Programme;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ApplicationReceived;
use App\Notifications\NewApplication;
use App\Tenancy\DomainService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Applications from a provider's public website (Sprint 10). Minimal data (POPIA), the ID number encrypted, and a
 * pipeline the provider works through: New → Contacted → Accepted / Waitlist / Declined. Accepting creates the
 * learner, enrols them in a class and sends the invitation in one step.
 */
final class Applications
{
    public const CONSENT_VERSION = '2026-12';

    /** Declined, waitlisted and untouched applications are deleted this long after the last change. */
    public const KEEP_MONTHS = 12;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LearnerDirectory $learners,
        private readonly Enrolments $enrolments,
        private readonly ProviderSite $site,
        private readonly ApplyId $ids,
    ) {}

    /**
     * Check a visitor's application. Returns the field errors in the visitor's words; [] when it is fine.
     *
     * @param  array<string, mixed>  $in
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public function check(array $in): array
    {
        $errors = [];
        $clean = [];
        $text = fn (string $k, int $max): string => mb_substr(trim(is_scalar($in[$k] ?? null) ? (string) $in[$k] : ''), 0, $max);
        foreach (['first_names', 'surname'] as $k) {
            $clean[$k] = $text($k, 120);
            if ($clean[$k] === '') {
                $errors[$k] = 'required';
            }
        }
        // OB-7: applying through a learnership opening's link: its programme, project and centre, while it is open.
        $opening = $text('opening', 80) !== '' ? Openings::bySlug($text('opening', 80)) : null;
        if ($text('opening', 80) !== '' && ($opening === null || ! $opening->taking())) {
            $errors['opening'] = 'opening_closed';
        }
        $taking = $opening !== null && $opening->taking() ? $opening : null;
        if ($taking !== null) {
            $clean['opening_id'] = $taking->id;
            $clean['project_id'] = $taking->project_id;
            if (filter_var($in['cv_share'] ?? false, FILTER_VALIDATE_BOOLEAN) && ($taking->company_id !== null || $taking->project_id !== null)) {
                $clean['cv_share_consent_at'] = now();
            }
        }
        $programme = Programme::query()->where('code', $taking?->programme->code ?? $text('programme', 20))->first();
        if ($programme === null || ! in_array($programme->code, $this->site->offered(), true)) {
            $errors['programme'] = 'programme';
        } else {
            $clean['programme_id'] = $programme->id;
        }
        $centre = $text('centre_id', 36) !== '' ? $text('centre_id', 36) : (string) ($taking->centre_id ?? '');
        if ($centre !== '') {
            if (Centre::query()->whereKey($centre)->exists()) {
                $clean['centre_id'] = $centre;
            } else {
                $errors['centre_id'] = 'centre';
            }
        }
        $type = $text('id_type', 10) === 'passport' ? 'passport' : 'sa_id';
        $checks = [];
        if ($type === 'sa_id') {
            // U7-3a: an SA ID comes only from the photo read on upload (sealed token); the names typed must match it.
            $scan = is_string($in['id_scan'] ?? null) ? ApplyId::fromToken((string) $in['id_scan']) : null;
            if ($scan === null) {
                $errors['id_number'] = 'id_scan';
            } elseif ($scan['id_number'] === null) {
                // 20 Dec 2026: the photo could not be read; the applicant typed the number (checked by its check digit).
                $number = preg_replace('/\D/', '', $text('id_number', 30)) ?? '';
                if (SaIdNumber::parse($number) === null) {
                    $errors['id_number'] = 'sa_id';
                } else {
                    $clean += ['id_type' => 'sa_id', 'id_document_path' => $scan['path']] + IdNumbers::protect('sa_id', $number);
                }
                $checks['id_read'] = false;
            } else {
                $clean += ['id_type' => 'sa_id', 'id_document_path' => $scan['path']] + IdNumbers::protect('sa_id', $scan['id_number']);
                $checks['id_read'] = true;
                if ($scan['surname'] !== null && $clean['surname'] !== '' && ! IdReader::sameName($clean['surname'], $scan['surname'])) {
                    $errors['surname'] = 'id_mismatch';
                }
                if ($scan['first_names'] !== null && $clean['first_names'] !== '') {
                    $onId = preg_split('/\s+/', $scan['first_names']) ?: [];
                    foreach (preg_split('/\s+/', $clean['first_names']) ?: [] as $word) {
                        if (! collect($onId)->contains(fn (string $n) => IdReader::sameName($word, $n))) {
                            $errors['first_names'] = 'id_mismatch';
                        }
                    }
                }
                $checks['names_match'] = ! isset($errors['surname']) && ! isset($errors['first_names']) && $scan['surname'] !== null;
            }
        } else {
            $number = IdNumbers::normalise($text('id_number', 30));
            if (preg_match('/^[A-Z0-9]{6,20}$/', $number) !== 1) {
                $errors['id_number'] = 'passport';
            } else {
                $clean += ['id_type' => 'passport'] + IdNumbers::protect('passport', $number);
            }
            $photo = $in['id_photo'] ?? null;
            $kept = ($in['kept']['id_photo'] ?? null) !== null && ! $photo instanceof UploadedFile; // OB-13: already uploaded
            if (! $kept && (! $photo instanceof UploadedFile || ApplyId::mime($photo) === null)) {
                $errors['id_photo'] = 'passport_photo';
            }
            $checks['id_read'] = false;
        }
        // U7-3a: a certified copy, if given, must be stamped within 6 months (3 to 6 months is flagged for the provider).
        $copy = $in['certified_copy'] ?? null;
        if (filter_var($in['certified_same'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            // 20 Dec 2026: the ID file already uploaded is the certified copy (no second upload); only its stamp date.
            $age = ApplyId::certifiedAge($text('certified_on', 10));
            if (in_array($age, ['ok', 'warn'], true)) {
                $checks['certified'] = $age;
                $clean['certified_on'] = $text('certified_on', 10);
                $clean['certified_same'] = true;
            } else {
                $errors['certified_on'] = $age;
            }
        } elseif ($copy instanceof UploadedFile || ($in['kept']['certified_copy'] ?? null) !== null) {
            $age = $copy instanceof UploadedFile && ApplyId::mime($copy) === null ? 'certified_type' : ApplyId::certifiedAge($text('certified_on', 10));
            if (in_array($age, ['ok', 'warn'], true)) {
                $checks['certified'] = $age;
                $clean['certified_on'] = $text('certified_on', 10);
            } else {
                $errors['certified_on'] = $age;
            }
        }
        // 20 Dec 2026: an optional CV (PDF or Word).
        $cv = $in['cv'] ?? null;
        if ($cv instanceof UploadedFile && ApplyId::cvMime($cv) === null) {
            $errors['cv'] = 'cv';
        }
        $clean['checks'] = $checks;
        // 21 Dec 2026: the form's country code (as at sign-in); a number typed with its own + keeps it.
        $cc = preg_replace('/\D/', '', $text('phone_cc', 5)) ?: '27';
        $typed = $text('phone', 20);
        $phone = PhoneNumber::normalise(str_starts_with($typed, '+') || $cc === '27' ? $typed : '+'.$cc.ltrim(preg_replace('/\D/', '', $typed) ?? '', '0'));
        if ($phone === null) {
            $errors['phone'] = 'phone';
        } else {
            $clean['phone'] = $phone;
        }
        $email = $text('email', 190);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'email';
        }
        $clean['email'] = $email === '' ? null : strtolower($email);
        $clean['start'] = $text('start', 40) ?: null;
        if ($clean['start'] !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean['start']) === 1 && $clean['start'] < today()->toDateString()) {
            $errors['start'] = 'start_past'; // 20 Dec 2026: the date picker offers today onwards
        }
        $grade = $text('highest_grade', 20);
        $clean['highest_grade'] = in_array($grade, ProviderSite::GRADES, true) ? $grade : null;
        $heard = $text('heard_from', 20);
        $clean['heard_from'] = in_array($heard, ProviderSite::HEARD, true) ? $heard : null;
        if (! filter_var($in['consent'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $errors['consent'] = 'consent';
        }

        return [$clean, $errors];
    }

    /**
     * @param  array<string, mixed>  $clean
     * @param  array<string, mixed>  $in  the raw input (U7-3a: its files are stored only once the application is valid)
     */
    public function submit(Tenant $tenant, array $clean, string $locale, array $in = [], ?string $ip = null): Application
    {
        $kept = $in['kept'] ?? []; // OB-13: files uploaded before the form came back with a mistake
        if (($clean['id_type'] ?? null) === 'passport' && ($in['id_photo'] ?? null) instanceof UploadedFile) {
            $clean['id_document_path'] = $this->ids->store($in['id_photo'], 'ids');
        } elseif (($clean['id_type'] ?? null) === 'passport' && isset($kept['id_photo']['path'])) {
            $clean['id_document_path'] = $kept['id_photo']['path'];
        }
        if (! empty($clean['certified_same']) && isset($clean['certified_on'], $clean['id_document_path'])) {
            $clean['certified_copy_path'] = $clean['id_document_path'];
        } elseif (isset($clean['certified_on']) && ($in['certified_copy'] ?? null) instanceof UploadedFile) {
            $clean['certified_copy_path'] = $this->ids->store($in['certified_copy'], 'certified');
        } elseif (isset($clean['certified_on'], $kept['certified_copy']['path'])) {
            $clean['certified_copy_path'] = $kept['certified_copy']['path'];
        }
        unset($clean['certified_same']);
        if (($in['cv'] ?? null) instanceof UploadedFile && ($mime = ApplyId::cvMime($in['cv'])) !== null) {
            $clean['cv_path'] = $this->ids->store($in['cv'], 'cv', $mime);
        } elseif (isset($kept['cv']['path'])) {
            $clean['cv_path'] = $kept['cv']['path'];
        }
        $clean['checks'] = ($clean['checks'] ?? []) + ['existing_learner' => Learner::query()->withoutGlobalScope('centre')->where('id_number_hash', $clean['id_number_hash'])->exists()];
        $clean['submitted_ip'] = $ip;
        // The same person applying twice for the same programme updates their open application instead of adding one.
        $open = Application::query()->withoutGlobalScope('centre')->where('id_number_hash', $clean['id_number_hash'])->where('programme_id', $clean['programme_id'])
            ->whereIn('status', ['new', 'contacted', 'waitlist'])->first();
        $app = DB::transaction(function () use ($open, $clean, $locale): Application {
            $data = $clean + ['locale' => $locale, 'consent_version' => self::CONSENT_VERSION];
            if ($open !== null) {
                $open->fill($data)->save();

                return $open;
            }

            return Application::query()->create($data + ['status' => 'new']);
        });
        $this->audit->record($open === null ? 'applications.received' : 'applications.updated', $app, null, ['programme' => $app->programme->code]);
        try {
            if ($app->email !== null) {
                Notification::route('mail', $app->email)->notify(new ApplicationReceived($tenant->name, $app->first_names, $app->programme->title, $locale));
            }
            if ($open === null) {
                $url = 'https://'.DomainService::primaryHost($tenant).'/admin/applications';
                $admins = User::query()->where('tenant_id', $tenant->id)->where('status', User::STATUS_ACTIVE)->whereNotNull('email')->get()
                    ->filter(fn (User $u) => $u->hasPermission('learners.manage'));
                Notification::send($admins, new NewApplication($tenant->name, $app->first_names.' '.$app->surname, $app->programme->title, $url));
            }
        } catch (Throwable $e) {
            report($e); // the application is saved; a mail problem must not lose it
        }

        return $app;
    }

    /**
     * @param  array{status?: string|null, q?: string|null, programme?: string|null, opening?: string|null, project?: string|null}  $filter
     * @return array{data: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function list(array $filter): array
    {
        $q = Application::query()->with('programme:id,code,title', 'centre:id,name')->latest();
        if (in_array($filter['status'] ?? null, Application::STATUSES, true)) {
            $q->where('status', $filter['status']);
        }
        if (($filter['programme'] ?? '') !== '') {
            $q->whereHas('programme', fn ($p) => $p->where('code', $filter['programme']));
        }
        if (($filter['opening'] ?? '') !== '') { // OB-7: one learnership opening's applicants
            $q->where('opening_id', $filter['opening']);
        }
        if (($filter['project'] ?? '') !== '') {
            $q->where('project_id', $filter['project']);
        }
        $term = trim((string) ($filter['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($term)).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(first_names || \' \' || surname) like ?', [$like])->orWhere('phone', 'like', $like)->orWhere('id_last4', $term));
        }
        /** @var Collection<int, Application> $rows */
        $rows = $q->limit(500)->get();
        $counts = Application::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();

        return ['data' => $rows->map(fn (Application $a) => self::present($a))->values()->all(), 'counts' => array_merge(array_fill_keys(Application::STATUSES, 0), $counts)];
    }

    public function move(Application $app, string $status, ?string $note, User $actor): Application
    {
        if (! in_array($status, ['new', 'contacted', 'waitlist', 'declined'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose New, Contacted, Waitlist or Declined. Use Accept to enrol.']);
        }
        if ($app->status === 'accepted') {
            throw ValidationException::withMessages(['status' => 'This applicant is already enrolled.']);
        }
        $from = $app->status;
        $app->fill(['status' => $status, 'note' => $note ?? $app->note, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        if ($from !== $status) {
            $this->audit->record('applications.moved', $app, null, ['from' => $from, 'to' => $status], $actor);
        }

        return $app;
    }

    /**
     * Accept into a class: the learner record (or the existing one with this ID number), the enrolment, and the
     * invitation to set up their account. Returns the invitation link so staff can also send it by WhatsApp.
     *
     * @return array{application: Application, learner_id: string, invite_url: string|null, contract_id: string|null, contract_missing: list<string>}
     */
    public function accept(Tenant $tenant, Application $app, Cohort $cohort, User $actor): array
    {
        if ($app->status === 'accepted') {
            throw ValidationException::withMessages(['application' => 'This applicant is already enrolled.']);
        }
        if ($cohort->programme_id !== $app->programme_id) {
            throw ValidationException::withMessages(['cohort_id' => 'Choose a class for the programme they applied for.']);
        }
        $learner = Learner::query()->withoutGlobalScope('centre')->where('id_number_hash', $app->id_number_hash)->first();
        if ($learner === null) {
            $learner = $this->learners->create($tenant, [
                'first_names' => $app->first_names, 'surname' => $app->surname, 'id_type' => $app->id_type,
                'id_number' => IdNumbers::reveal($app->id_number_encrypted), 'phone' => $app->phone, 'email' => $app->email,
                'home_language' => in_array($app->locale, Learner::LANGUAGES, true) ? $app->locale : null,
            ], $actor, false);
        }
        $result = $this->enrolments->enrol($tenant, $cohort, [$learner->id], $actor);
        $enrolment = $result['enrolled'][0] ?? null;
        if ($enrolment === null && ! str_starts_with((string) ($result['skipped'][0]['reason'] ?? ''), 'Already enrolled on this programme.')) {
            throw ValidationException::withMessages(['cohort_id' => $result['skipped'][0]['reason'] ?? 'They could not be added to this class.']);
        }
        // U7-3c: in a SETA project the learner is invited only once the contract is signed by everyone.
        $contract = null;
        $missing = [];
        if ($cohort->project_id !== null && $enrolment !== null) {
            $appointed = Interview::query()->where('application_id', $app->id)->where('outcome', 'appointed')->whereNotNull('company_id')->latest()->value('company_id');
            if ($appointed !== null && $enrolment->company_id === null) {
                $enrolment->update(['company_id' => $appointed]); // appointed at interview by this company (U7-3b)
            }
            $enrolment->update(['contract_status' => 'pending']);
            try {
                $contract = app(Contracts::class)->start($tenant, $enrolment, $actor)->id;
            } catch (ValidationException $e) {
                $missing = (array) ($e->errors()['missing'] ?? []);
            }
        }
        $invite = $cohort->project_id === null && $learner->user_id === null ? $this->learners->invite($tenant, $learner, $actor)['url'] : null;
        $app->fill(['status' => 'accepted', 'learner_id' => $learner->id, 'enrolment_id' => $enrolment?->id, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        $this->audit->record('applications.accepted', $app, null, ['cohort' => $cohort->name], $actor);

        return ['application' => $app, 'learner_id' => $learner->id, 'invite_url' => $invite, 'contract_id' => $contract, 'contract_missing' => $missing];
    }

    /** POPIA: applications that did not become learners are not kept forever. */
    public function purge(): int
    {
        $old = Application::query()->where('status', '!=', 'accepted')->where('updated_at', '<', now()->subMonths(self::KEEP_MONTHS))->get();
        foreach ($old as $a) {
            Storage::disk('local')->delete(array_filter([$a->id_document_path, $a->certified_copy_path, $a->cv_path])); // OB-13: the CV too
        }
        // U7-3a: ID photos read but never used in an application are deleted after 2 days.
        $kept = Application::query()->whereNotNull('id_document_path')->pluck('id_document_path')
            ->merge(Application::query()->whereNotNull('certified_copy_path')->pluck('certified_copy_path'))
            ->merge(Application::query()->whereNotNull('cv_path')->pluck('cv_path'))->all();
        // OB-13: files kept for a form that came back with a mistake and was never sent are deleted too.
        foreach ([...Storage::disk('local')->files('applications/ids'), ...Storage::disk('local')->files('applications/kept')] as $file) {
            if (! in_array($file, $kept, true) && Storage::disk('local')->lastModified($file) < now()->subDays(2)->getTimestamp()) {
                Storage::disk('local')->delete($file);
            }
        }

        return Application::query()->whereIn('id', $old->pluck('id'))->delete();
    }

    /** @return array<string, mixed> */
    public static function present(Application $a): array
    {
        return [
            'id' => $a->id, 'ref' => strtoupper(substr(str_replace('-', '', $a->id), -6)), 'status' => $a->status, 'first_names' => $a->first_names, 'surname' => $a->surname, // ref (20 Dec 2026): as on the thank-you page
            'id_type' => $a->id_type, 'id_last4' => $a->id_last4, 'phone' => $a->phone, 'email' => $a->email,
            'programme' => ['code' => $a->programme->code, 'title' => $a->programme->title], 'centre' => $a->centre?->name,
            'start' => $a->start, 'highest_grade' => $a->highest_grade, 'heard_from' => $a->heard_from, 'locale' => $a->locale,
            'note' => $a->note, 'learner_id' => $a->learner_id, 'created_at' => $a->created_at->toIso8601String(),
            // U7-3a: what the provider can rely on.
            'checks' => $a->checks ?? [], 'has_id_document' => $a->id_document_path !== null, 'has_certified_copy' => $a->certified_copy_path !== null,
            'certified_same' => $a->certified_copy_path !== null && $a->certified_copy_path === $a->id_document_path, 'has_cv' => $a->cv_path !== null, // 20 Dec 2026
            'certified_on' => $a->certified_on?->toDateString(),
            // OB-7: the learnership opening it came through, and whether the CV may go to the host company.
            'opening' => $a->opening_id === null ? null : (($op = Opening::query()->with('project')->find($a->opening_id)) === null ? null : ['id' => $op->id, 'title' => $op->title, 'project' => $op->project?->name]),
            'cv_shared' => $a->cv_share_consent_at !== null && $a->cv_path !== null,
            'interview' => ($i = Interview::query()->with(['slot', 'company', 'notes.author', 'notes.company'])->where('application_id', $a->id)->where('status', '!=', 'cancelled')->latest()->first()) === null ? null
                : ['status' => $i->status, 'outcome' => $i->outcome, 'company' => $i->company?->name, 'starts_at' => $i->slot?->starts_at->toIso8601String(),
                    'screening' => $i->screening !== null ? $i->screening['score'].'/'.$i->screening['of'] : null, // U7-3b
                    'id' => $i->id, 'notes' => $notes = Interviews::notes($i, null, is_string(auth()->id()) ? (string) auth()->id() : null), 'average' => Interviews::average($notes)], // OB-5
        ];
    }
}
