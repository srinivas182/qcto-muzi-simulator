# Sprint 5 report: Assessment, workplace evidence and results

**Status:** complete. Eleven sub-sprint PRs (#37–#47, after the spec in #36), each merged only with CI fully
green: API, web, mobile, the Android release build with its size budget, and cold start.

## What was delivered

| Sub-sprint | Delivered |
|---|---|
| 5.1a Assessment plan | HQ builds each programme's summative tasks by QCTO component (knowledge test, real-job simulator, observation, logbook); question bank with AI draft and expert review per language; coverage of every outcome; versions carried forward |
| 5.1b Tests | Server-timed sittings with shuffled questions and options, one sitting per attempt, attempt limits; answers kept offline with a 15-minute grace; automatic marking plus assessor marking of short answers; "revise these" outcomes |
| 5.1c Camera check | Optional, switched on by the provider with a DPIA tick; learner consent each time, or a supervised sitting instead; four 60 KB photos; assessor and moderator only; deleted after 90 days |
| 5.2a Assessor workspace | One review queue; move-by-move replay of real-job runs; SHA-256 evidence fingerprint; competent / not-yet-competent decisions with feedback linked to the exact step or lesson; limit on opportunities; marking screen with photos |
| 5.2b | Offline sign-off for observations, recorded once; accommodations (extra time on the server clock, read-aloud) with no reason stored; feedback on the phone |
| 5.3a Workplace logbook | Placement and mentor; daily check-in against the workplace outcomes; photos of 150 KB or less, compressed on the device; offline; up to 14 days late |
| 5.3b Mentor confirmation | WhatsApp/SMS link plus a one-time code to the mentor's phone, or a mentor account; confirm, ask or confirm all; Statement of Work Experience PDF |
| 5.4 Internal moderation | Automatic sample (every not-yet-competent result, new assessors' first five, a provider-set share); agree or send back (withdrawn decisions stop counting); learner appeals within 14 days; report with the agreement % and CSV |
| 5.5a Results | EISA readiness per learner and cohort with blockers; Statement of Results on the QCTO layout, including *"This Statement of Results is not an Occupational Certificate."*; numbered, issued once, audited; feeds the QCTO learner register |
| 5.5b PoE export | Portfolio of Evidence ZIP per learner or cohort: portfolio PDF, both statements, each run with its fingerprints, logbook photos; never camera photos |
| 5.6 Pilot hardening | 200-learner speed test; bounded queries; background cohort exports; retention policy enforced daily; photo storage limits |

## Quality and speed

- **Tests:** API 293 (about 2,560 assertions), web 127, mobile 46.
- **Static checks:** Pint, PHPStan, oxlint and strict TypeScript, all clean.
- **Web first load:** 152.9 KB of 170 KB. Lazy pages are at most 9.1 KB each.
- **Language files (isiZulu):** learner 8.8 KB, staff 11.6 KB, QA (new) 3.0 KB, HQ 3.4 KB, each limited to 15 KB.
- **Mobile bundle:** 3.32 MB of 3.5 MB. It gained `expo-image-manipulator` for on-device photo compression.
- **At 200 learners:** review queue 24 queries in about 45–75 ms; cohort readiness 19 queries in about 75 ms (it was 1,214). Both are guarded by a test.
- **POPIA:**
  - camera checks are off by default, need a DPIA, consent each time and an alternative, and are deleted after 90 days;
  - only the accommodation setting is stored, never the reason;
  - placements store a town or branch, never a street address;
  - the mentor's number is visible to staff only and masked on the mentor's page;
  - the full ID number appears only for the learner and for staff with `learners.reveal_id`;
  - camera photos are never exported;
  - the retention policy is written down and enforced daily;
  - every sensitive action is audited.
- **Tenant isolation:** the new tables (`assessment_tasks` are HQ content; `test_sittings`, `sitting_photos`, `assessment_decisions`, `workplaces`, `logbook_entries`, `mentor_links` and `moderations`) use PostgreSQL row-level security, with cross-tenant tests.
- **Locked footer:** on every new page, including the mentor's public page, and on every PDF (Statement of Results, Statement of Work Experience, Portfolio of Evidence).

## Changes from the plan
- 5.2, 5.3 and 5.5 were each split into two smaller PRs (a/b) to keep sub-sprints small.
- A fourth language file ("qa": assessment, workplace, moderation, results) was added so the staff file stays under 15 KB.
- Text messaging was moved into one shared service used by reminders and mentor links.

## Gaps we fill and best recommendations

### Gaps against the leaders (OneFile, Smart Assessor/OneAdvanced, Aptem/Bud, Cloud Assess, CloudPOE/eduSYMS/P4P), all filled in this sprint
- **Evidence uploaded and trusted.** Here, practical evidence is the real-job simulator run itself, replayed move by move, with a fingerprint so a change shows up.
- **Workplace logbooks on paper,** signed weeks later. Here, learners check in daily on the phone against the QCTO workplace outcomes, and the mentor confirms from their own phone with a one-time code. No account or password is needed.
- **Moderation by spreadsheet.** Here, a rules-based sample is drawn automatically, a sent-back decision stops counting, appeals are tracked, and the agreement % is reported per assessor.
- **Statements of Results typed by hand.** Here, they are generated from the judgements, blocked while moderation or an appeal is open, numbered, and on the QCTO layout.
- **Proctoring that needs a desktop and full video.** Here it is four small photos, phone-first, optional, with consent.
- **Assembling a PoE takes days.** Here it is one click, with checkable fingerprints.
- **Low-data reality.** Here, photos are 150 KB or less, everything works offline, and check-ins can be up to 14 days late.

### Recommendations for interactivity and ease of use

**Done in this sprint**
- Feedback opens the exact simulator step or lesson to redo.
- Learners see their way to the Statement of Results, component by component.
- *Confirm all* for mentors, while each day stays readable.
- Read-aloud and extra time inside the test.
- Offline everywhere: tests, observations, check-ins.

**Proposed for later**
- A visual 3D replay of a run for the assessor.
- AI-suggested feedback snippets per step, approved by the assessor.
- An on-device "no face / two faces" flag for camera checks (no biometrics).
- Nudges: to the learner after 3 days with no check-in, and weekly to the mentor when days are waiting.
- An alert when an assessor's agreement drops below 80%.
- Assigning moderation items to moderators, with their workload.
- Read-only external moderation for the QP (`qcto_reviewer`).
- Accommodations for a whole group at once.
- Bulk Statement of Results for every ready learner.
- A digital signature on statements.
- Statement and PoE templates per AQP once samples arrive.
- Cold storage for old photos.
- A per-provider retention period once AQP periods are confirmed.

## Open items for Srini
1. **WhatsApp templates approved by Meta:** the learner reminder (4 languages) and a new **"mentor link"** template. Until then, SMS is used.
2. **The QCTO/AQP Statement of Results template** and the **retention period** for each AQP Muzi works with, to confirm the layout and the 5-year default.
3. **The DPIA template** for camera checks, to be reviewed by your POPIA adviser. The provider accepts it in the app.
4. Still open from earlier sprints:
   - the Anthropic API key;
   - the TTS voice provider;
   - the avatar-video provider;
   - the pilot cohort and dates;
   - the real-phone C4 check;
   - gateway sandbox tests;
   - the real seller details.

## Proposed next: Sprint 6
To be agreed with Srini. Candidates: the content production pipeline for the other 12 programmes (scenes and question banks), the provider's own website and enrolment funnel, and live class updates with Reverb.
