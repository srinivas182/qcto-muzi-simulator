# SF-4e — Signature trail, reminders and the learner's document wallet

Part of SF-4 (see `sprint-sf4.md`). Approved with the SF-4 plan (Srini, 19 Dec 2026). Two small PRs:

| Sub-sprint | What | 
|---|---|
| SF-4e-1 | Signature trail per class, Remind button, automatic weekly reminders, printable trail |
| SF-4e-2 | Learner document wallet (web and app) |

## What market leaders do
- SA learner-management systems keep a "documents" tab per learner with uploaded scans; signatures are on paper.
- E-signature tools (DocuSign, SignRequest) keep an audit trail per envelope and send reminders, but know nothing about
  learnerships: the academy has to check five different envelopes per learner.

## Their weaknesses
- No single view of which learner still owes which signature before the SETA visit.
- Reminders are per envelope, not per learner or per class; mentors are not in the system at all.
- Learners cannot see or download their own letters and statements, so they ask the academy for copies.

## SF-4e-1 — Signature trail and reminders

For every learner in the class (not withdrawn or no-show), one row per signature:

| Signature | Signed when | Remind sends |
|---|---|---|
| Contract: learner, employer, academy (each signer) | the signer signs the contract link | a new contract link (old one stops) |
| Induction: learner | the learner signs in the app | an SMS/WhatsApp with the induction page |
| Induction: academy countersign | staff countersign | (staff task; link to the class) |
| Statement of Work Experience: mentor | the mentor signs; "out of date" when more days were confirmed since | a new mentor link asking to sign |
| Letter of registration and acceptance | issued (academy signs automatically) | (staff issue it from the class) |

- Each signed item shows the typed name, date and how it was signed (link, account, in person).
- **Remind** at most once a day per item; every reminder is audited and shown as "Reminded <date>".
- **Automatic reminders** in the daily `projects:remind` run, at most weekly per item and at most 4 times:
  - mentor: placement ended (or confirmed days without a signature for 14 days) and the statement is unsigned or out of date;
  - learner: induction not signed 3 days after enrolment (learners who turned reminders off are skipped);
  - contract signers: link sent more than 7 days ago and still unsigned.
- **Print signature trail**: a PDF on the letterhead, numbered and QR-checked, for the verification file.
- Only names and dates go into the trail; no ID numbers. Messages carry no learner data beyond the first name.

## SF-4e-2 — Learner document wallet
- The learner sees every document issued to them (acceptance letter, induction, statement, SoR when issued) with number,
  date and a download, on web (`/learn/documents`) and in the app; withdrawn documents show as withdrawn.
- Downloads only the learner's own documents (tenant RLS + enrolment ownership), audited.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| One view of every signature for a class, before the visit | SF-4e-1 |
| Remind any missing signer in one click, mentors included | SF-4e-1 |
| Automatic, capped reminders so nobody is chased by hand or spammed | SF-4e-1 |
| Statement out of date when more days are confirmed after signing | SF-4e-1 |
| Printed trail for the verification file | SF-4e-1 |
| Learners download their own letters and statements, on the phone | SF-4e-2 |
| Bulk "remind everyone missing X" | proposed for later |
| Reminder in the learner's home language | proposed for later (needs approved WhatsApp templates per language) |

## SF-4e-1 report (delivered)
- `signature_reminders` table (RLS) and `App\Documents\SignatureTrail`: `for()`, `remind()`, `autoRemind()`, `pdf()`.
- API: `GET /cohorts/{cohort}/signatures` and `.pdf` (classes.view); `POST /cohorts/{cohort}/signatures/remind` `{enrolment_id, item}` (learners.manage).
- Reminders reuse the existing channels: a new contract link (`Contracts::resend`), a text to the learner with the
  induction page, a new mentor link that asks for the statement (`MentorConfirmations::sendLink(..., 'statement')`).
  Audited as `signatures.reminded`; the printed trail as `signatures.trail_printed`.
- Automatic reminders run in the daily `projects:remind` (07:20 SAST).
- Web: **Signature trail** card on the class exit page (only learners still owing by default; "show every learner").
  Strings in en/af/zu/xh (part `sgt`, web only).
- Tests: SignatureTrailTest (trail states, manual reminders and limits, weekly automatic reminders capped at 4, printed
  trail) and classExit.test.tsx. All checks pass: 545 API tests, 501 web tests, first load 160.8 KB.
