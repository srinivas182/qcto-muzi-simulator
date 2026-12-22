<?php

declare(strict_types=1);

namespace App\Sites;

/**
 * LP-1c: free guides for training providers on the platform website (/guides/{slug}). General guidance, written in
 * plain language, with the official sources linked; each guide says it is not legal advice and that the QCTO, the
 * SETA or the Information Regulator has the final word.
 */
final class PlatformGuides
{
    /**
     * @var array<string, array{n: string, colour: string, title: string, short: string, lead: string, sections: list<array{h: string, p?: string, list?: list<string>}>, sources: list<array{0: string, 1: string}>}>
     */
    public const GUIDES = [
        'qcto-site-visit' => [
            'n' => '01', 'colour' => 'var(--brand)',
            'title' => 'How to prepare for a QCTO site visit',
            'short' => 'What the visit checks, and a checklist for the week before.',
            'lead' => 'A site visit is where the QCTO, or the evaluators it appoints, checks that you are ready to deliver the programme you applied for. Most of the work is in having your evidence where someone else can follow it.',
            'sections' => [
                ['h' => 'Where the visit fits', 'p' => 'QCTO accreditation looks at two things: institutional compliance (your organisation, policies and systems) and programme delivery readiness (people, materials, facilities and the workplace component). You apply online, the application is evaluated on paper, and if it meets the standard a site visit is scheduled. The visit can be in person or online.'],
                ['h' => 'What to have ready', 'list' => [
                    'The forms the QCTO asked for, completed and signed, including the site visit confirmation.',
                    'Your learning materials matched to the curriculum’s knowledge, practical and workplace modules.',
                    'Facilitators’, assessors’ and moderators’ CVs, qualifications and registrations, with expiry dates.',
                    'The venue, equipment and tools for the practical skills, in working order and on the premises being accredited.',
                    'Your workplace arrangements: agreements with host employers and how learners’ workplace hours will be recorded.',
                    'Your policies: learner support, assessment, appeals, record keeping and the protection of personal information.',
                ]],
                ['h' => 'The week before', 'list' => [
                    'Walk through the visit as if you were the evaluator: start at the application and follow it to a learner’s file.',
                    'Check every document has a date and a signature where one is needed.',
                    'Test the equipment the practical modules need, and keep the list of it with serial numbers.',
                    'Tell staff who will be present and what they may be asked.',
                    'If the visit is online, test the call, camera and the files you will share.',
                ]],
                ['h' => 'After accreditation', 'p' => 'Accreditation is for a set period and for the address that was visited: a new site needs its own approval. The QCTO and the SETAs also monitor delivery once learners start, so the habits that got you through the visit (dated registers, evidence filed per learner, signed sign-offs) are the ones that keep you accredited.'],
            ],
            'sources' => [
                ['QCTO: for skills development providers', 'https://www.qcto.org.za/for-skills-development-providers.html'],
                ['QCTO: criteria and guidelines for accreditation of skills development providers', 'https://www.qcto.org.za/assets/sdpsaccreditation.pdf'],
                ['QCTO: The Road to Success, the provider’s guide to occupational qualifications', 'https://www.qcto.org.za/assets/qcto_the-road-to-success.pdf'],
            ],
        ],
        'running-a-learnership' => [
            'n' => '02', 'colour' => 'var(--night)',
            'title' => 'Running a learnership, step by step',
            'short' => 'From the SETA project to the last tranche.',
            'lead' => 'A funded learnership has three sets of people to keep happy: the SETA that pays, the employer who hosts, and the learners who must finish. Each SETA has its own grant policy, forms and dates; this is the common shape.',
            'sections' => [
                ['h' => '1. The grant and the agreement', 'p' => 'SETAs fund learnerships through discretionary grants, usually in application windows. When a grant is awarded, the SETA signs an agreement with you or the employer that sets the number of learners, the deliverables and how payment is made, normally in tranches paid as each deliverable is met.'],
                ['h' => '2. Recruit and register', 'list' => [
                    'Recruit learners who meet the programme’s entry requirements, and check their IDs against certified copies.',
                    'Sign the learnership agreements: learner, employer and provider.',
                    'Register the agreements with the SETA within its deadline; registration is often the first tranche.',
                ]],
                ['h' => '3. Deliver', 'list' => [
                    'Knowledge and practical modules at your accredited site, with a register for every session.',
                    'Workplace hours at the host employer, recorded in a logbook the mentor signs.',
                    'Stipends paid on the dates agreed, with proof kept for each learner each month.',
                ]],
                ['h' => '4. Prove and claim', 'p' => 'For each tranche, put together exactly what the agreement asks for, learner by learner: attendance, assessment results, logbooks, stipend proofs. SETAs may visit to verify learners and training before paying, and can withhold or recover payment where delivery was not as agreed, so claim only what you can show.'],
                ['h' => '5. Finish', 'p' => 'Learners who complete the modules and workplace component, and are signed off by your assessors and moderators, are entered for the external integrated summative assessment (EISA). Results lead to the QCTO certificate, which is usually the last deliverable.'],
            ],
            'sources' => [
                ['merSETA grants policy (an example of a SETA grant policy)', 'https://www.merseta.org.za/wp-content/uploads/2026/04/DGD-PL-001-Grants-Policy-2026-2027.pdf'],
                ['QCTO: for skills development providers', 'https://www.qcto.org.za/for-skills-development-providers.html'],
            ],
        ],
        'popia-for-providers' => [
            'n' => '03', 'colour' => 'var(--warn)',
            'title' => 'POPIA for training providers',
            'short' => 'What you may keep about learners, and how.',
            'lead' => 'Training providers hold a lot of personal information: ID numbers, bank details for stipends, contact details, results, sometimes health or disability information. The Protection of Personal Information Act (POPIA) sets the conditions for using it.',
            'sections' => [
                ['h' => 'The conditions, in short', 'list' => [
                    'Accountability: someone in your organisation is responsible (your information officer).',
                    'Processing limitation: collect only what you need, lawfully, and with consent or another lawful reason.',
                    'Purpose: say why you collect it, and keep it no longer than you need it or the law requires.',
                    'Further use: don’t use it for something unrelated without a lawful basis.',
                    'Quality: keep it accurate and up to date.',
                    'Openness: tell learners what you collect and why.',
                    'Security: protect it, and report a breach to the Information Regulator and the people affected.',
                    'Participation: learners may ask to see and correct their information.',
                ]],
                ['h' => 'In practice', 'list' => [
                    'Record each learner’s consent, and when it was given: if asked, you must be able to prove it.',
                    'Limit who can open ID copies, bank details and assessment results.',
                    'Treat special personal information (such as race, health or disability) with extra care. Keep it only where the law or your SETA reporting requires it, and restrict access to it.',
                    'Don’t share learner files in open folders or group chats.',
                    'Agree in writing how any service you use (an LMS, a payroll or SMS service) protects the information.',
                    'Set retention periods, and delete or anonymise records when they end.',
                ]],
            ],
            'sources' => [
                ['Protection of Personal Information Act 4 of 2013 (full text)', 'https://lawlibrary.org.za/akn/za/act/2013/4/eng@2013-11-26/source'],
                ['Information Regulator (South Africa)', 'https://inforegulator.org.za/'],
            ],
        ],
    ];
}
