# Sprint U6-1a: Simulators from what learners do in class (report)

Part of U6 (`sprint-u6.md`). Srini, 18 Dec 2026: "the simulator should have what they learnt in class to try, and
some unique scenarios around the workbook activities and practicals, so every time it is unique, toughness increases".

## What leaders do, and their weaknesses
- **Skillsoft CAISY, Transfr, Immerse:** realistic practice.
  - **Weakness:** the scenarios are written by the vendor, not taken from the provider's classroom material.
- **Rise AI and Coursebox:** generate from documents.
  - **Weakness:** they produce text and quizzes, not hands-on practice, and they don't say which page each item came from.

## Built
- **Class tasks (`ClassTasks`, table `class_tasks`):**
  - For each outcome, the build reads the programme's own practicals, workbooks and guides (SourceExcerpts, up to about 2,500 words).
  - It lists the tasks learners actually do in class: title, what they do, the steps as taught, the page they come from ("SS Practical Workbook · Practical 4"), the kind of job, and the workplace twist that makes it tougher.
  - A task that doesn't name one of the real documents is dropped, so the AI cannot invent tasks.
  - The tasks are read once per outcome and kept.
- **One simulator per class task** (up to three per outcome):
  - The AI is given the task, its steps and the pages it comes from.
  - Every job gets **3–4 variants**: the set-up practised in class first, the toughest (with the workplace twist) last.
- **Tougher in steps:** practice leaves out the toughest variant; the real job can be any of them (`pickVariant` by mode). Older jobs are unchanged.
- **"From class: Workbook 3 · Activity 2"** shows on the learner's simulator page, on the running job and in Scenario Studio for experts. It is kept in the content as `source`.
- **Rule for outcomes:**
  - A programme with material but nothing for an outcome gets **no** simulator. The reason ("No practical, workbook or guide pages were found for this outcome…") shows on the build.
  - A programme with no module pack at all is built from its QCTO outcomes, as before.
- **Validation:** a job whose variants or steps fail the checks stays in review and can't be published (Scenario Studio shows its problems).
- **Cost:** the estimate now counts a simulator item as reading the class tasks plus up to three jobs.
- **Tests:** API `test_u6_1_simulators_are_built_from_the_class_tasks…`; web `scenario.test` (U6-1) and `simulator.test` (U6-1).

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| Practice that is not what was taught | Jobs built from the class tasks, with the page named | In this sprint |
| The same run every time | 3–4 variants per job, picked at random | In this sprint |
| No growth in difficulty | Practice leaves out the toughest variant; the real job includes the twist | In this sprint |
| Invented content | A task must name a real document; no material means no job, with the reason | In this sprint |
| Network, Windows and network-building practicals | Engine jobs (fresh random seeds, answers proven by the engine) | U6-1b |
| Coding practicals | Workbench tasks proven by the code runner | U6-1c |
| Values that change on every attempt (IP addresses, names) | Engine seeds in U6-1b; values in 3D jobs | U6-1b / proposed |
