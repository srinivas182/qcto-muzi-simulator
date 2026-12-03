# Sprint C1 report: a "wow" simulator for every programme

**Status:** built across C1.1 to C1.7, each in its own PR and merged on green CI. Spec: `sprint-c1.md`.

## What Muzi will see
**Simulator gallery** (HQ → Simulator gallery, or provider admin → Curriculum → Simulator gallery):
- **33 simulators across all 13 programmes**, playable in practice or as a real job, with nothing saved.
- **Every programme has a hands-on simulator and a voiced conversation.**
- 3D cards show a photograph of their bench.

| Programme | Simulators | Kind |
|---|---|---|
| Technical Support | TS-S01 to S03 | PC bench, voiced call, voiced counter (expert-reviewed in Sprint 4) |
| Cellphone Repair (flagship) | CPR-S01 to S05 | Layered phone bench, counter |
| Systems Support | SS-S01 to S03 | **New 3D server room**: hot-swap disk under change control, outage call, patching a desk port |
| Laptop and PC Repair | LPR-S01 to S03 | **Rebuilt laptop** (turns over to show fan, heat pipe, battery, M.2): overheating (two causes), SSD upgrade keeping the data, spill at the counter |
| Robotics | ROB-S01 to S02 | **Rebuilt robot cell**: lock-out/tag-out and a repair (two causes), near-miss report |
| Drone Piloting and Repairs | DRN-S01 to S02 | **Rebuilt drone bench**: pre-flight checks (swollen LiPo or chipped prop), planning a farm survey |
| Data Analytics | DA-S01 to S02 | **New data desk**: clean, check, total, chart, share without personal data; presenting the numbers |
| Systems Development | SD-S01 to S03 | **New developer desk**: test-first bug fix and pull request, security code review, honest stand-up |
| Cybersecurity Defender | CYD-S01 to S02 | SOC desk: triage three alerts in the right order; the user who clicked the link |
| BPO and Contact Centre | BPO-S01 to S02 | Agent desk: billing query end to end; an angry customer who wants to cancel |
| End User Computing, Intermediate | EUC-I-S01 to S02 | Office desk: phishing, formula, safe sharing; saying no to sending staff data to Gmail |
| End User Computing, Advanced | EUC-A-S01 to S02 | Data desk: lookups and a regional summary; coaching a colleague through #N/A |
| Technopreneur | TPR-S01 to S02 | **New founder desk**: problem statement, price, break-even, pilot; pitching to a funder |

**Looks.** Learners choose how the simulator looks: **No 3D, Simple, Standard, Detailed or Cinematic**. Each option shows a preview and its data cost. We decided against Unity: it would mean building every scenario twice, and its web builds are 15–40 MB.

**Wrong moves have visible consequences:**
- the RAID array turns red and the share goes offline;
- sparks fly when you work on a live laptop;
- a swollen LiPo smokes if mishandled;
- a phishing click is marked against you.

## Checks
| Check | Result |
|---|---|
| Expert run | Scores 100 on every cause of every demo scenario (test) |
| Steps | Every step is scored against a real outcome of its own programme (test) |
| Dangerous moments | Critical, so a real job fails if they are done wrong. For example: unplugging, the battery, the lock-out, the wrong disk, phishing, POPIA sharing |
| Browser journey | Signs in as a provider admin, sees 13 programme sections with at least 2 simulators each, and starts a 3D bench, a desk and a conversation |
| Budgets | First load under 170 KB. App 3D view about 145 of 160 KB. Each scene adds about 1.5 KB of code; thumbnails are 2–9 KB and load lazily |
| Bug fixed | Five flagship step ids were silently replaced by random ones on every seed. They now keep their names, and a test checks every demo scenario |

## Honest limits
- **All 30 new scenarios are written by MCS from the programme guide, not by subject experts.** The gallery says "Awaiting SME sign-off" until a named expert reviews each one in HQ.
- **South African rules need an expert's confirmation.** Drone scenarios teach the habits (authorisation, airspace, permission, privacy) without quoting regulations. Muzi's drone expert should confirm the SACAA Part 101 wording.
- **The 3D models are built in code.** A 3D artist would make them richer, and the model pipeline is ready for that.
- **The Technical Support PC bench (TS-S01) is now the plainest scene.** It is the first programme Muzi's people may open: rebuild it first in W3.

## Gaps we fill and best recommendations
What the leaders do and miss is in `sprint-c1.md`. These are the next steps to make learners come back the way they do to games:

| Recommendation | Why it hooks learners | When |
|---|---|---|
| **Rebuild the PC bench** to the new standard (layers, cables, PSU, sparks) | The first programme Muzi sees | **W3.1** |
| **Daily streak and XP**: XP for every run, more for real jobs and first-time-right; a streak flame; a weekly goal | The Duolingo loop: small daily wins, loss aversion | **W3** |
| **Levels and badges** per programme ("Bench Rookie" to "Workshop Pro"), and badges for safety ("Never shocked: 10 runs") | Visible progress and identity | **W3** |
| **Star rating per simulator** (1–3 stars on time, hints and mistakes), and "beat your best" | Replay without boredom, as in Angry Birds | **W3** |
| **Replay against the expert**: your run and the expert's side by side, step by step | Learn from mistakes without shame | **W3** |
| **Strengths and weak areas** map per outcome, with "practise this next" | Personal, purposeful replay | **W3** |
| **Random faults on replay** (variants already exist; add more per scenario) | Every run is a new puzzle | Content, ongoing |
| **Class leaderboard** (opt-in, weekly, by class, no names unless they agree) | Friendly competition, POPIA-safe | **W3** (proposed) |
| **Timed "rush hour" mode** (three customers in a row) | Tension and flow, as in Overcooked | W5 |
| **Speak your reply** in calls | Real conversation, not multiple choice | **W5** (planned) |
| **Animated presenter** and flashcards between simulators | Variety and recap | **W4** (planned) |
| **Physics** (cables that hang, parts that drop) | Feel | W6 (proposed) |

## Waiting on Srini and Muzi
1. Deploy, so Muzi can browse the gallery.
2. Muzi's experts sign off the scenarios per programme in HQ.
3. The phone check on an A05s/A15 class phone.

## Next
**W3, learner delight:**
- rebuild the PC bench;
- XP, streaks and levels;
- stars and best scores;
- replay against the expert;
- the strengths map and badges;
- an exploded view of the phone.

After W3, the order is Sprint 8, 9, W4, 10, 11, W5, W6, and 12 (iPhone last).
