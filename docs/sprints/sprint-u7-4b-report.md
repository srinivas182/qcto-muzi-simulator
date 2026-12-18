# Sprint U7-4b report: stipend proof and late mentors

Spec: `sprint-u7-4.md` (U7-4b). Approved by Srini with the U7 plan (18 Dec 2026).

## What we built
- **Monthly stipend proof.** For each project month and each payer (the provider or a host company), finance uploads
  the signed attendance register and the bank statement showing stipends paid, with learners paid and the amount.
  Files are kept encrypted and opened only with `stipends.manage`; each opening is audited.
- **Companies upload their own.** A company contact uploads its months from the company portal and sees only its own.
- **Tranches count it.** `registers` and `stipend_proof` evidence now count completed months × payers, so a tranche
  shows "1 of 2" until every month is in.
- **Late mentors.** A mentor whose learner's workplace days wait more than 7 days gets a fresh confirm link (once a
  week) from the daily `projects:remind`, and the project board flags "learners waiting for their mentor".

## Files
- API: migration `2027_01_16_000001_create_stipend_proofs`, `Models/StipendProof`, `Projects/Stipends`,
  `Api/V1/Projects/StipendController`, routes, `Projects` (evidence + `mentor_overdue` flag),
  `Workplace/MentorConfirmations::nudgeOverdue`, `ProjectsRemind`.
- Web: `pages/admin/StipendProofs.tsx` (project page and company portal), locale prefix `stp` (flow part), flag text.
- Tests: `StipendsTest` (2), `test/stipends.test.tsx` (2); project fixture shared in `test/fixtures-project.ts`.

## Checks
API full suite, PHPStan, Pint; web 469 tests, first load 159.6 KB, flow part 4.8 KB; mobile 71 tests.

## Gaps we fill and best recommendations
| Gap against leaders | What we do | When |
|---|---|---|
| Stipend proof chased by email each claim | Month-by-month grid per payer, counted into tranches | This sprint |
| Host companies send files to the provider by hand | Company uploads its own months in the portal | This sprint |
| Late mentor sign-off found only at claim time | Weekly fresh link plus a board flag | This sprint |
| Checking amounts against the register | Read totals from the statement and match learners paid | Proposed later (needs bank formats) |
| Learner confirms receipt | One-tap "I was paid" in the learner app | Proposed later |
