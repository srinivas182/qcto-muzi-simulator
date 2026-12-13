# Sprint R1–R2: role dashboards (13 Dec 2026)

Srini, 13 Dec 2026: "make sure every role dashboard are clean, best user experience, complete one after other". The learner home and course player came first (`sprint-learner-ux.md`). This sprint covers the provider staff home (`/admin`) and HQ's home (`/hq`). Before it, both showed only a greeting banner and a grid of menu links ("Numbers and charts are coming").

## What leaders do

- **Docebo, TalentLMS, Absorb:**
  - An admin home of KPI tiles (active users, completions, seats).
  - An instructor home of "my courses" with progress, plus a grading queue.
- **Canvas:**
  - A to-do list per role (to grade, to submit), with course cards.
- **Moodle Workplace:**
  - Dashboard blocks per role.

## Their weaknesses for our providers

- Their KPIs are about courses, not QCTO work. Attendance below 80%, practical runs waiting for an assessor, moderation and workplace logbooks are missing or buried in reports.
- One person often holds several roles at a small academy (manager, facilitator and assessor), so separate dashboards mean jumping between screens.

## What we built

### Provider home (`/admin`)

It is one page, and each part shows only to people whose role can use it. It is built on `GET /staff/today`, the same call as the staff app.

- **At a glance (manager):** learners, attendance this week, learners below 80% (highlighted), and simulator runs this week. Each tile opens the matching page.
- **My classes (facilitator):** up to four class cards with progress, learners and quiet learners, plus Class mode and the progress grid.
- **Today's registers:** with counts, opening the register.
- **To assess (assessor):** runs, observations and tests waiting, with the next runs to judge (score, or "critical mistake").
- **Moderation:** what is waiting, and the next items.
- **Workplace days (mentor):** how many wait for confirmation.

### HQ home (`/hq`)

- **At a glance:** training providers, seats used out of seats bought, learners active this week, simulator runs, and items waiting for expert review (highlighted).
- **Programmes:** simulators, runs, providers and pass rate per programme, opening each programme.
- **Providers gone quiet:** with seats used, opening each provider.

### Both

- The hero banner became a compact greeting.
- The set-up checklist and quick links stay below.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Course KPIs only | QCTO work in the tiles: attendance below 80%, runs to judge, moderation, logbook | This sprint |
| One person, many roles | One home, with sections per role | This sprint |
| HQ blind to quiet providers | Quiet providers list | This sprint |
| Trends | Week-on-week sparklines on the tiles | Proposed for later |
| Launch and video status on HQ home | Programme launch progress and videos in progress | Proposed for later |
| Staff app parity | The same sections in the app's staff home (it has most today) | Proposed for later |

## Checks

- `dashboards.test.tsx`: the provider home (numbers, classes, registers, assessments) and the HQ home (tiles, programmes, quiet providers).
- Full web suite: 259 passed.
- First load 168.1 KB.
