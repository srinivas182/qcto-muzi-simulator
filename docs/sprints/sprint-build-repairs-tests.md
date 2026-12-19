# Build repairs held tests

Asked for by Srini (19 Dec 2026), after the Technical Support build showed assessments stuck as "Draft" while lessons
and simulators went live: "yes, so it should get fix".

## Why tests were held
The build asked the AI for 6 questions per test, but a new test draws 10. Every built test was therefore held with
"the bank has 6 questions; each test draws 10". It could hold even fewer than 6, because a question that names no page
of the programme's material is dropped.

## What we built
- **New tests:** the AI is asked for 12 questions. The draw is set to 10, or to the bank's size when the bank is smaller.
- **Held tests are repaired by the build:**
  1. unusable questions are dropped (or linked to the test's only outcome);
  2. the bank is topped up with AI from the programme's own material;
  3. the draw is matched to the bank;
  4. the test goes live with the rest (live as each item is made).
- **The plan** lists the repairs and includes their AI cost.
- **The board** shows on each held test why it is held, and that the next build repairs it. The progress list counts
  repairs too.

## Files
- API: `ProgrammeBuild` (QUESTIONS 12, DRAW 10, `repair`, `fitDraw`, `heldTests`, the board's `problems` and
  `missing.repair`), `ProgrammePlan` (`make.repairs`), `AiUsage` (cost of an assessment and of a repair).
- Web: `BuildProgramme` (the held reason on the card), `PlanCard` (the repairs line), keys `bd.held` and
  `bq.planRepairs`.
- Tests: `ProgrammeBuildTest` (2 new), web `packImport.test.tsx` (1 new).

## Checks
API 499 tests; web 478; mobile 71 (bundle 3.58 MB); first load 159.9 KB.

## After deploy
Open **Build a programme → Technical Support**. "The plan and its cost" lists the tests to repair, with their cost.
Click **Build all** once the current build has finished.
