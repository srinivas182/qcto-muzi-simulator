# SF-4d report — Moderation and verification readiness

Part of SF-4 (see `sprint-sf4.md`). Built 19 Dec 2026.

## What was built

A **"Moderation and verification readiness"** card on each class's exit page. It shows what the SETA's
moderator and verifier will check, section by section, and how much is ready:

| Section | Checks | How it updates |
|---|---|---|
| Provider and people | Accreditation current; registered assessor; registered moderator; QMS policies | Accreditation from the academy's details; the rest ticked by staff |
| Assessment instruments | Tools aligned to the current outcomes; pre-moderated; guides available | Ticked by staff |
| Learner portfolios | Learner agreement; induction checklist; assessment plan; declaration of authenticity; attendance registers; results; workplace logbook; learner details for the SETA | Automatic, from records already in the platform; names the learners still missing each one |
| Internal moderation | ≥25% of portfolios moderated; none left open; moderation report; no SETA queries open | Automatic, except the report (ticked) |
| The visit | Visit arranged; portfolios organised | Ticked by staff |

- Manual ticks keep who ticked, when, and an optional note on where the evidence is (audit trail).
- **Print checklist** gives a PDF on the academy's letterhead with the locked footer, ready for the visit file.
- Centre limits apply: staff limited to one centre only see their centre's classes.
- Tables use row-level security (`verification_checks`).

API: `GET /api/v1/cohorts/{cohort}/verification`, `GET …/verification.pdf` (classes.view);
`PUT …/verification/{key}` with `{done, note}` (learners.manage).

## Gaps we fill and best recommendations

| Gap against the leaders (paper checklists, generic LMS) | What we do | When |
|---|---|---|
| Checklists are filled by hand days before the visit, and missing documents are found on the day | Most learner checks update themselves from the records and name the learners still missing something | This sprint |
| The 25% moderation sample is counted by hand | Counted automatically against the class size | This sprint |
| No record of who confirmed a manual item | Name, date and evidence note on each tick | This sprint |
| Reminders to the people who still need to sign | Signature trail and reminders | SF-4e (next) |
| Learner sees their own documents | Learner document wallet (web + app) | SF-4e (next) |
| SETA-specific checklist wording (MICT, Services, CETA) | Take the generic criteria headings from blank SETA forms when Muzi sends them | Later, when blank forms arrive |

## Checks

PHPStan, Pint, 538 API tests, 496 web tests, lint, build (first load 160.8 KB gzip; flow language parts ≤10.5 KB),
mobile types: all pass locally.
