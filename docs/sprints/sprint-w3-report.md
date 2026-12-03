# Sprint W3 report: learner delight

**Status:** built across W3.1 to W3.6, each in its own PR and merged on green CI. Spec: `sprint-w3.md`, which covers what Duolingo, Kahoot, Khan Academy, TryHackMe, the simulation vendors and mobile games do, and where they fall short.

## What learners get
- **The rebuilt Technical Support PC bench**, the first programme Muzi's people may open. It has:
  - a front bezel and lights;
  - the CPU cooler, four memory slots, a graphics card and the power supply with its cables;
  - a monitor showing a desktop or BIOS errors;
  - a keyboard, mouse and lamp.
- **Stars (1–3) on every simulator**, using the same rule everywhere: 1 for finished, 2 for passed, 3 for 90+ with no critical mistake. They show on the programme list and on the finish screen, offline too.
- **A game-feel finish:**
  - stars pop in one by one with a chime;
  - "New best!", and the XP gained counting up;
  - confetti on three stars, a new best or a level-up;
  - a level-up banner.
  - With reduced motion, the same information shows without the animation.
- **XP that rewards competence:**
  - 10 for a practice run, 20 for a real job, plus a tenth of the score;
  - only two practice runs per simulator per day earn XP;
  - +10 for each star gained, +15 for three stars first time.
- **Workplace levels:** Trainee → Apprentice → Technician → Senior Technician → Workshop Pro.
- **A kind streak:** one activity a day keeps it going, one quiet day a week is a rest day, and there are no guilt messages.
- **A weekly goal** of five activities.
- **Eight badges with workplace meaning:** first run, three stars, first-time fix, on the job, safety first, customer champion, week on fire, job ready.
- **Replay against the expert.** The expert does the same job in the same scene and with the same fault, step by step, beside the learner's first move at each step. It opens by itself after a run that was not passed.
- **A strengths map** per outcome (strong, getting there, practise this, not tried), weakest first, with a link to the simulator that trains it.
- **An opt-in weekly class league:**
  - your class only, resetting every Monday;
  - only learners who joined appear, by first name and initial;
  - your own place is always visible to you alone;
  - joining is recorded as consent and audited.
- **The mobile app** shows level, XP, streak and stars on home, and stars on the finish screen.

## Checks
| Check | Result |
|---|---|
| API tests | Stars, XP caps, first-time fix, badges, levels, the streak's rest day (across weeks), the strengths map, league privacy and tenancy, and that one learner can't see another's rewards. All tests pass |
| Web tests | Stars, level progress, the progress page, the strengths order, the league, and the expert replay (your move against the expert's) |
| Browser journey | The flagship real job earns 3 stars and XP, and the progress page shows "First-time fix" |
| First load | Under the 170 KB budget (157.9 KB at W3.3); the rewards screens load lazily |

## Gaps we fill and best recommendations
| Gap against the leaders | Done, or recommended next | When |
|---|---|---|
| Duolingo-style grinding | Practice XP capped per simulator per day | **Done** |
| Streak guilt | A rest day a week, and no shaming | **Done** |
| Leaderboards that crush beginners | Class-only, weekly reset, opt-in, POPIA-safe | **Done** |
| Simulators feel like tests | Stars, best scores, confetti, levels | **Done** |
| Mistakes feel like failure | Replay against the expert | **Done** |
| Generic "practise more" | Strengths map with a direct link | **Done** |
| A learner-chosen weekly goal (fixed at 5 today) | Let learners pick 3, 5 or 7 | W6 (with real learners) |
| Daily quest ("3 runs without a hint today") | Variety that brings learners back each day | W6 |
| A shareable achievement card (WhatsApp) | Learners show friends and family, which brings word of mouth | W6, needs POPIA review of what is shared |
| Push reminder at the learner's usual time | A kind nudge, never shaming | Sprint 12 (native push on both apps) |
| "Rush hour" mode (three customers against the clock) | Flow and tension | W5 |
| Speak your reply in calls | Real conversations | W5 |
| Tune the XP and level numbers | Real behaviour data | W6 |

## Honest limits
- **Game feel is judged by learners, not tests.** Muzi's learners should try it in W6.
- **The level thresholds and XP amounts are a first guess.** They can be tuned in one place (`App\Learning\Rewards`).

## Next
**Sprint 8: attendance (selfie and GPS) and staff tools in the mobile app.** Then Sprint 9, W4, Sprint 10, Sprint 11, W5, W6 and Sprint 12 (iPhone last).
