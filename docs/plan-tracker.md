# Plan tracker: the original 72-sprint estimate, and where we are

The original estimate was **about 72 two-week sprints** for a core team of about 24 people, plus an outsourced 3D art studio and SMEs from Muzi's side, including the v1.2 additions. It has three tracks that run in parallel:

- **A. Platform: 36 sprints.** 31 from the original plan, plus 5 from Muzi's feedback: selfie and GPS attendance, consolidated reports, moderation, EISA readiness and the QCTO review portal.
- **B. 3D engine: 5 sprints.** Tools and physics, graphics tiers and offline packs, AR, embedding in the app and browser, and replay against the expert.
- **C. Simulator content: 31 sprints.** The Cellphone Repair flagship takes 4; the 7 software-based programmes take 2 each; the 2 conversation-based programmes take 2 each; the 3 heavy-3D programmes take 3 each.

Our build sprints (1, 2, 3 and so on) are a different unit. Each one bundles several sub-sprints, with one PR each. So far: **6 sprints, 50 sub-sprints, 59 merged PRs**. This tracker maps the estimate's scope to what is built.

Status: ✅ built and merged · ⚠️ partly built · ❌ not built · 🧑 needs people or suppliers, not code

## Track A: Platform (36 in the estimate)
| Scope | Status | Where |
|---|---|---|
| Identity, OTP sign-in, multi-tenancy with RLS, roles, audit, POPIA consent, four languages, locked footer | ✅ | Sprint 1 |
| Web shells (HQ, provider, learner) and the mobile app shell, design system | ✅ | Sprint 1 |
| Programme catalogue (13 programmes, outcomes), versions, coverage | ✅ | Sprint 2 |
| Packages per programme and seat, licences, seat pool, invoices, EFT and gateways, seller settings | ✅ | Sprint 3 |
| Providers, centres, staff, learners, enrolments, QCTO learner details | ✅ | Sprints 2–3 |
| Lessons, Course Studio, AI lesson drafting, translations and review, offline packs, AI coach | ✅ | Sprint 4 |
| Assessment plans, question banks, tests, camera checks | ✅ | Sprint 5 |
| Workplace logbook, mentor links, evidence, assessor workspace and run replay | ✅ (web) | Sprint 5 |
| **Moderation** (feedback item) | ✅ | Sprint 5 |
| **EISA readiness** (feedback item) | ✅ | Sprint 5 |
| **QCTO review portal** (feedback item) | ✅ (QCTO reviewer role and access) | Sprint 5 |
| Results, statement of results, evidence retention | ✅ | Sprint 5 |
| HQ production board, quality gates, review queue, AI key in Settings | ✅ | Sprint 6 |
| Deployment, backups, monitoring, end-to-end journey test | ✅ done (deploy on the VPS pending) | **Sprint 7** |
| **Selfie and GPS attendance registers** (feedback item) | ❌ | Planned |
| **Consolidated learner performance report, strengths and weak areas** (feedback item) | ❌ | Planned |
| Staff tools in the mobile app (facilitator, mentor, assessor, moderator, manager), commitment C1 | ❌ (web works on phones) | Planned |
| Provider website builder on own domain, and online enrolment (M20), commitment C2 | ✅ | Sprint 10 |
| Animated video courses with narration, and flashcards and recaps | ❌ narration and video need 🧑 voice and avatar providers | Planned |
| Scenario levels (beginner, intermediate, advanced) | ❌ | Planned |
| iPhone build and App Store | ❌ configured, not built; 🧑 needs an Apple developer account | Planned |
| WhatsApp messages | ⚠️ built; 🧑 needs Meta template approval | Waiting |

## Track B: 3D engine (5 in the estimate)
The estimate assumed **Unity**. In Sprint 4 we chose a **web 3D engine (three.js)** instead:
- it runs in the browser and in the app from the same scene files;
- the app's offline view is 134 KB, against tens of MB for a Unity build;
- nothing has to be installed from a store;
- it works on budget Android phones.

| Scope | Status |
|---|---|
| Graphics tiers (Simple and Detailed) and offline packs | ✅ (Detailed needs 🧑 3D models from the art studio) |
| Embedding in the app and the browser | ✅ |
| Replay | ⚠️ the assessor sees every move; **comparing with an expert's run** is not built |
| Tools and physics | ⚠️ tap, place, choose and type, with state-based consequences; **no physics** (dropping, gravity, cables) |
| AR (place the bench in the room through the camera) | ❌ |

## Track C: Simulator content (31 in the estimate)
| Scope | Status |
|---|---|
| Kits that every programme's content uses: 3D bench, desktop, conversation | ✅ (Sprint 6) |
| AI drafting of lessons, simulators and questions per duty area; SME review queue | ✅ (Sprint 6) |
| Demo content (Technical Support: 3D PC bench, a service-desk call, a counter handover) | ✅ |
| **Cellphone Repair flagship** | ❌ to draft; 🧑 SME review, and detailed 3D models from the art studio |
| The other 12 programmes | ❌ batch 1 (6 programmes, 232 AI calls) and batch 2 (7 programmes, 261 AI calls) ready to draft once the AI key is saved; 🧑 SME review |

**Content is now mainly people's time, not code:** SME review, 3D art for Detailed, and voices.

## Remaining build, in order (agreed 29 Nov 2026)
Srini approved the "wow" sprints (W1–W6) and the provider recommendations on 29 Nov 2026:
- **Voice:** Azure Speech for English, Afrikaans and isiZulu; ReadSpeaker for isiXhosa (or for all four). The audio is made once when content is published, so it goes into offline packs. Muzi's SMEs pick the voices by ear.
- **Avatar:** HeyGen or Synthesia, for short intros per duty area only. The aim is a custom avatar of a real South African presenter.
- **3D models:** CC0 libraries (Poly Haven, Kenney, Quaternius) for generic props; AI generators (Meshy, Tripo) for specific items; a 3D artist for the flagship's hero models. All models are compressed to about 300 KB per scene.

| # | Sprint | Status |
|---|---|---|
| 7 | Go live for the demo: Docker, deploy.sh, backups, monitoring, journey test, demo reset | **Done** (report: `docs/sprints/sprint-07-report.md`) |
| W1 | Detailed 3D: lighting and shadows, detailed models, animations, effects, camera fly-in; Cellphone Repair flagship in full detail | **Done** (report: `docs/sprints/sprint-w1-report.md`; real-phone numbers pending) |
| W2 | Sound and voice: lessons read aloud in four languages, customer voices in calls, sound effects | **Done** (report: `docs/sprints/sprint-w2-report.md`; listening check needs the voice keys) |
| C1 | A "wow" simulator for every programme: 33 simulators across all 13, Simulator gallery, five looks with previews | **Done** (report: `docs/sprints/sprint-c1-report.md`; SME sign-off pending) |
| W3 | Learner delight: PC bench rebuilt, stars, XP, levels, streaks, badges, game-feel finish, replay against the expert, strengths map, class league | **Done** (report: `docs/sprints/sprint-w3-report.md`) |
| 8 | Attendance (selfie and GPS) and staff tools in the mobile app | **Done** (report: `docs/sprints/sprint-08-report.md`; phone check of the new APK pending) |
| 9 | Consolidated performance reports for providers and HQ | **Done** (report: `docs/sprints/sprint-09-report.md`) |
| W4 | Avatar intros, animated explainers, flashcards and recaps | **Done** (report: `docs/sprints/sprint-w4-report.md`; real avatar video waits for the HeyGen key) |
| 10 | Provider websites and online enrolment | **Done** (report: `docs/sprints/sprint-10-report.md`) |
| 11 | Desk apps for batch 2: code editor with tests (Systems Development), flight planner (Drones) | **Done** (report: `docs/sprints/sprint-11-report.md`; drone rules wait for the SME) |
| W5 | Talk and AR: speak replies in calls (speech-to-text), place the bench on a real table (Android), rush hour | **Done** (report: `docs/sprints/sprint-w5-report.md`; AR needs an ARCore phone check) |
| W6 | Polish: onboarding tour, micro-animations, website taster, most improved, attendance badge, mistake cards, rush league, selfie per register | **Done** (report: `docs/sprints/sprint-w6-report.md`); W6b after real learners |
| — | **Deploy and show Muzi** (`docs/demo-muzi.md`) | Next (Srini) |
| 12 | Launch (iPhone last): iPhone, first-language review, real budget-phone tests, load and security tests, AI monthly cap | Pending |
| — | Content for all 13 programmes: AI drafting, SME review, publishing | Runs alongside, driven by SME time |
