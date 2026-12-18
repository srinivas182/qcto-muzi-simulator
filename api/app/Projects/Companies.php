<?php

declare(strict_types=1);

namespace App\Projects;

use App\Audit\AuditLogger;
use App\Identity\InvitationService;
use App\Identity\Messaging\SmsChannel;
use App\Models\Company;
use App\Models\CompanyAccess;
use App\Models\Enrolment;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workplace;
use App\Notifications\InvitationLink;
use App\Workplace\Logbook;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * U7-2b (Srini, 18 Dec 2026): contracting companies on SETA projects. The provider records the company, adds it to
 * a project, puts learners with it, and invites a company contact whose access ends on a date. The contact sees
 * only that company's learners on that project and places them with a workplace and mentor.
 */
final class Companies
{
    public function __construct(
        private readonly InvitationService $invitations,
        private readonly SmsChannel $sms,
        private readonly AuditLogger $audit,
        private readonly Logbook $logbook,
    ) {}

    /** @param array<string, mixed> $data */
    public function save(?Company $company, array $data, User $actor): Company
    {
        $fields = array_intersect_key($data, array_flip(['name', 'registration_number', 'sdl_number', 'address', 'contact_name', 'contact_phone', 'contact_email']));
        $company === null ? $company = Company::query()->create($fields) : $company->update($fields);
        $this->audit->record('company.saved', $company, null, ['name' => $company->name], $actor);

        return $company;
    }

    public function attach(Project $project, Company $company, User $actor): void
    {
        $project->companies()->syncWithoutDetaching([$company->id => ['tenant_id' => $project->tenant_id]]);
        $this->audit->record('project.company_added', $project, null, ['company' => $company->id], $actor);
    }

    /** Put a learner on the project with a company (or with none). */
    public function assignLearner(Enrolment $enrolment, ?Company $company, User $actor): Enrolment
    {
        $project = $enrolment->cohort->project_id;
        if ($company !== null && ($project === null || ! DB::table('project_companies')->where('project_id', $project)->where('company_id', $company->id)->exists())) {
            throw ValidationException::withMessages(['company_id' => 'Add the company to this learner\'s project first.']);
        }
        $enrolment->update(['company_id' => $company?->id]);
        $this->audit->record('project.learner_company', $enrolment, null, ['company' => $company?->id], $actor);

        return $enrolment;
    }

    /**
     * Invite a company contact to one project, until an end date (the project's end by default).
     *
     * @return array{access: CompanyAccess, url: string, channel: string}
     */
    public function invite(Tenant $tenant, Project $project, Company $company, string $name, ?string $phone, ?string $email, ?string $endsOn, User $actor): array
    {
        if (! $project->companies()->where('companies.id', $company->id)->exists()) {
            throw ValidationException::withMessages(['company_id' => 'Add the company to the project first.']);
        }
        $ends = $endsOn !== null ? Carbon::parse($endsOn) : $project->ends_on;
        if ($ends->lt(today())) {
            throw ValidationException::withMessages(['ends_on' => 'The end date must be today or later.']);
        }
        $created = $this->invitations->create($tenant, $name, 'company_contact', $phone, $email, $actor);
        $access = CompanyAccess::query()->create(['company_id' => $company->id, 'project_id' => $project->id, 'invitation_id' => $created['invitation']->id,
            'name' => $name, 'ends_on' => $ends, 'created_by' => $actor->id]);
        $channel = 'link';
        try {
            $text = "{$tenant->name}: you are invited to see {$company->name}'s learners on {$project->name} until {$ends->format('j M Y')}.";
            if ($created['invitation']->phone !== null && $this->sms->isConfigured()) {
                $this->sms->sendText($created['invitation']->phone, "{$text} Join here: {$created['url']}");
                $channel = 'sms';
            } elseif ($created['invitation']->email !== null) {
                Notification::route('mail', $created['invitation']->email)->notify(new InvitationLink($tenant->name, $created['url']));
                $channel = 'email';
            }
        } catch (Throwable $e) {
            report($e);
        }
        $this->audit->record('company.access_invited', $access, null, ['company' => $company->id, 'project' => $project->id, 'ends_on' => $ends->toDateString(), 'channel' => $channel], $actor);

        return ['access' => $access, 'url' => $created['url'], 'channel' => $channel];
    }

    public function extend(CompanyAccess $access, string $endsOn, User $actor): CompanyAccess
    {
        $access->update(['ends_on' => $endsOn, 'warned_at' => null, 'revoked_at' => null]);
        $this->audit->record('company.access_extended', $access, null, ['ends_on' => $endsOn], $actor);

        return $access;
    }

    public function end(CompanyAccess $access, User $actor): CompanyAccess
    {
        $access->update(['revoked_at' => now()]);
        if ($access->invitation_id !== null) {
            Invitation::query()->whereKey($access->invitation_id)->whereNull('accepted_at')->update(['revoked_at' => now()]);
        }
        $this->audit->record('company.access_ended', $access, null, [], $actor);

        return $access;
    }

    /** Called when an invitation is accepted: the new account takes its company access. */
    public static function linkAccount(Invitation $invitation, User $user): void
    {
        CompanyAccess::query()->where('invitation_id', $invitation->id)->whereNull('user_id')->update(['user_id' => $user->id]);
    }

    /**
     * A company contact's open accesses (or a clear refusal when every one has ended).
     *
     * @return Collection<int, CompanyAccess>
     */
    public function openFor(User $user): Collection
    {
        $all = CompanyAccess::query()->with(['company', 'project'])->where('user_id', $user->id)->get();
        $open = $all->filter(fn (CompanyAccess $a) => $a->isOpen())->values();
        if ($open->isEmpty() && $all->isNotEmpty()) {
            $last = $all->max(fn (CompanyAccess $a) => $a->revoked_at?->toDateString() ?? $a->ends_on->toDateString());
            throw new AuthorizationException("Your access ended on {$last}. Ask the training provider to extend it.");
        }

        return $open;
    }

    public function accessFor(User $user, Project $project): CompanyAccess
    {
        return $this->openFor($user)->first(fn (CompanyAccess $a) => $a->project_id === $project->id)
            ?? throw new AuthorizationException('You do not have access to this project.');
    }

    /**
     * The company's learners on the project, with placement and mentor. Seen by the company contact.
     *
     * @return array<string, mixed>
     */
    public function portal(CompanyAccess $access, User $viewer): array
    {
        $project = $access->project;
        $enrolments = Enrolment::query()->with(['learner', 'cohort.centre'])->where('company_id', $access->company_id)
            ->whereIn('cohort_id', $project->cohorts()->select('id'))->whereIn('status', Enrolment::CURRENT)->get();
        $workplaces = Workplace::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->orderByDesc('starts_on')->get()->unique('enrolment_id')->keyBy('enrolment_id');
        $loads = $workplaces->groupBy('mentor_phone')->map->count();
        $this->audit->record('company.viewed', $access, null, ['learners' => $enrolments->count()], $viewer);

        return [
            'access' => ['id' => $access->id, 'ends_on' => $access->ends_on->toDateString(), 'days_left' => (int) today()->diffInDays($access->ends_on, false)],
            'company' => ['id' => $access->company->id, 'name' => $access->company->name],
            'project' => ['id' => $project->id, 'name' => $project->name, 'funding_seta' => $project->funding_seta, 'mentor_ratio' => $project->mentor_ratio],
            'learners' => $enrolments->map(function (Enrolment $e) use ($workplaces, $loads, $project): array {
                $w = $workplaces->get($e->id);

                return ['enrolment_id' => $e->id, 'name' => $e->learner->fullName(), 'class' => $e->cohort->name, 'centre' => $e->cohort->centre->name, 'status' => $e->status,
                    'placement' => $w === null ? null : ['site' => $w->site, 'mentor_name' => $w->mentor_name, 'mentor_phone' => $w->mentor_phone, 'starts_on' => $w->starts_on->toDateString(),
                        'mentor_over' => ($loads[$w->mentor_phone] ?? 0) > $project->mentor_ratio]];
            })->sortBy('name')->values()->all(),
        ];
    }

    /**
     * The company places one of its learners: workplace site, mentor and start date. Warns when the mentor would
     * have more learners than the project allows.
     *
     * @param  array{site?: string|null, mentor_name: string, mentor_phone: string, starts_on: string}  $input
     * @return array{warning: string|null}
     */
    public function place(CompanyAccess $access, Enrolment $enrolment, array $input, User $actor): array
    {
        if ($enrolment->company_id !== $access->company_id || $enrolment->cohort->project_id !== $access->project_id) {
            throw new AuthorizationException('This learner is not with your company on this project.');
        }
        $w = $this->logbook->place($enrolment, ['employer' => $access->company->name, 'site' => $input['site'] ?? null, 'mentor_name' => $input['mentor_name'],
            'mentor_phone' => $input['mentor_phone'], 'starts_on' => $input['starts_on']], $actor);
        $w->update(['company_id' => $access->company_id]);
        $others = Workplace::query()->where('mentor_phone', $w->mentor_phone)->whereIn('enrolment_id', Enrolment::query()->whereIn('cohort_id', $access->project->cohorts()->select('id'))
            ->whereIn('status', Enrolment::CURRENT)->select('id'))->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->distinct()->count('enrolment_id');
        $warning = $others > $access->project->mentor_ratio
            ? "{$w->mentor_name} now mentors {$others} learners on this project; the limit is {$access->project->mentor_ratio}. Add another mentor if you can."
            : null;

        return ['warning' => $warning];
    }

    /**
     * Accesses ending within 14 days, not yet warned (for the daily reminders).
     *
     * @return Collection<int, CompanyAccess>
     */
    public function endingSoon(): Collection
    {
        return CompanyAccess::query()->with(['company', 'project'])->whereNull('revoked_at')->whereNull('warned_at')
            ->whereBetween('ends_on', [today(), today()->addDays(14)])->get();
    }
}
