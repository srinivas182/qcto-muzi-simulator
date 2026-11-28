# Evidence retention and storage policy

*Sprint 5.6. Applies to every training provider on SimuWork. Developed and Maintained by Mayura Consultancy Services.*

This policy says what assessment evidence SimuWork keeps, for how long, who can see it, and when it is
deleted. It follows POPIA: keep only what the assessment needs, keep it safe, and delete it when it is no
longer needed. The record periods below are defaults. **Each provider must confirm them with the QCTO and its
Assessment Quality Partner (AQP)**; the setting `EVIDENCE_LOGBOOK_PHOTO_YEARS` can be changed per deployment.

## What is kept, and for how long

| Evidence | Kept | Who can see it | Then |
|---|---|---|---|
| Test sittings: questions shown, answers, marks, result, device, timing | For the life of the learner record | The learner (own result), assessors, moderators | Kept with the learner record |
| Camera-check photos (only if the provider switched them on and the learner agreed) | **90 days** after the result is final | Assessors and moderators only | Deleted automatically every day; **never** exported |
| Real-job simulator runs (every move) and their SHA-256 fingerprint | For the life of the learner record | Assessors, moderators; exported in the PoE | Kept |
| AI roleplay turns (Sprint 6.3b, only if the provider switched it on): the learner's typed reply, the AI customer's answer, and whether it covered the step | Same as the run they belong to: the life of the learner record | Assessors and moderators (in the run replay) | Kept with the run; deleted with the enrolment. Only the scenario text and the learner's reply go to the AI provider, never a name or ID; learners are told not to type personal details |
| Assessor decisions, observation checklists, feedback, declarations | For the life of the learner record | The learner (result and feedback), assessors, moderators | Kept; a decision withdrawn after moderation is kept and marked "withdrawn" |
| Moderation and appeals | For the life of the learner record | Moderators; the learner sees their appeal's outcome | Kept |
| Workplace logbook days (date, hours, outcomes, note, mentor confirmation) | For the life of the learner record | The learner, provider staff | Kept |
| Workplace logbook photos (150 KB or less each) | **5 years after the learner finishes** (default) | The learner, provider staff | The photo is deleted; the day stays |
| Mentor details (name, cell number, employer, town or branch; never a street address) | While the placement is current | Provider staff (the learner sees the name only) | Kept with the placement |
| Mentor links | 30 days, or until replaced | Only the mentor, after a one-time code to their phone | Removed 90 days after expiry |
| Accommodations (extra time, read-aloud) | While the learner is enrolled | Assessors | **The reason is never stored** (it may be health information); keep any documents in the provider's own file |
| Statement of Results and Statement of Work Experience | Re-created on demand from the record | The learner, staff with `eisa.manage` (the full ID only with `learners.reveal_id`) | — |
| Background PoE exports (ZIP) | 24 hours | Only the person who asked | Deleted automatically |

## Storage

- Photos (logbook and camera-check) count towards each provider's storage, **5 GB by default** (`EVIDENCE_QUOTA_MB`).
  At 150 KB per day, 200 learners × 60 workplace days use about 1.8 GB.
- When storage is full, new photos are refused with a clear message; everything else keeps working.
- All evidence is stored privately (never on a public URL) and is reached only through signed-in, permission-checked requests, inside the provider's own row-level-security boundary.

## Audit

Every sensitive action is in the provider's audit log: camera checks switched on and off (with the DPIA
acceptance), photos taken, decisions, moderation verdicts, appeals, accommodations, mentor links sent, days
confirmed, statements issued and downloaded (including whether the full ID was shown), and PoE exports.
