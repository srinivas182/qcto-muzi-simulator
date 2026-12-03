# Sprint W3: learner delight (simulators learners want to come back to)

**Goal:** learners should open the app the way they open a favourite game. They come back for a short run every day, they replay to beat their best, and they can feel themselves getting job-ready. Srini's instruction (3 Dec 2026): the simulators should be the kind learners "get addicted to and love to use, like popular games".

**Requirements:**
- Rewards must reward **competence**, not clicking. The scores stay the same honest scores assessors see.
- Everything works from the **offline pack** and catches up when the phone reconnects.
- It works in **all four languages**.
- **POPIA:** nothing is shown to other learners unless the learner opts in.
- The **first load stays under 170 KB**.
- No new tables are needed for stars, XP, levels, streaks and badges: they are computed from attempts the platform already records. The one exception is the leaderboard opt-in.

## What market leaders do

| Leader | What hooks people | Weaknesses for our learners |
|---|---|---|
| **Duolingo** | Daily streak, XP, weekly leagues, hearts, celebrations at the end of every lesson, five-minute sessions | Streak anxiety and guilt notifications. XP rewards grinding easy lessons. Leagues are random strangers. Shallow skills |
| **Kahoot** | Live competition, music, a podium | Rewards speed over thinking. Only works live, in class |
| **Khan Academy** | Mastery levels per skill, "practise this next" | Points and badges largely ignored; feels like school |
| **TryHackMe / Hack The Box** (cyber) | Streaks, ranks with titles, room badges, leaderboards | Leaderboards dominated by the top 1%, demotivating for beginners; laptop and data heavy |
| **Transfr, Interplay, Labster** (simulations) | Realistic simulations, scores, certificates | Very little game feel: a score at the end, then nothing pulls you back. No streaks, no replay goals, no social |
| **Mobile games** (Candy Crush, Angry Birds) | 1–3 stars per level, "beat your best", short levels, juicy feedback (sound, motion, confetti), a map of progress | They exploit compulsion (loot boxes, pay to win): never acceptable in learning |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Simulations feel like tests, not games | **Stars (1–3) per simulator** from the real score: 1 star for finished, 2 for passed, 3 for 90+ with no critical mistake. "Beat your best" on every card | **W3.2, W3.3** |
| Grinding beats learning (Duolingo) | **XP that rewards competence**: more for real jobs, first-time-right and improving your best. Practice XP is capped per simulator per day, so replaying an easy one 50 times doesn't help | **W3.2** |
| No sense of growing into the job | **Levels per programme** with workplace titles: Trainee → Apprentice → Technician → Senior Technician → Workshop Pro | **W3.2, W3.3** |
| Streak guilt | **A kind streak**: one activity a day keeps it, one free "rest day" a week keeps it alive, and no shaming messages. Plus a weekly goal the learner picks | **W3.2, W3.3** |
| Badges nobody cares about | **Badges that mean workplace pride**: "Safety first" (10 runs with no critical mistake), "Customer champion" (all calls 3 stars), "First-time fix", "Night shift" (offline runs), one per duty area completed | **W3.2, W3.3** |
| A score at the end, then nothing | **Game-feel finish**: stars appear one by one, XP counts up, confetti on a new best, a level-up moment, then "Next: try the other fault". Reduced-motion users get the same without animation | **W3.3** |
| Mistakes feel like failure | **Replay against the expert**: your moves next to the expert's, step by step, with the "why" for each difference | **W3.4** |
| Generic "practise more" | **Strengths map**: every outcome as strong, getting there or weak, with one tap to the simulator that trains it | **W3.4** |
| Leaderboards that crush beginners | **Opt-in weekly class league**: your class only, resets every Monday, shows "you vs. last week", and first names only for those who opt in (POPIA) | **W3.5** |
| Plain first programme | **PC bench rebuilt** for Technical Support (layers, PSU, cables, RAM that clicks, sparks on a live board) | **W3.1** |
| Short attention spans | Every simulator already fits 5–12 minutes. **"Quick run"**: one random fault, about 3 minutes | Proposed for W6 |
| Pressure and flow | **"Rush hour"** mode: three customers in a row against the clock | Proposed for W5 |
| Never acceptable | Loot boxes, pay-to-win, buying streaks, notifications that shame. **We will not build these** | — |

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **W3.1** | **PC bench rebuilt** to the C1 standard: tower with a side panel that comes off, PSU and cables, RAM that seats with a click, GPU, front panel, monitor showing POST messages. TS-S01's objects keep their ids, so the expert-reviewed scenario still works | TS-S01 expert run 100; screenshot check |
| **W3.2** | **Rewards engine** (API), computed from attempts: stars, best score, XP with caps, levels per programme, streak with a weekly rest day, weekly goal, badges. Served from `/learn/enrolments/{id}/rewards` and summarised on the learner home | Tests for every rule, including the caps, the rest day and time zones |
| **W3.3** | **Game feel** (web and app):<ul><li>a finish screen with stars, XP count-up, confetti and level-up;</li><li>stars and "beat your best" on simulator cards;</li><li>a level ring, streak flame and weekly goal on home;</li><li>a badges page;</li><li>sounds from the W2 kit, and reduced motion respected</li></ul> | Tests; first load under budget |
| **W3.4** | **Replay against the expert** (from the learner's own runs) and the **strengths map** with "practise this next" | Tests |
| **W3.5** | **Opt-in weekly class league** (your class, Monday reset, first names only for those who opt in, consent recorded) | Tests for opt-in, privacy and tenant isolation |
| **W3.6** | Browser journey extended (a learner earns stars and sees them), and the W3 report | Report merged |

## Honest limits
- Game feel is judged by people, not tests. Muzi's learners should try it in W6.
- The XP and level numbers are a first guess and can be tuned in one place.
