# Sprint U7-4c report: send-backs, the completeness gate and the AI query desk

Spec: `sprint-u7-4.md` (U7-4c). Approved by Srini with the U7 plan (18 Dec 2026).

## What we built
- **Send back to the learner.** Beside every decision the assessor writes what evidence is missing; the learner gets
  it as a message ("More evidence needed for Observed repair: …") under the bell. Audited.
- **Send back to the mentor.** The assessor picks confirmed days from the last 90 days and says what to check. The
  days reopen ("Assessor asks: …"), and a mentor who confirms by link gets a fresh one. Audited.
- **Completeness gate.** A competent result now needs written feedback (at least 10 characters) as well as the
  declaration, on web, mobile and the API, so every file carries a reason for the result.
- **AI query desk.** An assessor or moderator asks about one learner's evidence (decisions, feedback, checklist
  notes, logbook days). Before anything is sent, the learner's and mentors' names, the employer, ID numbers, phone
  numbers and emails are replaced with placeholders. The AI is instructed to explain and never to decide; the
  answer is shown as "Help only. The judgement is yours." The audit log records only that a query happened and how
  many items were replaced, never the question or the answer. Off until HQ adds the AI key.

## Files
- API: `Assessment/{SendBacks,QueryDesk,Redactor}.php`, `Api/V1/Assessment/AssessorDeskController`, routes
  `/assess/enrolments/{e}/send-back` (GET, POST) and `/assess/enrolments/{e}/ask`, `Decisions` (gate).
- Web: `components/assessment/AssessorDesk.tsx` (lazy) on the run review and observation pages; `DecisionForm`
  gate; locale prefix `ad` (QA part, 10.5 KB).
- Mobile: `staff/decide.tsx` gate.
- Tests: `AssessorDeskTest` (2), gate cases in `AssessorWorkspaceTest`, web `assessor.test.tsx` (desk + gate).

## Checks
API full suite, PHPStan, Pint; web 470 tests, first load 159.6 KB; mobile 71 tests.

## Gaps we fill and best recommendations
| Gap against leaders | What we do | When |
|---|---|---|
| Corrections only go one way (moderator → assessor) | Assessor sends back to learner and mentor with a reason | This sprint |
| Competent results with empty files | Feedback + declaration required for every result | This sprint |
| Assessors stuck on long portfolios | Redacted AI desk that explains and never decides | This sprint |
| Learner replies to a send-back | Learner attaches the new evidence straight from the message | Proposed later |
| External moderator visit pack | One-click pack per sample | Proposed later (U7-5) |
