# Sprint 9 report: consolidated performance reports

## What people get
**Learners: "My report"** (web, and a PDF to share with an employer), laid out like a player profile:
- a header with:
  - the level ring;
  - stars and the streak;
  - **"Your next quest"**: the one simulator that would lift their weakest outcome, with a **Play** button.
- tiles: programme done, attendance, lessons and workplace days;
- a **skills radar** with every outcome listed (practise first, strong last) and a "Practise" link on each;
- simulators with best scores and stars;
- "On the way to your certificate": knowledge, practical, workplace and the Statement of Results, with each task's result;
- the badges earned.

**Facilitators, managers, moderators and QCTO verifiers**
- **The learner report:** the same page, read-only. Learner names on class progress and the class report open it.
- **The class report** has four parts:
  - **The pipeline:** enrolled → started → practising → job-ready → competent → Statement issued.
  - **Hardest steps:** where most of the class goes wrong first, and the wrong answer they pick most, with a link to run it together in class mode.
  - **Needs you:** each learner with a reason and one action:
    - quiet for 7+ days → nudge;
    - attendance under 80% → call;
    - stuck on a simulator after 3 or more runs → class mode;
    - not yet competent → plan a re-assessment.
  - **Outcomes by learner:** a heatmap, with how strong the class is on each outcome.

**Provider admins: Reports** (`/admin/reports`)
- 8-week trends: learners active, simulator runs, attendance and competent decisions. Hover a week to see its number.
- Every class with its progress and attendance, and "N below 80%" / "N quiet".
- Seats used per licence.
- Real-job pass rate and competent rate per programme.
- A CSV of each table (export permission, audited).
- **A Monday digest email** with last week's numbers and the three learners who most need someone. It can be switched off in Academy settings (audited).

**HQ: Reports** (`/hq/reports`)
- Every provider: seats used and sold, active this week, last activity, **"Going quiet"**.
- Every programme: runs, pass rate and simulators.
- Pick a programme to see each simulator's runs, pass rate and average, with **its hardest step and the wrong answer chosen most**. This tells HQ and the SMEs what to improve.
- Counts only: **no learner names reach HQ** (tested).

**Staff app**
- The moderator gets the sampling queue (appeals first), and agrees or sends back with a note from the phone.

**Under the hood**
- A nightly per-provider summary (`daily_stats`) keeps trends fast.
- The class report for 200 learners uses 28 queries in about 160 ms in the test (bounded, not per learner).

## Checks
| Check | Result |
|---|---|
| API tests | Covered:<ul><li>the learner report's contents (own, staff, other learner, other provider);</li><li>the PDF (audited);</li><li>the class report's pipeline, hardest step with the most chosen wrong answer, and the stuck risk with its action;</li><li>the nightly numbers (safe to run twice, per provider);</li><li>provider reports and CSV permissions (audited);</li><li>HQ counts-only;</li><li>the Monday digest (admins only; switch-off honoured and audited);</li><li>the moderator on the staff home;</li><li>bounded queries for 200 learners.</li></ul>**338 tests pass** |
| Web tests | My report (next quest, radar, weakest first, PDF link), class report (pipeline, hardest step, nudge), provider reports, HQ hardest steps: **188 pass** |
| App tests | The moderator agrees a sampled decision; the footer shows on the new screen: **59 pass** |
| Browser journey | Thandiwe opens "My report". The admin opens Reports, then the Cellphone Repair class report. **All three journeys pass** |
| Budgets | First load 161.1 KB of 170. App bundle 3.40 MB of 3.5: web-only texts are now dropped from the app at build time, which also fixed Sprint 8's over-budget build |
| Found and fixed | The radar and some check boxes used a colour variable that did not exist, so they rendered grey. They now use the brand colour. Heatmap outcomes now sort in code order, and outcomes with no simulator yet have their own legend |

## Gaps we fill and best recommendations
| Gap against the leaders | Done, or recommended next | When |
|---|---|---|
| Course-completion reports say nothing about job readiness (Docebo, TalentLMS, Moodle) | Everything per outcome: radar, heatmap, readiness | **Done** |
| "Sipho is behind", but not why or what to do | A reason and one action per learner | **Done** |
| Simulator dashboards don't tell authors what to fix (Labster, Transfr) | Hardest step and the most chosen wrong answer, per class and for HQ | **Done** |
| Reports nobody opens | The Monday digest email | **Done** |
| Learners never see their own report | "My report" as a player profile, with the next quest | **Done** |
| HQ seeing learner names across providers | Counts only | **Done** |
| Moderators chase evidence by email | Read-only reports and the app's sampling queue | **Done** |
| "Most improved this week" on the class report | Opt-in league learners only | W6 (needs real activity to be fair) |
| Scenario Studio shows the hardest step next to the step being edited | Authors fix it in place | W4/W6, with SME feedback |
| A WhatsApp digest instead of email for admins who live on their phones | Same three numbers | Sprint 12 (needs a WhatsApp Business sender) |
| A predicted finish date per learner | From pace so far | After the pilot (needs real pace data) |
| "My report" in the app | Same page, native | W6 |

## Roadmap commitments
- **C1 (staff mobile tools):**
  - Delivered in the app: the facilitator (registers, QR code, marking by hand), the mentor (confirm or query days), the assessor (sign off a run), the moderator (sampling queue with notes) and the manager (headline numbers, learners below 80%).
  - **Still open:** assessor evidence photos from the phone, planned for W6.

## Honest limits
- **Hardest-step analytics need runs.** The demo shows the mechanics; real insight comes with Muzi's pilot learners.
- **The digest email** needs a mail service set on the server (`MAIL_*`). Until then it goes to the log.

## Next
W4: avatar intros, animated explainers, flashcards and recaps. It needs an avatar provider account. Until Srini sets one up, W4 builds everything else, and the avatar slot falls back to the animated narrator.
