<?php

declare(strict_types=1);

namespace App\Documents;

/**
 * U7-1a: the starter set. Built from the documents Muzi shared (MICT SETA learnership agreement, SETA monitoring
 * report, internal moderation report, ETQA-EX02 exit verification) and our own SoR and SoWE, so documents can be
 * produced before the official forms arrive. Every starter is labelled "Starter" until HQ uploads the official
 * file, which replaces it as a new version. Field keys come from App\Documents\FieldDictionary.
 */
final class StarterTemplates
{
    /** Starters whose layout changed after release: a new starter version is added where the starter is still in use. */
    public const REVISIONS = ['monitoring_report' => 2]; // U7-5a: live figures and issues

    private const LEARNER = [['Learner first names', 'learner.first_names'], ['Learner surname', 'learner.surname'], ['ID number', 'learner.id_number'], ['Date of birth', 'learner.date_of_birth'], ['Phone', 'learner.phone'], ['Email', 'learner.email'], ['Home address', 'learner.address']];

    private const PROGRAMME = [['Programme', 'programme.title'], ['SAQA ID', 'programme.saqa_id'], ['NQF level', 'programme.nqf_level'], ['Credits', 'programme.credits'], ['Certified by', 'programme.quality_body']];

    private const PROVIDER = [['Training provider', 'provider.name'], ['Accreditation number', 'provider.accreditation_number'], ['Training centre', 'centre.name']];

    private const EMPLOYER = [['Employer', 'employer.name'], ['Registration number', 'employer.registration_number'], ['SDL number', 'employer.sdl_number'], ['Employer address', 'employer.address'], ['Contact person', 'employer.contact']];

    private const PROJECT = [['Project', 'project.name'], ['Funding SETA', 'project.funding_seta'], ['Contract number', 'project.contract_number']];

    /** @return array<string, array{title: string, route: string|null, sections: array<string, list<array{0: string, 1: string}>>, signs: list<string>, note?: string}> */
    public static function definitions(): array
    {
        return [
            'learnership_agreement' => ['title' => 'Learnership agreement', 'route' => null,
                'sections' => ['Learner' => self::LEARNER, 'Employer' => self::EMPLOYER, 'Training provider' => self::PROVIDER, 'Learnership' => [...self::PROGRAMME, ['Start date', 'enrolment.start'], ['End date', 'enrolment.end'], ...self::PROJECT]],
                'signs' => ['learner', 'employer', 'provider']],
            'employment_contract' => ['title' => 'Fixed-term employment contract (learner)', 'route' => null,
                'sections' => ['Employee' => self::LEARNER, 'Employer' => self::EMPLOYER, 'Term' => [['Start date', 'enrolment.start'], ['End date', 'enrolment.end'], ['Programme', 'programme.title'], ['Monthly allowance', 'project.allowance']]],
                'signs' => ['learner', 'employer']],
            'induction_checklist' => ['title' => 'Learner induction checklist', 'route' => null,
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Programme' => [...array_slice(self::PROGRAMME, 0, 1), ['Class', 'class.name'], ['Induction date', 'date.today']]],
                'signs' => ['learner', 'provider'], 'note' => 'Covers the programme, assessment, appeals, POPIA consent, attendance, stipends and workplace rules.'],
            'declaration' => ['title' => 'Learner declaration of authenticity', 'route' => null,
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Programme' => array_slice(self::PROGRAMME, 0, 2)],
                'signs' => ['learner'], 'note' => 'I declare that the evidence in my portfolio is my own work.'],
            'assessment_plan' => ['title' => 'Assessment plan', 'route' => null,
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Assessment' => [...array_slice(self::PROGRAMME, 0, 2), ['Assessor', 'assessor.name'], ['Assessor registration', 'assessor.registration_number'], ['Planned date', 'date.today']]],
                'signs' => ['learner', 'assessor']],
            'appeal' => ['title' => 'Assessment appeal', 'route' => null,
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Appeal' => [['Programme', 'programme.title'], ['Assessor', 'assessor.name'], ['Date lodged', 'date.today']]],
                'signs' => ['learner'], 'note' => 'Reason for the appeal is written in the box the learner completes.'],
            'attendance_register' => ['title' => 'Attendance register', 'route' => null,
                'sections' => ['Class' => [['Training provider', 'provider.name'], ['Training centre', 'centre.name'], ['Programme', 'programme.title'], ['Class', 'class.name'], ['Month', 'date.month']]],
                'signs' => ['provider'], 'note' => 'The daily rows are added from the signed registers.'],
            'mentor_checklist' => ['title' => 'Workplace logbook and mentor checklist', 'route' => null,
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Workplace' => [['Employer', 'employer.name'], ['Mentor', 'mentor.name'], ['Mentor phone', 'mentor.phone'], ['Week ending', 'date.today']]],
                'signs' => ['learner', 'mentor']],
            'termination_report' => ['title' => 'Learner termination report', 'route' => null,
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Termination' => [['Programme', 'programme.title'], ...self::PROJECT, ['Start date', 'enrolment.start'], ['Termination date', 'enrolment.ended_on'], ['Reason', 'enrolment.ended_reason']]],
                'signs' => ['provider', 'employer']],
            'achievement_matrix' => ['title' => 'Achievement matrix', 'route' => 'legacy',
                'sections' => ['Class' => [['Training provider', 'provider.name'], ...self::PROGRAMME, ['Class', 'class.name']]],
                'signs' => ['assessor', 'moderator'], 'note' => 'One row per learner and unit standard is added from the results.'],
            'moderation_report' => ['title' => 'Internal moderation report', 'route' => null,
                'sections' => ['Moderation' => [['Training provider', 'provider.name'], ['Programme', 'programme.title'], ['Class', 'class.name'], ['Assessor', 'assessor.name'], ['Moderator', 'moderator.name'], ['Moderator registration', 'moderator.registration_number'], ['Date', 'date.today']]],
                'signs' => ['moderator'], 'note' => 'The sample, its spread and each decision are added from the moderation records.'],
            'exit_verification' => ['title' => 'Application for external moderation and exit verification', 'route' => 'legacy',
                'sections' => ['Provider' => [...self::PROVIDER, ['Contact', 'provider.contact']], 'Programme' => [...self::PROGRAMME, ...self::PROJECT, ['Class', 'class.name'], ['Learners for verification', 'class.learner_count']]],
                'signs' => ['provider'], 'note' => 'Based on the ETQA-EX02 report layout.'],
            'monitoring_report' => ['title' => 'Quarterly monitoring report', 'route' => null,
                'sections' => ['Project' => [...self::PROJECT, ['Training provider', 'provider.name'], ['Programme', 'programme.title'], ['Reporting period', 'report.period']],
                    'Progress' => [['Learners registered', 'class.learner_count'], ['Learners active', 'report.active'], ['Learners who left', 'report.left'], ['Placed at a workplace', 'report.placed'],
                        ['Attendance rate', 'report.attendance'], ['Workplace hours confirmed', 'report.hours'], ['Competent results', 'report.competent'], ['Stipend months proven', 'report.stipends'], ['Issues and actions', 'report.issues']]],
                'signs' => ['provider'], 'note' => 'Figures come from the live records for the quarter; a table per centre is added after the form.'],
            'work_experience_statement' => ['title' => 'Statement of Work Experience', 'route' => 'qcto',
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 3), 'Qualification' => array_slice(self::PROGRAMME, 0, 2),
                    'Workplace' => [['Employer', 'employer.name'], ['Mentor', 'mentor.name'], ['From', 'workplace.from'], ['To', 'workplace.to'], ['Days confirmed', 'workplace.days'], ['Hours confirmed', 'workplace.hours']]],
                'signs' => ['mentor', 'employer', 'provider'], 'note' => 'Days and hours are those the mentor confirmed in the learner\'s logbook.'],
            'eisa_registration' => ['title' => 'EISA registration', 'route' => 'qcto',
                'sections' => ['Learner' => array_slice(self::LEARNER, 0, 4), 'Qualification' => [...array_slice(self::PROGRAMME, 0, 2), ['Assessment centre / Quality Partner', 'programme.quality_partner'], ['Statement of Results number', 'enrolment.sor_number']]],
                'signs' => ['learner', 'provider']],
        ];
    }

    /** @return list<array{type: 'title'|'heading'|'field'|'note', text: string, key?: string}> */
    public static function blocks(string $kind): array
    {
        $d = self::definitions()[$kind];
        $blocks = [['type' => 'title', 'text' => $d['title']]];
        if (isset($d['note'])) {
            $blocks[] = ['type' => 'note', 'text' => $d['note']];
        }
        foreach ($d['sections'] as $heading => $fields) {
            $blocks[] = ['type' => 'heading', 'text' => $heading];
            foreach ($fields as [$label, $key]) {
                $blocks[] = ['type' => 'field', 'text' => $label, 'key' => $key];
            }
        }
        $blocks[] = ['type' => 'heading', 'text' => 'Signatures'];
        foreach ($d['signs'] as $who) {
            $label = ucfirst($who);
            $blocks[] = ['type' => 'field', 'text' => "Signed by {$label}", 'key' => "sign.{$who}"];
            $blocks[] = ['type' => 'field', 'text' => 'Date', 'key' => "date.{$who}_signed"];
        }
        $blocks[] = ['type' => 'note', 'text' => 'Starter template by Mayura Consultancy Services. It is replaced when the official form is uploaded.'];

        return $blocks;
    }
}
