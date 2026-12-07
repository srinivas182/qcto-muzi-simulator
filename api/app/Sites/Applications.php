<?php

declare(strict_types=1);

namespace App\Sites;

use App\Audit\AuditLogger;
use App\Cohorts\Enrolments;
use App\Identity\PhoneNumber;
use App\Learners\IdNumbers;
use App\Learners\LearnerDirectory;
use App\Learners\SaIdNumber;
use App\Models\Application;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Learner;
use App\Models\Programme;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ApplicationReceived;
use App\Notifications\NewApplication;
use App\Tenancy\DomainService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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
        $programme = Programme::query()->where('code', $text('programme', 20))->first();
        if ($programme === null || ! in_array($programme->code, $this->site->offered(), true)) {
            $errors['programme'] = 'programme';
        } else {
            $clean['programme_id'] = $programme->id;
        }
        $centre = $text('centre_id', 36);
        if ($centre !== '') {
            if (Centre::query()->whereKey($centre)->exists()) {
                $clean['centre_id'] = $centre;
            } else {
                $errors['centre_id'] = 'centre';
            }
        }
        $type = $text('id_type', 10) === 'passport' ? 'passport' : 'sa_id';
        $number = IdNumbers::normalise($text('id_number', 30));
        if ($type === 'sa_id' ? SaIdNumber::parse($number) === null : preg_match('/^[A-Z0-9]{6,20}$/', $number) !== 1) {
            $errors['id_number'] = $type === 'sa_id' ? 'sa_id' : 'passport';
        } else {
            $clean += ['id_type' => $type] + IdNumbers::protect($type, $number);
        }
        $phone = PhoneNumber::normalise($text('phone', 20));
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
        $grade = $text('highest_grade', 20);
        $clean['highest_grade'] = in_array($grade, ProviderSite::GRADES, true) ? $grade : null;
        $heard = $text('heard_from', 20);
        $clean['heard_from'] = in_array($heard, ProviderSite::HEARD, true) ? $heard : null;
        if (! filter_var($in['consent'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $errors['consent'] = 'consent';
        }

        return [$clean, $errors];
    }

    /** @param array<string, mixed> $clean */
    public function submit(Tenant $tenant, array $clean, string $locale): Application
    {
        // The same person applying twice for the same programme updates their open application instead of adding one.
        $open = Application::query()->where('id_number_hash', $clean['id_number_hash'])->where('programme_id', $clean['programme_id'])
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
     * @param  array{status?: string|null, q?: string|null, programme?: string|null}  $filter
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
     * @return array{application: Application, learner_id: string, invite_url: string|null}
     */
    public function accept(Tenant $tenant, Application $app, Cohort $cohort, User $actor): array
    {
        if ($app->status === 'accepted') {
            throw ValidationException::withMessages(['application' => 'This applicant is already enrolled.']);
        }
        if ($cohort->programme_id !== $app->programme_id) {
            throw ValidationException::withMessages(['cohort_id' => 'Choose a class for the programme they applied for.']);
        }
        $learner = Learner::query()->where('id_number_hash', $app->id_number_hash)->first();
        if ($learner === null) {
            $learner = $this->learners->create($tenant, [
                'first_names' => $app->first_names, 'surname' => $app->surname, 'id_type' => $app->id_type,
                'id_number' => IdNumbers::reveal($app->id_number_encrypted), 'phone' => $app->phone, 'email' => $app->email,
                'home_language' => in_array($app->locale, Learner::LANGUAGES, true) ? $app->locale : null,
            ], $actor, false);
        }
        $result = $this->enrolments->enrol($tenant, $cohort, [$learner->id], $actor);
        $enrolment = $result['enrolled'][0] ?? null;
        if ($enrolment === null && ($result['skipped'][0]['reason'] ?? '') !== 'Already enrolled on this programme.') {
            throw ValidationException::withMessages(['cohort_id' => $result['skipped'][0]['reason'] ?? 'They could not be added to this class.']);
        }
        $invite = $learner->user_id === null ? $this->learners->invite($tenant, $learner, $actor)['url'] : null;
        $app->fill(['status' => 'accepted', 'learner_id' => $learner->id, 'enrolment_id' => $enrolment?->id, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        $this->audit->record('applications.accepted', $app, null, ['cohort' => $cohort->name], $actor);

        return ['application' => $app, 'learner_id' => $learner->id, 'invite_url' => $invite];
    }

    /** POPIA: applications that did not become learners are not kept forever. */
    public function purge(): int
    {
        return Application::query()->where('status', '!=', 'accepted')->where('updated_at', '<', now()->subMonths(self::KEEP_MONTHS))->delete();
    }

    /** @return array<string, mixed> */
    public static function present(Application $a): array
    {
        return [
            'id' => $a->id, 'status' => $a->status, 'first_names' => $a->first_names, 'surname' => $a->surname,
            'id_type' => $a->id_type, 'id_last4' => $a->id_last4, 'phone' => $a->phone, 'email' => $a->email,
            'programme' => ['code' => $a->programme->code, 'title' => $a->programme->title], 'centre' => $a->centre?->name,
            'start' => $a->start, 'highest_grade' => $a->highest_grade, 'heard_from' => $a->heard_from, 'locale' => $a->locale,
            'note' => $a->note, 'learner_id' => $a->learner_id, 'created_at' => $a->created_at->toIso8601String(),
        ];
    }
}
