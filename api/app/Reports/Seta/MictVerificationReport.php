<?php

declare(strict_types=1);

namespace App\Reports\Seta;

use App\Audit\AuditLogger;
use App\Documents\DocxWriter;
use App\Learners\IdNumbers;
use App\Models\AssessmentDecision;
use App\Models\AttendanceSession;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Moderation;
use App\Models\PractitionerRegistration;
use App\Models\Programme;
use App\Models\Project;
use App\Models\QualificationRef;
use App\Models\Tenant;
use App\Models\User;
use App\Programmes\UnitStandards;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * SF-4a-4: the provider's part of MICT SETA's exit verification report as a Word file the moderator completes:
 * the provider and programme details (MICT's pages 1–2), the advisor's outcome table left blank, the provider
 * checklist answered from records where they answer it, the 25% sample and the full learner list (sample highlighted).
 * Facts only come from records; anything the records cannot answer stays blank for the provider or advisor.
 */
final class MictVerificationReport
{
    public const SAMPLE = 0.25;

    public const FOOTER = 'Developed and Maintained by Mayura Consultancy Services (https://www.mayuraconsultancy.com)';

    public function __construct(private readonly UnitStandards $unitStandards, private readonly AuditLogger $audit) {}

    /** @return array{learners: int, sample: int, moderated_in_sample: int, assessors: list<array{name: string, number: string|null}>, moderators: list<array{name: string, number: string|null}>} */
    public function summary(Cohort $cohort): array
    {
        $f = $this->facts($cohort);

        return ['learners' => count($f['learners']), 'sample' => count($f['sample']), 'moderated_in_sample' => count(array_intersect($f['sample'], $f['moderated'])),
            'assessors' => $f['assessors'], 'moderators' => $f['moderators']];
    }

    /** @return array{assessors: list<string>, moderators: list<string>} who assessed and who moderated on this class */
    public function peopleIds(Cohort $cohort): array
    {
        $ids = Enrolment::query()->where('cohort_id', $cohort->id)->whereNotIn('status', [Enrolment::WITHDRAWN, Enrolment::NO_SHOW])->pluck('id');

        return [
            'assessors' => AssessmentDecision::query()->whereIn('enrolment_id', $ids)->whereNull('withdrawn_at')->distinct()->pluck('assessor_id')->map(fn ($v) => (string) $v)->values()->all(),
            'moderators' => Moderation::query()->whereIn('enrolment_id', $ids)->whereIn('status', ['agreed', 'sent_back'])->whereNotNull('moderator_id')->distinct()->pluck('moderator_id')->map(fn ($v) => (string) $v)->values()->all(),
        ];
    }

    public function docx(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $f = $this->facts($cohort);
        $centre = Centre::query()->find($cohort->centre_id);
        $provider = $tenant->legal_name !== null && $tenant->legal_name !== '' ? $tenant->legal_name : $tenant->name;
        $address = $centre->address ?? implode(', ', array_filter(array_map('strval', $tenant->address ?? [])));
        $names = fn (array $people) => implode('; ', array_column($people, 'name'));
        $numbers = fn (array $people) => implode('; ', array_map(fn (array $p) => $p['number'] ?? '(not recorded)', $people));
        $type = match ($f['project']?->type) {
            'learnership' => 'Learnership', 'skills_programme' => 'Skills Programme', default => 'Qualification'
        };

        $blocks = [
            ['type' => 'title', 'text' => 'Exit verification report: MICT SETA'],
            ['type' => 'note', 'text' => "Prepared by {$provider} from its records on ".now()->timezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('Y/m/d').' for the MICT advisor. Blank cells are for the provider or the advisor to complete.'],
            ['type' => 'heading', 'text' => '1. Provider details'],
            ['type' => 'table', 'widths' => [4200, 5400], 'rows' => [
                ['Item', 'Details'],
                ['Type of Verification:', 'Exit'],
                ['Provider Accreditation No:', (string) $tenant->accreditation_number],
                ['Name of Provider being Verified:', $provider],
                ['Name of Host Company (if applicable):', $f['hosts']],
                ['Provider Location:', (string) ($centre->name ?? '')],
                ['Provider Representative’s Name:', $actor->name],
                ['Representative’s Position:', ''],
                ['Representative’s Contact number:', (string) ($centre->phone ?? $tenant->contact_phone ?? '')],
                ['Representative’s email address:', (string) ($centre->email ?? $tenant->contact_email ?? '')],
                ['Physical Address (where Verification is to take place):', $address],
                ['Learnership / Qualification / Skills Programme:', $type],
                ['Title', $f['title']],
                ['SAQA ID / Registration No.:', $f['saqa_id']],
                ['Total No. Unit Standards in Programme:', (string) $f['us_count']],
                ['NQF Level:', $f['nqf_level']],
                ['NQF Credits:', $f['credits']],
                ['List of electives covered in the case of a full qualification:', ''],
                ['No. of Learners started:', (string) count($f['learners'])],
                ['No. of Learners completed:', (string) $f['completed']],
                ['No of Learners (Certificate):', ''],
                ['No of Learners (Statement of Results):', (string) $f['sor']],
                ['Assessor Name:', $names($f['assessors'])],
                ['Assessor Registration Number:', $numbers($f['assessors'])],
                ['Assessment Dates:', $f['assessment_dates']],
                ['Internal Moderator Name:', $names($f['moderators'])],
                ['Internal Registration Number:', $numbers($f['moderators'])],
                ['Internal Moderation Dates:', $f['moderation_dates']],
            ]],
            ['type' => 'heading', 'text' => '2. Verification outcome (advisor to complete)'],
            ['type' => 'table', 'widths' => [4200, 5400], 'rows' => [
                ['Item', 'Details'], ['Advisor Name:', ''], ['Verification Method (retrospective, active):', ''], ['Date of verification:', ''],
                ['Date of report:', ''], ['Outcome (Upheld / Not Upheld):', ''], ['Follow-up required:', ''],
            ]],
            ['type' => 'heading', 'text' => '3. Verification checklist (provider and internal moderator)'],
            ['type' => 'note', 'text' => 'Answers marked from records can be checked against the documents named. Evidence will be required during the verification session.'],
            ['type' => 'table', 'widths' => [4400, 700, 700, 3800], 'rows' => array_merge([['Question', 'Yes', 'No', 'Internal moderator’s comments']], $this->checklist($f))],
            ['type' => 'heading', 'text' => '4. Sample for verification ('.count($f['sample']).' of '.count($f['learners']).' learners, at least 25%)'],
            ['type' => 'table', 'widths' => [2800, 2800, 2400, 1600], 'rows' => array_merge([['Surname', 'Name', 'ID number', 'Internally moderated']],
                array_map(fn (string $id) => [$f['learners'][$id]['surname'], $f['learners'][$id]['name'], $f['learners'][$id]['id'], in_array($id, $f['moderated'], true) ? 'Yes' : 'No'], $f['sample']))],
            ['type' => 'heading', 'text' => '5. List of learners under the scope of this verification'],
            ['type' => 'note', 'text' => 'Samples selected for exit verification are highlighted.'],
        ];
        $rows = [['No.', 'Surname', 'Name', 'ID Number', 'Result']];
        $highlight = [];
        $i = 0;
        foreach ($f['learners'] as $id => $l) {
            $i++;
            $rows[] = [(string) $i, $l['surname'], $l['name'], $l['id'], $l['result']];
            if (in_array($id, $f['sample'], true)) {
                $highlight[] = $i;
            }
        }
        $blocks[] = ['type' => 'table', 'widths' => [700, 2600, 2600, 2300, 1400], 'rows' => $rows, 'highlight' => $highlight];
        $blocks[] = ['type' => 'heading', 'text' => '6. Approval'];
        $blocks[] = ['type' => 'para', 'text' => 'The signing of this report constitutes the acceptance of all findings indicated.'];
        $blocks[] = ['type' => 'table', 'widths' => [2400, 2800, 2600, 1800], 'rows' => [['Position', 'Name & Surname', 'Signature', 'Date'],
            ['Moderator', '', '', ''], ['Skills Development Provider', '', '', ''], ['Skills Advisor', '', '', ''], ['Regional Manager', '', '', '']]];
        $blocks[] = ['type' => 'note', 'text' => 'Contains ID numbers: keep it safe and share it only with MICT SETA (POPIA).'];

        $file = (string) tempnam(sys_get_temp_dir(), 'vrep');
        DocxWriter::write($file, $blocks, self::FOOTER);
        $bytes = (string) file_get_contents($file);
        @unlink($file);
        $this->audit->record('seta.mict_verification_report_exported', $cohort, null, ['learners' => count($f['learners']), 'sample' => count($f['sample'])], $actor);

        return $bytes;
    }

    /**
     * @return array{learners: array<string, array{surname: string, name: string, id: string, result: string}>, sample: list<string>, moderated: list<string>,
     *   assessors: list<array{name: string, number: string|null, sla: bool, in_date: bool}>, moderators: list<array{name: string, number: string|null, sla: bool, in_date: bool}>,
     *   completed: int, sor: int, assessed: int, title: string, saqa_id: string, nqf_level: string, credits: string, us_count: int,
     *   assessment_dates: string, moderation_dates: string, hosts: string, project: Project|null, attendance_recent: bool}
     */
    private function facts(Cohort $cohort): array
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->whereNotIn('status', [Enrolment::WITHDRAWN, Enrolment::NO_SHOW])->get()
            ->sortBy(fn (Enrolment $e) => mb_strtolower($e->learner->surname.' '.$e->learner->first_names))->values();
        $ids = $enrolments->pluck('id')->all();
        $decisions = AssessmentDecision::query()->whereIn('enrolment_id', $ids)->whereNull('withdrawn_at')->get();
        $moderations = Moderation::query()->whereIn('enrolment_id', $ids)->whereIn('status', ['agreed', 'sent_back'])->whereNotNull('decided_at')->get();
        $moderated = $moderations->pluck('enrolment_id')->unique()->values()->all();

        $learners = [];
        foreach ($enrolments as $e) {
            $learners[$e->id] = ['surname' => $e->learner->surname, 'name' => $e->learner->first_names, 'id' => IdNumbers::reveal($e->learner->id_number_encrypted),
                'result' => filled($e->sor_number) ? 'C' : ($e->status === Enrolment::COMPLETED ? 'NYC' : 'In progress')];
        }

        $programme = Programme::query()->find($cohort->programme_id);
        // MICT's legacy route verifies the legacy qualification; otherwise the class's QCTO qualification.
        $refs = QualificationRef::query()->where('programme_version_id', $cohort->programme_version_id)->orderBy('position')->get();
        $legacy = $programme?->route === 'legacy' ? $refs->firstWhere('kind', 'legacy')
            : ($refs->firstWhere('saqa_id', $cohort->qcto_qualification_id) ?? $refs->whereIn('kind', ['occupational', 'skills_programme'])->first());
        $us = $programme instanceof Programme ? $this->unitStandards->for($programme) : [];
        $project = $cohort->project_id !== null ? Project::query()->find($cohort->project_id) : null;

        return [
            'learners' => $learners, 'sample' => $this->sample(array_keys($learners), $moderated), 'moderated' => $moderated,
            'assessors' => $this->people($decisions->pluck('assessor_id'), 'assessor'), 'moderators' => $this->people($moderations->pluck('moderator_id'), 'moderator'),
            'completed' => $enrolments->filter(fn (Enrolment $e) => $e->status === Enrolment::COMPLETED || filled($e->sor_number))->count(),
            'sor' => $enrolments->filter(fn (Enrolment $e) => filled($e->sor_number))->count(),
            'assessed' => $decisions->where('result', 'competent')->pluck('enrolment_id')->unique()->count(),
            'title' => (string) ($legacy->title ?? $programme->title ?? ''),
            'saqa_id' => (string) ($programme?->route === 'legacy' ? ($legacy->saqa_id ?? '') : ($cohort->qcto_qualification_id ?? $legacy->saqa_id ?? '')),
            'nqf_level' => (string) ($legacy->nqf_level ?? ($us !== [] ? max(array_column($us, 'nqf_level')) : '')),
            'credits' => (string) ($legacy->credits ?? ($us !== [] ? array_sum(array_column($us, 'credits')) : '')),
            'us_count' => count($us),
            'assessment_dates' => $this->range($decisions->pluck('declared_at')), 'moderation_dates' => $this->range($moderations->pluck('decided_at')),
            'hosts' => $project !== null ? implode('; ', $project->companies()->pluck('name')->all()) : '',
            'project' => $project,
            'attendance_recent' => AttendanceSession::query()->where('cohort_id', $cohort->id)->where('starts_at', '>=', now()->subMonths(3))->exists(),
        ];
    }

    /**
     * At least 25%: every internally moderated portfolio first, then evenly spread across the list.
     *
     * @param  list<string>  $all
     * @param  list<string>  $moderated
     * @return list<string>
     */
    public static function sample(array $all, array $moderated): array
    {
        $need = (int) ceil(count($all) * self::SAMPLE);
        $sample = array_values(array_intersect($all, $moderated));
        $rest = array_values(array_diff($all, $sample));
        $missing = $need - count($sample);
        if ($missing > 0 && $rest !== []) {
            $step = count($rest) / $missing;
            for ($k = 0; $k < $missing; $k++) {
                $sample[] = $rest[(int) floor($k * $step)];
            }
        }

        return array_values(array_filter($all, fn (string $id) => in_array($id, $sample, true))); // in list order
    }

    /**
     * @param  Collection<int, mixed>  $userIds
     * @return list<array{name: string, number: string|null, sla: bool, in_date: bool}>
     */
    private function people(Collection $userIds, string $role): array
    {
        $ids = $userIds->filter()->unique()->values()->all();
        $regs = PractitionerRegistration::query()->whereIn('user_id', $ids)->where(['role' => $role, 'seta' => 'MICT'])->get()->keyBy('user_id');

        return User::query()->whereIn('id', $ids)->orderBy('name')->get()->map(function (User $u) use ($regs): array {
            $r = $regs->get($u->id);

            return ['name' => $u->name, 'number' => $r?->registration_number, 'sla' => $r?->sla_path !== null,
                'in_date' => $r !== null && filled($r->registration_number) && ($r->expires_on === null || ! $r->expires_on->isPast())];
        })->values()->all();
    }

    /** @param Collection<int, mixed> $dates */
    private function range(Collection $dates): string
    {
        $d = $dates->filter()->map(fn ($x) => Carbon::parse($x)->timezone((string) config('app.display_timezone', 'Africa/Johannesburg')))->sort()->values();
        if ($d->isEmpty()) {
            return '';
        }
        $first = $d->first()->format('Y/m/d');
        $last = $d->last()->format('Y/m/d');

        return $first === $last ? $first : "{$first} to {$last}";
    }

    /**
     * MICT's provider checklist. Yes/No only where records answer it; otherwise blank for the provider.
     *
     * @param  array<string, mixed>  $f
     * @return list<list<string>>
     */
    private function checklist(array $f): array
    {
        $yes = fn (bool $ok, string $comment) => [$ok ? 'X' : '', $ok ? '' : 'X', $comment];
        $open = fn () => ['', '', ''];
        $practitioners = array_merge($f['assessors'], $f['moderators']);
        $slaOk = $practitioners !== [] && collect($practitioners)->every(fn (array $p) => $p['sla'] && $p['in_date']);
        $slaGaps = collect($practitioners)->reject(fn (array $p) => $p['sla'] && $p['in_date'])->pluck('name')->all();
        $n = count($f['learners']);
        $funded = $f['project'] !== null;

        return [
            ['Full list of learners as per the ETQA spreadsheets', ...$yes($n > 0, "Section 5; MICT SoR, transcript and NLRD sheets from the class ({$n} learners)")],
            ['Internal Moderation Policy and Procedure validated against actual implementation', ...$open()],
            ['Completed Internal Moderation Report used to inform Assessors and Management', ...$yes($f['moderated'] !== [], $f['moderated'] !== [] ? 'Internal moderation report from the class' : 'No internal moderation recorded yet')],
            ['Evidence of internal moderator’s interaction with evidence during the conducting internal moderation', ...$yes($f['moderated'] !== [], $f['moderated'] !== [] ? count($f['moderated']).' portfolios moderated internally, with comments' : 'No internal moderation recorded yet')],
            ['Full copy of SAQA qualification / Skills Programme available in the POE', ...$open()],
            ['Completed learning progress tracking system (online or excel)', ...$yes($n > 0, 'Tracked online per learner (Julo Code Simulators class progress)')],
            ['Proof of learner enrolment with MICT SETA before Exit Moderation is conducted (learner enrolment form)', ...$open()],
            ['Recent and signed original SLAs / contracts for assessors and internal moderators, including valid registration letters indicating scope', ...$yes($slaOk,
                $practitioners === [] ? 'No assessor or moderator decisions recorded yet' : ($slaOk ? 'On Verification documents' : 'Missing or out of date for: '.implode(', ', $slaGaps)))],
            ['Have the assessors and/or internal moderators been replaced? If so, do the new appointments have the appropriate scope and registration?', ...$open()],
            ['Completed portfolios (enrolment report, assessment planning, declaration of authenticity, evidence, feedback, reviews)', ...$open()],
            ['Completed summative assessments for the Exit Level Outcomes and the Critical Cross-Field Outcomes (CCFOs) of the qualification',
                ...$yes($n > 0 && $f['assessed'] === $n, "{$f['assessed']} of {$n} learners found competent by the assessor")],
            ['HR print out/Payroll indicating learners are being paid their stipend for the last 3 months (funded programmes)', ...($funded ? $open() : ['', '', 'Not a funded programme'])],
            ['Latest learning programme attendance register (3 months)', ...$yes($f['attendance_recent'], $f['attendance_recent'] ? 'Attendance register from the class' : 'No attendance recorded in the last 3 months')],
        ];
    }
}
