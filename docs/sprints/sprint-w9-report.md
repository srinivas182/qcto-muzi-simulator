# Sprint W9 report

Shipped as specified in `sprint-w9.md`:
- skill family and difficulty on scenarios (migration, HQ Studio fields, validation);
- the learner board carries the family, difficulty and best practice and real-job results;
- the rotation, `simulatorPath`, gives a different scenario for each mode per family, fixed per enrolment;
- the learner's Simulators section with Guided, Practice and Real job (easy, medium, tough), with "Picked for you" and real jobs opening after a practice pass;
- guided mode in the learner's simulator, not scored and not sent, ending with a recap and "Now practise it".

## Checks
- API: 358 tests pass, including a new test for the Studio family and difficulty (validation, trimming, automatic level) and the board's per-mode results. Pint and PHPStan are clean.
- Web: 213 unit tests, types, lint and build pass. New tests cover the rotation (practice picks a different scenario from guided), locked real jobs grouped by difficulty, and the learner's guided run (instructions, marked answer, why, nothing saved).

## Gaps we fill and best recommendations
See the spec. Next: content wave 1, getting each programme to 10 scenarios with families and difficulty set, in Muzhi Academy's programmes first, then a job map with badges.
