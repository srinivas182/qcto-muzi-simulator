# SC-1: Simulators as developed, Simulator health, learner reports (21 Dec 2026)

Requested by Srini, 21 Dec 2026:
- "no simulators are edited on live side, we r using as developed, may be can disable edit simulator from site"
- "can HQ run test and also learner can report simulator issue, which we capture and fix"
- "why in sign up they selected but programs not assigned … on muzi website no programs, apply also doesnt show any programs"
- "HQ i see programs are there, link should be clickable"

## What was wrong

1. **Live simulators were old copies.** A simulator is copied into the database the first time a deploy loads it
   (`content:wave1`). After that, only coding-workbench jobs were refreshed from their files (P2a-2). Every later fix to
   desk and 3D simulators stayed in the code and never reached julocodesimulators.com. The "tap the two-factor code"
   step that trapped a learner was one of these old copies. "Check every simulator" (#296) checked the code, not the
   live copies, so it could not see this.
2. **Academy website with no programmes.** The academy's seats were assigned correctly (HQ shows Technical Support and
   JavaScript Programmer, 10 seats each). But the website keeps its own list of programmes, saved when the site was
   first made. Muzi Academy's site was made before its seats existed, so its list was empty: "0 occupational
   programmes" and nothing to choose on Apply.

## Market leaders

Leaders in content delivery (Moodle with H5P, TalentLMS, Labster, zSpace) ship content as versioned packages. The
platform updates the package and keeps learner records tied to the version they used.

Their weaknesses for us:
- Labster and zSpace simulations can't be checked by the training provider. A broken step is found only when a learner
  complains, by email.
- Moodle/H5P lets any editor change live content with no lock, so a well-meant edit can break a tested simulator.
- None of them check every step of every simulation automatically.

## What we built

| # | Change | Where |
|---|---|---|
| 1 | Every simulator is brought up to its file on each deploy, unless a person changed it in HQ. Its content version goes up, so past attempts stay tied to what learners saw. Step ids are kept (steps written without a valid id reuse the live id), and translations stay only on steps whose English did not change. | `ContentWave::refresh` |
| 2 | **Simulators locked.** On a live site nobody can change, publish, AI-improve, translate or create simulators until HQ (settings.manage) unlocks editing on purpose. The change is audited. Scenario Studio shows a "locked" note and stays usable for testing and review. Lessons are not affected. | `SimulatorLock`, `LessonStudioController`, `config/content.php` (`SIMULATOR_EDITING`, default off) |
| 3 | **HQ → Simulator health.** Every live simulator of every programme on one page. "Check all simulators" plays each one as learners get it (fresh copies, every cause, every step) and lists any step a learner can't do, with a link to fix it. It also shows open learner reports per simulator, simulators changed in HQ, and the lock switch. | `SimulatorHealthController`, `pages/hq/SimulatorHealth.tsx`, menu Content → Simulator health |
| 4 | **"Report a problem with this step"** on every step of every run (guided, practice, real job). The step and simulator go with it to Tester feedback and to Simulator health. | `components/sim/ReportStep.tsx`, `SimRunner`, `learn/Simulator.tsx` |
| 5 | The academy website and Apply always show every programme the academy holds seats in, after the ones it has written up. New seats appear without re-saving the site. | `ProviderSite::live` |
| 6 | HQ academy page: the academy's web address is a link that opens its site. | `hq/ProviderDetail.tsx` |

## Gaps we fill and best recommendations

| Gap against leaders | Recommendation | Status |
|---|---|---|
| A tested simulator can be changed by mistake on the live site | Lock simulators by default; unlocking is a deliberate, audited HQ action | In this sprint |
| Fixes in code didn't reach learners | Deploy refreshes every untouched simulator, versioned | In this sprint |
| Problems found only when learners complain elsewhere | One-tap report on the exact step, plus HQ's automatic check of every step | In this sprint |
| HQ can't see the whole catalogue's health at once | Simulator health page across all programmes | In this sprint |
| The logic check doesn't catch layout problems (a button hidden behind a panel, too small on a phone) | Real-browser click-through of every simulator at desktop and phone sizes, screenshots of failures, run on every update | Proposed next |
| Lessons fixed in code also stay old on live | Same refresh for lessons | Proposed next |
| The mobile app has no report button yet | Add "Report a problem" to the app's simulator | Proposed next |

## Checks

- API: ContentWave (idempotent second run; refresh with ids and translations kept; HQ-edited kept), Workbench jobs,
  Scenario Studio (lock, unlock audited, health), Provider site (site made before its seats). Full suite.
- Web: Simulator health (check finds a hidden-button step, reports, lock switch), learner report from inside a run.
  Lint, types, build, size budgets, full vitest.
