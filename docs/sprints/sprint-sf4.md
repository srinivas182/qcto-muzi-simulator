# Sprint SF-4 — Exit and quality documents

Approved by Srini, 19 Dec 2026 (with Muzi's answers): SoR in the SETA layout, the Statement of Work Experience signed
by the mentor and the academy, a SETA enrolment report, a moderation and verification readiness checklist, a signature
trail with reminders, and a learner document wallet.

| # | What | Status |
|---|---|---|
| SF-4a | SoR in the SETA layout (Lillian's SoR submission spreadsheet, column for column) | waiting for the spreadsheet |
| SF-4b | Statement of Work Experience: hours per outcome, signed by the mentor and the academy | delivered (below) |
| SF-4c | SETA enrolment report per class, PDF and styled Excel | next |
| SF-4d | Moderation and verification readiness checklist from the MICT reports | after |
| SF-4e | Signature trail, missing-signature reminders, learner document wallet (web and app) | after |

## What market leaders do
- SA learner-management systems export a logbook summary that the mentor prints and signs by hand.
- Global LMSs keep workplace evidence uploads but have no mentor sign-off.

## Their weaknesses
- The mentor signs paper, often weeks later. Pages go missing, and nothing ties the signature to the days.
- Hours per outcome are added up by hand.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Mentor signs the statement from the same link (with phone code) or account used to confirm days | SF-4b |
| The signature says how many confirmed days it covers; later days ask for a new signature | SF-4b |
| Hours per workplace outcome, shared fairly when a day covers several outcomes | SF-4b |
| Academy signature, number and QR on the letterhead (from SF-3a) | SF-4b |
| Reminder to the mentor when the placement ends unsigned | proposed for SF-4e |

## SF-4b report (delivered)
- `workplaces.mentor_signed_name/at/via/days`.
- `MentorConfirmations::statements()` and `signStatement()`. The mentor types their full name; the signature covers the confirmed days so far. Audited as `workplace.statement_signed_by_mentor`.
- API: the link's `GET /mentor/{token}/days` and the account's `GET /mentor-days` now include the statements. `POST /mentor/{token}/statement` (with the phone-code session) and `POST /mentor-days/statement`.
- `Logbook::summary()` adds `outcome_hours`: a day's hours shared over the outcomes practised that day.
- The statement shows days and hours per outcome, the mentor's electronic signature (name, date, how signed, days covered, and any days confirmed since), and the academy signatory.
- Web: a **Statement of Work Experience** card on the mentor's link page and on the mentor account page. Strings in en/af/zu/xh (own part `mst`, web only).
- Tests: LogbookTest (sign by link, session required, PDF shows hours and the mentor's signature) and logbook.test.tsx.
