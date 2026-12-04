# Sprint 9: consolidated performance reports for providers and HQ

Muzi's first feedback asked for a **consolidated learner performance report**, and for moderators and QCTO
verifiers to be able to monitor progress. This sprint turns everything the platform already records into
reports that people act on, not just read. The records come from:
- simulator runs, stars and strengths;
- lessons and tests;
- practical decisions;
- workplace days;
- attendance.

## Requirements
1. **One learner, one page** (the consolidated report), for staff and for the learner. It shows:
   - attendance;
   - simulators: best score, stars and tries;
   - strengths and weak areas per outcome, with the simulator or lesson that fixes each weak area;
   - lessons and tests;
   - practical decisions;
   - workplace days;
   - the job-ready checklist;
   - the overall readiness for EISA.

   It downloads as a PDF with the locked footer. Each download is audited.
2. **One class, one page.** It shows:
   - the pipeline: enrolled → started → practising → job-ready → competent → Statement of Results;
   - an **outcome heatmap** (which outcomes the class finds hard);
   - the **hardest steps** across the class's simulators;
   - attendance;
   - an at-risk list with the reason and one action for each.
3. **Provider reports** (`/admin/reports`): every class at a glance, with trends over 8 weeks. The trends cover active learners, simulator runs, attendance and decisions. Other parts:
   - seat use per licence;
   - pass rates per programme;
   - CSV export of each table.
4. **HQ reports:**
   - across providers: seats sold and used, active learners, and providers going quiet;
   - across content: for each simulator, runs, pass rate, average stars and **the step where learners fail most**, so HQ and the SMEs know what to improve;
   - CSV export.
5. **Moderators and QCTO verifiers** see the consolidated learner and class reports read-only, within their own permissions. The moderator gets a sampling view in the app (roadmap commitment C1).
6. **Weekly digest:** a Monday-morning email to each provider admin with last week's numbers and the three learners most at risk. Admins can switch it off.
7. **Speed:** report reads stay under the API's 150 ms p95 for standard reads. Weekly figures come from a small daily summary table, not from scanning every attempt.
8. **POPIA:**
   - reports show learners to staff of their own provider only (RLS);
   - HQ sees counts per provider, never learner names;
   - downloads are audited.

## What market leaders do

| Leader | What they do | Weaknesses for our providers and learners |
|---|---|---|
| **Moodle** (reports, gradebook, Learning Analytics) | Logs, activity completion, a gradebook, optional predictive models | Many separate reports and a slow log table. Teachers export to Excel to answer simple questions. No outcome view across simulators, workplace and attendance |
| **Docebo, TalentLMS** (corporate LMS) | Completion and score dashboards, scheduled reports | Reviewers cite weak or rigid reporting. Course-level only (did they finish?), not skill-level (can they do the job?). Nothing on workplace logbooks or attendance |
| **Labster, Transfr VR** (simulation leaders) | Per-simulation scores, a teacher dashboard, skills mastery | Their own simulations only. No attendance, workplace or QCTO decisions. Data stays in their product, with US/EU hosting |
| **Duolingo for Schools, Khan Academy** (engagement leaders) | Class progress at a glance, nudges for inactive learners | Great engagement view, but no assessment or compliance evidence |
| **SA learner-management systems** (various) | QCTO/SETA uploads, NLRD exports | Compliance data entry. Little insight into learning, and desktop only |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Course-completion reports say nothing about job readiness | Everything per **outcome**: simulators, tests, decisions and workplace days on one heatmap | **9.1, 9.2** |
| A teacher sees "Sipho is behind" but not why or what to do | Each at-risk learner gets a reason (quiet for 7 days, attendance under 80%, the same step failed 3 times, not yet competent) and **one action**: nudge, "practise this" link, or call | **9.2** |
| Simulator dashboards don't tell the author what to fix | **Hardest step** analytics: the step where most learners fail first, with the wrong answer they choose most. HQ and the SMEs see it per simulator | **9.3** |
| Reports nobody opens | A **Monday digest email** with three numbers and three learners, so nobody needs to log in to know | **9.4** |
| Learners never see their own report | **"My report"**: the same page for the learner, framed positively ("You're strong at…, practise…"). It can be shared with an employer as a PDF | **9.2** |
| Moderators and verifiers chase evidence by email | The read-only consolidated report, and the moderator's sampling view in the app | **9.2, 9.4** |
| Slow analytics on big tables | A daily summary table and indexed reads, within the 150 ms budget | **9.1** |
| HQ sees learner names across providers (POPIA risk) | HQ gets counts and content analytics only | **9.3** |
| A class-mode follow-up after spotting a hard step | "Run this in class mode" from the hardest-step card | **9.2** |

**Game-like additions (so the report is something learners want to open):**
- The learner report reads like a player profile:
  - the level ring, stars and badges at the top;
  - a "skills radar" (strong, growing or weak) per duty area;
  - the next "quest": the one simulator that would lift their weakest outcome most.
- Class reports show a "most improved this week" learner (opt-in league learners only, as in W3).

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **9.1** | **API: the consolidated learner report and the PDF; the class report** (pipeline, outcome heatmap, hardest steps, at-risk with reasons and actions); a daily summary table with its nightly job | Tests (contents, permissions, tenancy, audit, speed on a seeded class) |
| **9.2** | **Web:**<ul><li>"My report" for learners;</li><li>the learner report for staff, moderators and verifiers;</li><li>the class report with the heatmap, hardest steps ("practise this" and "run in class mode") and the at-risk actions</li></ul> | Tests; budgets |
| **9.3** | **Provider reports** (`/admin/reports`): trends, classes, seats, pass rates, CSV. **HQ reports:** providers (counts only), content analytics with the hardest step per simulator, CSV | Tests |
| **9.4** | **Weekly digest email** (queued, switch-off, audited); the moderator's sampling view in the app; the browser journey opens a learner report; roadmap commitments updated; report | Report merged |

## Roadmap commitments moved forward
- **C1 (staff mobile tools):**
  - facilitator, mentor, assessor sign-off and the manager's dashboard were delivered in Sprint 8;
  - the moderator's sampling view comes in 9.4;
  - assessor photos from the phone stay open (W6).

## Honest limits
- Hardest-step analytics need real runs. The demo shows them from the seeded runs, and they become meaningful with Muzi's pilot learners.
- The digest email uses the existing mail settings. Until a mail service is configured on the server, it goes to the log.
