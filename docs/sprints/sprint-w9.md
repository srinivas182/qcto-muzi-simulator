# Sprint W9: skill families, difficulty, and three simulator sections for learners

## Why
Srini (9 Dec 2026): learners should meet *different* scenarios in each of three sections (guided, practice and real job with easy, medium and tough levels), so they explore many jobs instead of repeating one. The agreed design is "skill families plus rotation": each scenario is written once and can be played in any mode, and the system picks a different scenario for each mode within a family.

## What market leaders do
- **Transfr and Labster:** a fixed linear path. Every learner sees the same order, and the guided and assessed runs are the same scenario.
- **Their weakness:** learners memorise one job, and answers spread between classmates.

## What we build
1. **Skill family and difficulty on each scenario** (HQ Scenario Studio, saved straight away).
   - Family is optional. Without one, a scenario shares its programme's family, so the rotation works across the programme from day one.
   - Difficulty is optional. Without one, it comes from the step count (up to 5 is easy, up to 8 is medium, more is tough).
2. **The learner's board** carries each scenario's family, difficulty and best result in practice and in real-job mode.
3. **The rotation** (`simulatorPath`, shared in `@simuwork/core`).
   - In each family, the guided, practice and real-job picks are different scenarios where the family has three or more. With two, the real-job pick repeats the guided one.
   - The order is fixed per enrolment, so it's the same on every device and different between learners.
   - Real jobs in a family open after a practice pass on any scenario in it.
4. **A "Simulators" section on the learner's programme page** with three tabs.
   - **Guided**, **Practice** and **Real job**. Real job is grouped into Easy, Medium and Tough.
   - Each tab lists the learner's pick first ("Picked for you") and shows watched, best score, passed, locked or "new to you".
   - It opens on the tab that fits where the learner is.
5. **Guided mode in the learner's simulator.**
   - A third card, **Show me how**, opens the W8 guided runner.
   - A guided run isn't scored or sent to the academy. The device remembers it was watched.
   - It ends with "You've seen how it's done", the steps and why each matters, and **Now practise it**.
   - Links from the sections start the chosen mode straight away (`?run=guided|practice|job`).

Course modules aren't a separate level in the data yet (a programme is one ordered list of lessons and simulators), so the three sections are per programme.

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| The same scenario in every mode | Family rotation: a different job for guided, practice and real job | **W9** |
| No sense of difficulty | Easy, medium and tough, set by HQ or worked out from the steps | **W9** |
| Real jobs before the learner is ready | Real jobs open after a practice pass in the family | **W9** |
| Content volume: 35 scenarios, target 25 per programme | Content waves with Studio AI drafts and SME sign-off (first wave: 10 per programme) | Next |
| Sections per course module | Needs modules in the programme structure | Later |
| Guided progress across devices | Kept on the device for now, since guided runs aren't sent to the academy | Later |
| A job map with badges per difficulty | Proposed | Later |
