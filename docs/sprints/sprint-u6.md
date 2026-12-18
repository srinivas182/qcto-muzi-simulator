# Sprint U6: Import to course, the best it can be (spec for approval)

Srini, 16 Dec 2026: "HQ should feel it's so easy: import the QCTO curriculum docs, and the programme is well structured
and generated." Every lesson, simulator, quiz, mid and final assessment follows the provider's practicals and
workbooks. Simulators are unique every time and get tougher as the learner improves. HQ sees what the AI costs and what
the presenter videos cost before anything runs.

**The rule (Srini, 18 Dec 2026):** every simulator, workbench task and topic quiz is built from the curriculum material
the learner is studying: the module's learner guide, workbook, practicals, summative assessment and memo. Every item
names its source page ("From class: Workbook 3, activity 2"). An item that cannot name a source page is not published;
it is held for HQ with the reason.

## Where we are today (checked in the code, 16 Dec)

| Part | Uses the pack's documents? | Gap |
|---|---|---|
| Import | Reads the structure word for word (no AI); keeps every document as source material | `.doc`, image-only PDFs and workplace modules are skipped; a fix means re-importing the whole pack |
| Lessons | Yes: learner guide, workbook, facilitator guide, practical (about 1,800 characters per outcome) | Short extract; no check that the lesson covers what the guide teaches |
| Quizzes and question bank | Yes: learner guide, assessor guide, memo, assessment, workbook | Not tied to the module's summative assessment and memo |
| **Simulators** | **No: outcome statement only** | Not what learners did in class; one job per outcome; variation only through hand-made "causes" |
| Mid and final assessments | Built from the question bank and real jobs | The final practical is not built from the pack's practicals |
| Code programmes (C++ and others) | Workbench jobs exist | The builder does not yet make workbench jobs from practicals |
| Cost | AI estimate and monthly budget | Video cost not shown together; no pause, stop or resume; a deploy breaks a running build; failures were silent (fixed in #218) |

## What the leaders do, and their weaknesses

- **Articulate Rise AI, 360Learning AI, Coursebox, Mindsmith:** draft a course from uploaded documents in minutes.
  - **Weaknesses:**
    - The output is generic text and slides, with no QCTO outcome codes.
    - There are no hands-on simulators.
    - The questions do not follow the provider's memo.
- **Skillsoft CAISY, Transfr VR, Immerse:** realistic practice and roleplay.
  - **Weaknesses:**
    - The scenarios are hand-authored by the vendor and expensive to change.
    - They are not linked to the learner's classroom material.
    - The same scenario repeats.
- **Gap nobody fills:** "upload the QCTO pack, get an aligned course whose simulators practise exactly the classroom
  practicals, different every attempt, getting harder".

## Sub-sprints

### U6-0 Builds you can trust (first, small)
- **Pause, Resume and Stop** on each programme's Launch card. Stop shows what has been spent so far.
- **Survives a deploy:** the build resumes by itself after a deploy, instead of breaking.
- **Failures are visible and retried:** a failed item is retried once, and the reason is shown ("AI busy", "budget reached").
- **Live counter:** "n of N items, R x spent" while the build runs.

### U6-1 Simulators from the practicals and workbooks (the core of this sprint)
- **The practicals become simulators.** For each outcome, the builder reads the matching practical, workbook activity
  and learner-guide pages, and lists the **tasks the learners actually do in class**, for example "crimp a Cat6 cable",
  "set a static IP and test with ping", "find why the PC will not POST". Each task becomes its own job, so there is
  usually more than one simulator per outcome. Each job keeps the reference to the source page, and a "From class:
  Workbook 3, activity 2" tag shows in the simulator.
- **Unique every time:**
  - Every job is written with **3 to 5 different causes or set-ups** (variants).
  - It also has **values that change on every attempt**: IP ranges, the customer, the fault, the device, the error
    message, the numbers.
  - The learner rarely sees the same run twice, and the steps stay validated.
- **Tougher as the learner improves.** Every task gets three levels:
  - **Guided:** what was taught in class, step by step.
  - **Practice:** a new variant with fewer hints.
  - **Real job:** timed, with a twist from the workplace, such as a second fault, an impatient customer or a safety
    hazard.
  - Learners move up as their marks rise; this ladder already exists.
- **Code programmes:** when the practical is code, the builder makes a **workbench job** instead (starter code, hidden
  tests and different test data each attempt).
- **A checker before it goes live:** every simulator must pass the existing validator, and every variant must be
  solvable. An item that fails is redrafted once, then held for HQ.

### U6-2 The pack check and "Enrich" (import done the best possible way)
- **A Pack check card after import, per module:**
  - Which documents it found: learner guide, workbook, practical, summative, memo.
  - What could not be read, each with a **one-click fix**:
    - `.doc` files are converted on the server.
    - Image-only PDFs are read with OCR.
    - A replacement for a single file can be uploaded on its own, without re-importing the whole pack.
- **Enrich:** a second pass that rebuilds only what changed, for example when Muzi sends a better workbook. Items an
  expert has already edited are never overwritten.
- **Clear workplace modules (WM):** where there is no material, WM modules become the workplace logbook and observation
  checklist, so nothing shows as "missing".

### U6-3 Topic quizzes, mid and final assessments from the guides, summative assessments and memos
- **Topic quizzes:** questions come from the topic's whole learner guide and workbook, not a short extract. The memo's
  own questions go in first, and every question names the page it tests.
- **Question bank:** the module's summative assessment and memo become the bank, matched to outcomes. The AI only fills
  gaps, in the same style.
- **Mid and final:** keep the blueprint already agreed (Part A questions and Part B real jobs), now drawn from the
  provider's own material. The final practical is built from the pack's practicals, using the same tasks as U6-1, in a
  form the learner has not seen.
- **Unique papers:** each attempt draws a different paper from the bank, with the same weighting per outcome.

### U6-4 One plan with the full cost
- **One screen after import:** "This programme: 33 topics → about N lessons, M simulator jobs, Q questions, the mid and
  final".
- **AI cost:** R x, inside the monthly AI budget.
- **Presenter videos:** an optional tick. When it is ticked, the screen shows the video cost separately (HeyGen credits
  and R y, about the length of each lesson) and checks the HeyGen balance first.
- **One button:** "Build all, about R(x+y)". It also asks whether to go live as items are made or after a review.

## Order and size
U6-0 (1 PR), then U6-1 (3 PRs: the extractor, the jobs with variants and levels, the workbench), then U6-2 (2 PRs),
then U6-3 (2 PRs), then U6-4 (1 PR). Technical Support is generated after U6-1, Cyber Security Analyst after U6-2.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Generic AI courses with no QCTO link | Every item is tied to its QCTO outcome and its source page | U6-1 to U6-3 |
| Simulators that repeat | Variants plus values that change on every attempt | U6-1 |
| Practice that is not what was taught | Jobs taken from the class practicals and workbooks, with a "From class" tag | U6-1 |
| No growth in difficulty | Guided, then practice, then a timed real job with a workplace twist | U6-1 |
| A broken import means starting again | Pack check with one-click fixes and Enrich | U6-2 |
| Assessments that do not follow the memo | The summative assessment and memo become the bank; the final is built from the practicals | U6-3 |
| Hidden or surprising cost | One plan showing the AI and video costs separately | U6-4 |
| Builds that fail silently | Pause, Stop, resume, retries and reasons | U6-0 |
| Learners do not know where a job came from | Proposed: a link from the job to the classroom page | Later |
| Experts review hundreds of items | Proposed: a review queue sorted by risk (safety first), with sampling | Later |
