<?php

declare(strict_types=1);

namespace App\Documents;

/**
 * U7-1a: what a template is for. Official kinds are SETA and QCTO forms (HQ uploads them for every provider);
 * provider kinds are a provider's own quality documents. A provider may also hold its own version of an
 * official kind (a copy it adapted, or a newer SETA form it received first).
 */
final class TemplateKinds
{
    public const OFFICIAL = [
        'learnership_agreement', 'employment_contract', 'induction_checklist', 'declaration', 'assessment_plan',
        'appeal', 'attendance_register', 'mentor_checklist', 'termination_report', 'achievement_matrix',
        'moderation_report', 'exit_verification', 'monitoring_report', 'eisa_registration',
        'statement_of_results', 'work_experience_statement',
        // SF-3d: forms Muzi received from the Services SETA and MICT SETA, and the WIL logbook from the TS pack
        'enrolment_form', 'facilitation_report', 'moderation_request', 'workplace_logbook',
    ];

    public const PROVIDER = ['policy', 'poe_index', 'induction_pack', 'letter', 'other'];

    public const ROUTES = ['qcto', 'legacy'];

    /** @return list<string> */
    public static function all(): array
    {
        return [...self::OFFICIAL, ...self::PROVIDER];
    }
}
