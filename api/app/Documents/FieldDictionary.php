<?php

declare(strict_types=1);

namespace App\Documents;

use App\Learners\IdNumbers;
use App\Models\Company;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LogbookEntry;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\Workplace;
use App\Programmes\ProgrammeRoute;
use App\Qcto\QctoCodes;
use Illuminate\Support\Carbon;

/**
 * U7-1b: everything a form can be filled from, and how a form's label is matched to it. Matching is by words
 * only (no AI): the label plus the heading above it ("Employer" + "Name" is the employer's name). Values come from
 * the learner, enrolment, class, programme, provider and workplace; projects (U7-2) and assessors (U7-4) join later.
 */
final class FieldDictionary
{
    /** key => [label, kind]. Order matters for matching: more specific keys first. */
    public const KEYS = [
        'learner.id_number' => ['Learner ID number', 'text'], 'learner.date_of_birth' => ['Learner date of birth', 'date'],
        'learner.surname' => ['Learner surname', 'text'], 'learner.first_names' => ['Learner first names', 'text'], 'learner.full_name' => ['Learner full name', 'text'],
        'learner.gender' => ['Learner gender', 'text'],
        // SF-3d: QCTO profile details SETA forms ask for, mostly as tick boxes
        'learner.equity' => ['Learner population group', 'text'], 'learner.disabled' => ['Learner has a disability (Yes / No)', 'text'], 'learner.disability' => ['Learner disability', 'text'],
        'learner.citizenship' => ['Learner citizenship', 'text'], 'learner.employed' => ['Learner employment status', 'text'], 'learner.home_language' => ['Learner home language', 'text'],
        'learner.phone' => ['Learner phone', 'text'], 'learner.email' => ['Learner email', 'text'], 'learner.address' => ['Learner address', 'text'],
        'programme.saqa_id' => ['SAQA ID', 'text'], 'programme.nqf_level' => ['NQF level', 'text'], 'programme.credits' => ['Credits', 'text'],
        'programme.quality_partner' => ['EISA assessment centre / Quality Partner', 'text'], 'programme.quality_body' => ['Certifying body', 'text'],
        'programme.route' => ['Route (QCTO or legacy)', 'text'], 'programme.title' => ['Programme or qualification title', 'text'],
        'provider.accreditation_number' => ['Provider accreditation number', 'text'], 'provider.registration_number' => ['Provider registration number', 'text'],
        'provider.address' => ['Provider address', 'text'], 'provider.contact' => ['Provider contact', 'text'], 'provider.name' => ['Training provider', 'text'],
        'centre.code' => ['Training centre code', 'text'], 'centre.name' => ['Training centre', 'text'],
        'class.learner_count' => ['Number of learners', 'text'], 'class.start' => ['Class start date', 'date'], 'class.end' => ['Class end date', 'date'], 'class.name' => ['Class', 'text'],
        'enrolment.sor_number' => ['Statement of Results number', 'text'], 'enrolment.ended_reason' => ['Reason for leaving', 'text'], 'enrolment.ended_on' => ['Termination date', 'date'],
        'enrolment.start' => ['Start date', 'date'], 'enrolment.end' => ['End date', 'date'],
        'employer.registration_number' => ['Employer registration number', 'text'], 'employer.sdl_number' => ['Employer SDL number', 'text'],
        'employer.address' => ['Employer address', 'text'], 'employer.contact' => ['Employer contact person', 'text'], 'employer.name' => ['Employer', 'text'],
        'workplace.hours' => ['Workplace hours confirmed', 'text'], 'workplace.days' => ['Workplace days confirmed', 'text'],
        'workplace.from' => ['Workplace experience from', 'date'], 'workplace.to' => ['Workplace experience to', 'date'],
        'mentor.phone' => ['Mentor phone', 'text'], 'mentor.name' => ['Mentor', 'text'],
        'assessor.registration_number' => ['Assessor registration number', 'text'], 'assessor.name' => ['Assessor', 'text'],
        'moderator.registration_number' => ['Moderator registration number', 'text'], 'moderator.name' => ['Moderator', 'text'],
        'project.contract_number' => ['SETA contract number', 'text'], 'project.funding_seta' => ['Funding SETA', 'text'], 'project.allowance' => ['Monthly allowance', 'text'], 'project.name' => ['Project', 'text'],
        'report.period' => ['Reporting period', 'text'], 'report.active' => ['Learners active', 'text'], 'report.left' => ['Learners who left', 'text'],
        'report.placed' => ['Learners placed at a workplace', 'text'], 'report.attendance' => ['Attendance rate', 'text'], 'report.hours' => ['Workplace hours confirmed', 'text'],
        'report.competent' => ['Competent results', 'text'], 'report.stipends' => ['Stipend months proven', 'text'],
        'date.quarter' => ['Reporting quarter', 'text'], 'date.month' => ['Month', 'text'], 'date.today' => ['Today\'s date', 'date'],
    ];

    /** SF-3d: what fills a column of a register: one learner of the class per row. */
    public const ROW_KEYS = [
        'row.number' => 'Row number', 'row.full_name' => 'Full name', 'row.initials_surname' => 'Initials and surname', 'row.surname' => 'Surname', 'row.first_names' => 'First names',
        'row.id_number' => 'ID number', 'row.date_of_birth' => 'Date of birth', 'row.gender' => 'Gender', 'row.equity' => 'Population group', 'row.disabled' => 'Disability (Yes / No)',
        'row.citizenship' => 'Citizenship', 'row.phone' => 'Phone', 'row.email' => 'Email', 'row.contact' => 'Contact details', 'row.employer' => 'Employer',
    ];

    /** Who can sign. A signature field is sign.<who>; the date next to it is date.<who>_signed. */
    public const SIGNERS = ['learner', 'employer', 'provider', 'mentor', 'assessor', 'moderator', 'parent', 'witness'];

    /** Fields never shown in full outside the document itself (kept out of the stored values). */
    public const SENSITIVE = ['learner.id_number'];

    private const PARTY = [
        'employer' => '/\b(employer|company|host|workplace|lead employer)\b/', 'mentor' => '/\b(mentor|supervisor|coach)\b/',
        'assessor' => '/\bassessor\b/', 'moderator' => '/\bmoderator\b/', 'provider' => '/\b(provider|sdp|institution|accredited)\b/',
        'centre' => '/\b(centre|center|site|campus)\b/', 'project' => '/\b(project|contract|grant)\b/',
        'parent' => '/\b(parent|guardian)\b/', 'witness' => '/\bwitness\b/', 'learner' => '/\b(learner|candidate|student|employee|apprentice|intern)\b/',
    ];

    private const WORDS = [
        'id_number' => '/\b(id|identity)\b.*\b(no|number|nr)\b|\bid\s*no\b|\bidentity\b|\bid number\b|\bpassport\b/', 'date_of_birth' => '/\b(birth|dob)\b/',
        'surname' => '/\b(surname|last name|family name)\b/', 'first_names' => '/\b(first names?|forenames?|given names?|initials and names)\b/', 'full_name' => '/\b(full names?|name and surname|names?)\b/',
        'gender' => '/\b(gender|sex)\b/', 'phone' => '/\b(phone|cell|mobile|tel|telephone|contact number)\b/', 'email' => '/\be-?\s?mail\b/', 'address' => '/\baddress\b/',
        'saqa_id' => '/\bsaqa\b|\bqualification id\b/', 'nqf_level' => '/\bnqf\b|\blevel\b/', 'credits' => '/\bcredits?\b/',
        'registration_number' => '/\b(registration|reg)\b.*\b(no|number)\b|\bregistration\b|\bcompany no\b/', 'sdl_number' => '/\bsdl\b|\blevy\b/',
        'accreditation_number' => '/\baccreditation\b/', 'contract_number' => '/\bcontract\b.*\b(no|number)\b/', 'funding_seta' => '/\bseta\b/', 'allowance' => '/\b(allowance|stipend)\b/',
        'contact' => '/\bcontact\b/', 'code' => '/\bcode\b/',
    ];

    /**
     * Suggests what fills a field, from its label and the heading above it.
     *
     * @return array{source: string|null, kind: string}
     */
    public static function suggest(string $label, string $section = ''): array
    {
        $l = self::norm($label);
        $s = self::norm($section);
        $party = self::party($l) ?? self::party($s);
        if (preg_match('/\b(signature|signed|sign)\b/', $l)) {
            return ['source' => 'sign.'.($party !== null && in_array($party, self::SIGNERS, true) ? $party : 'learner'), 'kind' => 'signature'];
        }
        if (preg_match('/\b(middle names?|previous (last )?names?|maiden)\b/', $l)) {
            return ['source' => null, 'kind' => 'text']; // SF-2: not kept on the learner record
        }
        $direct = [
            '/\b(population group|race|equity)\b/' => 'learner.equity', '/\bdisab/' => 'learner.disabled', '/\b(citizen|citizenship|nationality)\b/' => 'learner.citizenship', // SF-3d
            '/\b(employment status|employed|unemployed)\b/' => 'learner.employed', '/\bhome language\b/' => 'learner.home_language',
            '/\b(qualification|programme|program)\s+title\b/' => 'programme.title', // SF-2: "SAQA qualification title" is the title, not the ID
            '/\bsaqa\b/' => 'programme.saqa_id', '/\bnqf\b/' => 'programme.nqf_level', '/\bsdl\b/' => 'employer.sdl_number', '/\baccreditation\b/' => 'provider.accreditation_number',
            '/\b(statement of results|sor)\b.*\b(no|number)\b/' => 'enrolment.sor_number', '/\b(quality partner|assessment centre|eisa)\b/' => 'programme.quality_partner',
            '/\b(qualification|programme|program|learnership|skills programme)\b.*\b(title|name)\b|^(qualification|programme|program|learnership)$/' => 'programme.title',
            '/\bcontract\b.*\b(no|number)\b/' => 'project.contract_number', '/\b(allowance|stipend)\b/' => 'project.allowance', '/\b(funding|funded by)\b.*\bseta\b|^seta$/' => 'project.funding_seta',
            '/\b(termination|exit|end)\b.*\bdate\b|\bdate of (termination|exit)\b/' => 'enrolment.ended_on', '/\b(reason)\b/' => 'enrolment.ended_reason',
            '/\b(commencement|start|starting)\b.*\bdate\b|\bdate of commencement\b/' => 'enrolment.start', '/\b(completion|end|expiry)\b.*\bdate\b/' => 'enrolment.end',
            '/\bnumber of learners\b|\blearners (enrolled|registered)\b/' => 'class.learner_count', '/\b(quarter|reporting period)\b/' => 'date.quarter', '/^month$/' => 'date.month',
            '/\b(class|group|cohort|intake)\b/' => 'class.name',
        ];
        foreach ($direct as $pattern => $key) {
            if (preg_match($pattern, $l)) {
                return ['source' => $key, 'kind' => self::KEYS[$key][1]];
            }
        }
        if (preg_match('/^date\b|\bdate$/', $l)) {
            return ['source' => null, 'kind' => 'date'];
        }
        foreach (self::WORDS as $word => $pattern) {
            if (! preg_match($pattern, $l)) {
                continue;
            }
            // Under a party's heading ("Employer details") a plain "Name" is that party's, never the learner's.
            $candidates = $party !== null ? [$party] : ['learner', 'programme', 'provider', 'employer'];
            foreach ($candidates as $who) {
                if (isset(self::KEYS["{$who}.{$word}"])) {
                    return ['source' => "{$who}.{$word}", 'kind' => self::KEYS["{$who}.{$word}"][1]];
                }
            }
            if (in_array($word, ['full_name', 'first_names', 'surname'], true) && $party !== null && isset(self::KEYS["{$party}.name"])) {
                return ['source' => "{$party}.name", 'kind' => 'text'];
            }
        }
        if ($party !== null && (preg_match('/\bname\b/', $l) || substr_count($l, ' ') <= 2) && isset(self::KEYS["{$party}.name"])) {
            return ['source' => "{$party}.name", 'kind' => 'text'];
        }

        return ['source' => null, 'kind' => 'text'];
    }

    /** SF-3d: what fills a register column, from its heading; null for columns signed or written by hand. */
    public static function suggestRow(string $heading): ?string
    {
        $h = self::norm($heading);
        $map = [
            '/\b(signature|sign|signed|time|date)\b/' => null, '/\binitials?\b.*\bsurname\b/' => 'row.initials_surname',
            '/\b(full names?|name and surname|learner name|names? of learner|names?)\b/' => 'row.full_name', '/\bsurname\b/' => 'row.surname', '/\bfirst names?\b/' => 'row.first_names',
            '/\b(id|identity|passport)\b/' => 'row.id_number', '/\b(birth|dob)\b/' => 'row.date_of_birth', '/\b(gender|sex)\b/' => 'row.gender', '/\b(race|population|equity)\b/' => 'row.equity',
            '/\bdisab/' => 'row.disabled', '/\b(citizen|nationality)\b/' => 'row.citizenship', '/\be-?\s?mail\b/' => 'row.email', '/\b(cell|phone|mobile|tel)\b/' => 'row.phone',
            '/\bcontact\b/' => 'row.contact', '/\b(company|employer|host|workplace)\b/' => 'row.employer', '/^(no|nr|number|#)$/' => 'row.number',
        ];
        foreach ($map as $pattern => $key) {
            if (preg_match($pattern, $h)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * SF-3d: the learners of the enrolment's class, one row each, for registers (current learners, by surname).
     *
     * @return list<array<string, string|null>>
     */
    public static function rows(?Enrolment $enrolment): array
    {
        if ($enrolment === null) {
            return [];
        }
        $class = Enrolment::query()->with('learner')->where('cohort_id', $enrolment->cohort_id)->whereNotIn('status', ['withdrawn', 'no_show'])->get()
            ->sortBy(fn (Enrolment $e) => [$e->learner->surname, $e->learner->first_names])->values();
        $out = [];
        foreach ($class as $i => $e) {
            $l = $e->learner;
            $workplace = Workplace::query()->where('enrolment_id', $e->id)->orderByDesc('starts_on')->first();
            $company = ($workplace->company_id ?? $e->company_id) !== null ? Company::query()->find($workplace->company_id ?? $e->company_id) : null;
            $initials = implode('', array_map(fn (string $n) => mb_strtoupper(mb_substr($n, 0, 1)), preg_split('/\s+/', trim($l->first_names)) ?: []));
            $p = self::profile($l);
            $out[] = [
                'row.number' => (string) ($i + 1), 'row.full_name' => $l->fullName(), 'row.initials_surname' => trim($initials.' '.$l->surname), 'row.surname' => $l->surname,
                'row.first_names' => $l->first_names, 'row.id_number' => IdNumbers::reveal($l->id_number_encrypted), 'row.date_of_birth' => $l->date_of_birth?->format('Y-m-d'),
                'row.gender' => $l->gender !== null ? ucfirst($l->gender) : null, 'row.equity' => $p['learner.equity'], 'row.disabled' => $p['learner.disabled'], 'row.citizenship' => $p['learner.citizenship'],
                'row.phone' => $l->phone, 'row.email' => $l->email, 'row.contact' => $l->phone ?? $l->email, 'row.employer' => $workplace !== null ? $workplace->employer : $company?->name,
            ];
        }

        return $out;
    }

    /** @return list<array<string, string|null>> made-up learners for previews */
    public static function sampleRows(): array
    {
        $rows = [];
        foreach ([['Thandiwe Grace', 'Mokoena', 'Female', 'Black African'], ['Sipho', 'Ndlovu', 'Male', 'Black African'], ['Anika', 'van Wyk', 'Female', 'Coloured']] as $i => [$first, $last, $g, $eq]) {
            $rows[] = ['row.number' => (string) ($i + 1), 'row.full_name' => "{$first} {$last}", 'row.initials_surname' => mb_substr($first, 0, 1).' '.$last, 'row.surname' => $last, 'row.first_names' => $first,
                'row.id_number' => '000101000000'.$i, 'row.date_of_birth' => '2000-01-01', 'row.gender' => $g, 'row.equity' => $eq, 'row.disabled' => 'No', 'row.citizenship' => 'South African citizen',
                'row.phone' => '+27 82 000 000'.$i, 'row.email' => "sample{$i}@example.com", 'row.contact' => '+27 82 000 000'.$i, 'row.employer' => 'Sample Employer (Pty) Ltd'];
        }

        return $rows;
    }

    /** The key for a date written next to a signature. */
    public static function signedDate(string $signKey): string
    {
        return 'date.'.substr($signKey, 5).'_signed';
    }

    public static function exists(string $key): bool
    {
        return isset(self::KEYS[$key]) || preg_match('/^sign\.('.implode('|', self::SIGNERS).')$|^date\.('.implode('|', self::SIGNERS).')_signed$/', $key) === 1;
    }

    public static function label(string $key): string
    {
        if (isset(self::KEYS[$key])) {
            return self::KEYS[$key][0];
        }
        if (str_starts_with($key, 'sign.')) {
            return 'Signature: '.substr($key, 5);
        }

        return str_starts_with($key, 'date.') ? 'Date signed: '.str_replace('_signed', '', substr($key, 5)) : $key;
    }

    /** @return array<string, string|null> the values for a learner's enrolment (or the provider alone) */
    public static function values(Tenant $tenant, ?Enrolment $enrolment = null): array
    {
        $now = Carbon::now();
        $address = fn (?array $a) => $a === null ? null : (implode(', ', array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : null, $a))) ?: null);
        $v = [
            'provider.name' => $tenant->legal_name ?: $tenant->name, 'provider.accreditation_number' => $tenant->accreditation_number,
            'provider.registration_number' => $tenant->registration_number, 'provider.address' => $address($tenant->address),
            'provider.contact' => trim(($tenant->contact_phone ?? '').' '.($tenant->contact_email ?? '')) ?: null,
            'date.today' => $now->format('Y-m-d'), 'date.month' => $now->format('F Y'), 'date.quarter' => 'Q'.$now->quarter.' '.$now->year,
        ];
        if ($enrolment === null) {
            return $v;
        }
        /** @var Learner $l */
        $l = $enrolment->learner;
        $cohort = $enrolment->cohort;
        $programme = $enrolment->programme;
        $qual = $cohort->version->qualifications()->orderBy('position')->first();
        $route = ProgrammeRoute::present($programme);
        $workplace = Workplace::query()->where('enrolment_id', $enrolment->id)->orderByDesc('starts_on')->first();
        $project = $cohort->project_id !== null ? Project::query()->find($cohort->project_id) : null; // U7-2a
        $companyId = $workplace->company_id ?? $enrolment->company_id; // U7-2b: the contracting company's details
        $company = $companyId !== null ? Company::query()->find($companyId) : null;

        return $v + [
            'learner.first_names' => $l->first_names, 'learner.surname' => $l->surname, 'learner.full_name' => $l->fullName(),
            'learner.id_number' => IdNumbers::reveal($l->id_number_encrypted), 'learner.date_of_birth' => $l->date_of_birth?->format('Y-m-d'),
            'learner.gender' => $l->gender, ...self::profile($l), 'learner.phone' => $l->phone, 'learner.email' => $l->email, 'learner.address' => $address($l->home_address),
            'programme.title' => $qual->title ?? $programme->title, 'programme.saqa_id' => $qual?->saqa_id, 'programme.nqf_level' => $qual?->nqf_level !== null ? (string) $qual->nqf_level : null,
            'programme.credits' => $qual?->credits !== null ? (string) $qual->credits : null, 'programme.route' => match ($route['route']) {
                'qcto' => 'QCTO', 'legacy' => 'Legacy', default => null
            },
            'programme.quality_body' => $route['quality_body'], 'programme.quality_partner' => $route['quality_partner'],
            'centre.name' => $cohort->centre->name, 'centre.code' => $cohort->centre->code,
            'class.name' => $cohort->name, 'class.start' => $cohort->starts_on->format('Y-m-d'), 'class.end' => $cohort->ends_on?->format('Y-m-d'),
            'class.learner_count' => (string) Enrolment::query()->where('cohort_id', $cohort->id)->whereNotIn('status', ['withdrawn', 'no_show'])->count(),
            'enrolment.start' => ($enrolment->started_at ?? $cohort->starts_on)->format('Y-m-d'), 'enrolment.end' => $cohort->ends_on?->format('Y-m-d'),
            'enrolment.ended_on' => $enrolment->ended_at?->format('Y-m-d'), 'enrolment.ended_reason' => $enrolment->reason, 'enrolment.sor_number' => $enrolment->sor_number,
            'employer.name' => $workplace !== null ? $workplace->employer : $company?->name, 'employer.registration_number' => $company?->registration_number,
            'employer.sdl_number' => $company?->sdl_number, 'employer.address' => $company?->address, 'employer.contact' => $company?->contact_name, 'mentor.name' => $workplace?->mentor_name, 'mentor.phone' => $workplace?->mentor_phone,
            ...self::workplaceDays($enrolment), // U7-5b
            'project.name' => $project?->name, 'project.funding_seta' => $project?->funding_seta, 'project.contract_number' => $project?->contract_number,
            'project.allowance' => $project?->allowance_cents !== null ? 'R '.number_format($project->allowance_cents / 100, 2, '.', ' ') : null,
        ];
    }

    /**
     * SF-3d: the learner's QCTO profile in words a SETA form uses (codes from App\Qcto\QctoCodes).
     *
     * @return array<string, string|null>
     */
    private static function profile(Learner $l): array
    {
        $languages = ['en' => 'English', 'af' => 'Afrikaans', 'zu' => 'isiZulu', 'xh' => 'isiXhosa', 'st' => 'Sesotho', 'tn' => 'Setswana', 'nso' => 'Sepedi',
            'ts' => 'Xitsonga', 'ss' => 'siSwati', 've' => 'Tshivenda', 'nr' => 'isiNdebele', 'sasl' => 'South African Sign Language', 'other' => 'Other'];
        $disability = is_array($l->disability_encrypted) ? ($l->disability_encrypted['status'] ?? null) : null;
        $citizen = match ($l->citizen_status) {
            'SA' => 'South African citizen', 'PR' => 'Permanent resident', 'D' => 'Dual citizenship', 'O' => 'Other', default => null,
        };

        return [
            'learner.equity' => $l->equity_encrypted !== null ? (QctoCodes::EQUITY[$l->equity_encrypted] ?? null) : null,
            'learner.disabled' => $disability === null ? null : ($disability === 'N' ? 'No' : 'Yes'),
            'learner.disability' => $disability === null ? null : (QctoCodes::DISABILITY[$disability] ?? null),
            'learner.citizenship' => $citizen,
            'learner.employed' => $l->socioeconomic_code === null || $l->socioeconomic_code === 'U' ? null : ($l->socioeconomic_code === '01' ? 'Employed' : 'Unemployed'),
            'learner.home_language' => $l->home_language !== null ? ($languages[$l->home_language] ?? $l->home_language) : null,
        ];
    }

    /**
     * U7-5b: confirmed workplace days for the Statement of Work Experience.
     *
     * @return array<string, string|null>
     */
    private static function workplaceDays(Enrolment $enrolment): array
    {
        $days = LogbookEntry::query()->where('enrolment_id', $enrolment->id)->where('status', 'confirmed');

        return ['workplace.hours' => (string) (int) (clone $days)->sum('hours'), 'workplace.days' => (string) (clone $days)->count(),
            'workplace.from' => (clone $days)->min('day') !== null ? Carbon::parse((string) (clone $days)->min('day'))->format('Y-m-d') : null,
            'workplace.to' => (clone $days)->max('day') !== null ? Carbon::parse((string) (clone $days)->max('day'))->format('Y-m-d') : null];
    }

    /** @return array<string, string|null> a made-up learner for previews */
    public static function sample(Tenant $tenant): array
    {
        return self::values($tenant) + [
            'learner.first_names' => 'Thandiwe Grace', 'learner.surname' => 'Mokoena', 'learner.full_name' => 'Thandiwe Grace Mokoena', 'learner.id_number' => '0001010000000',
            'learner.date_of_birth' => '2000-01-01', 'learner.gender' => 'Female', 'learner.phone' => '+27 82 000 0000',
            'learner.equity' => 'Black African', 'learner.disabled' => 'No', 'learner.disability' => 'None', 'learner.citizenship' => 'South African citizen', 'learner.employed' => 'Unemployed', 'learner.home_language' => 'isiZulu', 'learner.email' => 'sample@example.com', 'learner.address' => '1 Sample Street, Soweto',
            'programme.title' => 'Sample programme', 'programme.saqa_id' => '00000', 'programme.nqf_level' => '5', 'programme.credits' => '120', 'programme.route' => 'QCTO',
            'programme.quality_body' => 'QCTO', 'programme.quality_partner' => 'Sample assessment centre', 'centre.name' => 'Main campus', 'centre.code' => 'MAIN',
            'class.name' => 'Sample class 2027', 'class.start' => '2027-02-01', 'class.end' => '2028-01-31', 'class.learner_count' => '25',
            'enrolment.start' => '2027-02-01', 'enrolment.end' => '2028-01-31', 'enrolment.ended_on' => null, 'enrolment.ended_reason' => null, 'enrolment.sor_number' => null,
            'employer.name' => 'Sample Employer (Pty) Ltd', 'employer.registration_number' => '2020/000000/07', 'employer.sdl_number' => 'L000000000',
            'employer.address' => '2 Sample Road, Johannesburg', 'employer.contact' => 'Sample Manager', 'mentor.name' => 'Sample Mentor', 'mentor.phone' => '+27 83 000 0000',
            'workplace.hours' => '480', 'workplace.days' => '60', 'workplace.from' => '2027-03-01', 'workplace.to' => '2027-08-31',
            'assessor.name' => 'Sample Assessor', 'assessor.registration_number' => 'ASS/000/2027', 'moderator.name' => 'Sample Moderator', 'moderator.registration_number' => 'MOD/000/2027',
            'project.name' => 'Sample SETA project', 'project.funding_seta' => 'MICT SETA', 'project.contract_number' => 'SAMPLE-0001', 'project.allowance' => 'R 4 500',
        ];
    }

    private static function party(string $text): ?string
    {
        foreach (self::PARTY as $who => $pattern) {
            if (preg_match($pattern, $text)) {
                return $who;
            }
        }

        return null;
    }

    private static function norm(string $s): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strtolower((string) preg_replace('/[^\p{L}\p{N}\s\/]+/u', ' ', $s))));
    }
}
