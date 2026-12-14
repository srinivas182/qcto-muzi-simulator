# Sprint P2a: Coding workbench, JavaScript first (14 Dec 2026)

Muzi: "programming courses need detailed problem simulators where learners write code on a workbench and see if it is
correct, or get buggy code to debug and fix, like the leaders." Srini: learners must finish 100% confident.

## What we have today
The desk simulator has a basic `code` block (Sprint 11.1): a plain text box, JavaScript run against tests in a
sandboxed Web Worker (no page, no network, 2-second limit). No syntax colours, hints, bug-fix or review jobs, or
evidence, and nothing linked to QCTO practical activities.

## What the leaders do
- **Codecademy, freeCodeCamp:** short instructions beside an editor; "Run" shows passing and failing checks at once.
- **Exercism:** real-world exercises, many tests, mentors review the solution; refactoring tasks.
- **HackerRank, CodeSignal:** hidden tests stop learners coding to the visible ones; the industry hiring standard.
- **Scrimba:** pause the teacher's screencast and edit their code there and then.
- **CodeCombat:** the learner's code moves something in a game world, so right and wrong are visible.
- **JetBrains Academy:** projects built stage by stage, with an IDE-like editor.

**Their weaknesses for our learners:** puzzles with no workplace context; US-centric examples; heavy data and always
online; desktop-first editors that are hard on a phone; no QCTO mapping; assessors see a score, not how the learner
got there.

## This sprint (P2a)
1. **Editor:** CodeMirror 6, loaded only inside coding jobs. Syntax colours, line numbers, auto-indent, bracket
   matching, error underline at the failing line, undo. On phones: a key bar for `{ } ( ) [ ] ; = " ' =>` and Tab.
2. **Three job types, each a ticket from a South African workplace** (spaza shop till, clinic queue, taxi rank
   fares, municipal water readings, school marks):
   - **Build it:** write a function to a spec; visible tests plus hidden tests (scored, never shown).
   - **Find and fix the bug:** broken code plus a bug report. The learner reproduces the bug (a failing test), fixes
     it, and writes one line on why it broke.
   - **Read, predict and review:** "what will this print?", "which line is wrong?", and approve or request changes
     on a short pull request, with a reason.
3. **See it work:** a results panel with every test (expected vs got), the console, and for chosen jobs a small live
   view the code drives (a till receipt, a queue board, a traffic light), so a wrong answer is visible.
4. **Hint ladder:** nudge, then concept, then a worked example. Hints used are recorded. A mastered pass is one with
   no hints.
5. **Common-mistake coach:** recognises typical errors (`=` vs `===`, off-by-one in loops, missing `return`,
   string vs number from input, mutating an array while looping) and explains them in plain words.
6. **Evidence for assessors:** final code, test results, runs, hints used, time, and the learner's "why it broke"
   note, against the job's PA codes (for example `JSP-PM02-PA0301`).
7. **First jobs:** 12 JavaScript jobs covering PM-01 and the start of PM-02 (variables, operators, decisions, loops,
   functions, arrays, strings), with two variants each so mastery can require two different passes.
8. **Authoring:** Scenario Studio gets a coding job form (spec, starter code, tests, hidden tests, bug, hints,
   PA codes), so the rest of the jobs (P4) can be made quickly and reviewed by Muzi's experts.

## Changes after the preview (Srini, 14 Dec 2026)
- **Task strip pinned above the code**, always visible (phone too): the mode (Build it / Fix the code / Review),
  the task in one sentence, the lines to look at, what "right" means, and the topic in plain words with its PA code.
- **One workbench, three modes**: "Fix the code" is a mode of the same workbench, not a separate screen. The learner
  is given working-looking code with a bug and asked to fix it. The failing line is only highlighted after a run, and
  the coach is off on mastery attempts.

## Budgets
- The editor loads only in coding jobs; the shell budget (170 KB) is unchanged.
- The editor chunk is larger than our 25 KB lazy-chunk limit, so it gets a named exception, capped at 110 KB gzip.
- Code still runs only in a sandboxed worker: no page access, no network, with a time limit.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | When |
|---|---|---|
| Puzzles without workplace context | Every job is a South African workplace ticket | This sprint |
| Debugging rarely taught | Find-and-fix jobs with "why it broke" | This sprint |
| Hard on phones | Key bar, large targets, works at 390 px | This sprint |
| Score only, no process | Runs, hints and notes kept as assessor evidence | This sprint |
| Coding to the visible tests | Hidden tests | This sprint |
| Result not visible | Live view driven by the code (selected jobs) | This sprint |
| Python, Git, C++ | P2b | Next |
| AI mentor that guides without giving the answer | Proposed for later | Later |
| Stage-by-stage capstone projects (PM-04 "Projects with JavaScript") | P4 | Later |

## Sub-sprints
- **P2a-1 (this PR):** the workbench player: editor, pinned task strip, Build it and Fix the code, visible and hidden
  checks, hint ladder, common-mistake coach, "why it broke" for fix jobs, phone layout with key bar; first two jobs.
- **P2a-2:** Review mode (diff, predict the output, approve or request changes), live previews driven by the code,
  fresh practice from engine-generated data, the checking engine run in CI over every job, 12 JavaScript jobs.
- **P2a-3:** the coding job form in Scenario Studio, with "Check this job" before publishing.

## P2a-1 report
**Built**
- New scene kit `code` (`code-workbench`). The server builds the steps (`code` must report pass; in a fix job, `why`
  takes the learner's own explanation of at least 15 characters), so a coding job is scored, stored and reviewed like
  every simulator. The reference solution is removed from every learner copy.
- Workbench: task strip above the code (mode, task, lines, topic with PA codes), editor (CodeMirror, own 98 KB chunk),
  Run (visible checks) and Submit (hidden checks too), hint ladder (practice only), coach naming 12 common JavaScript
  mistakes with the line to look at (practice only), console, mistakes kept with the attempt for P2d.
- Layout by available space: three columns wide, editor plus side column medium, tabs and a code key bar on phones.
- First jobs: JSP-S01 "Spaza shop till: total with VAT" (build, PA0303/PA0701) and JSP-S02 "Taxi rank board: it
  crashes" (fix, PA0501/PA0402). Every expected value computed from the reference solution; the fix job's starting
  code fails all its checks. Loaded on deploy once the JavaScript curriculum is published.
- Text in English, isiZulu, isiXhosa and Afrikaans.

**Known limits, planned**
- In P2a-1 the device runs the checks, as the existing desk code block does. P2c adds server re-runs for attempts that
  count towards mastery, so a tampered "pass" cannot count.
- First load is 169.3 KB of the 170 KB budget (English text ships with the app). Before P3 adds more text, English will
  load in parts like the other languages.

## Gaps we fill and best recommendations (P2a-1)
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Unclear what to write | Task strip pinned above the code, always visible | Done |
| Debugging rarely taught | Fix the code mode with "why it broke" for the assessor | Done |
| Generic error messages | Coach names the mistake in plain words and points at the line | Done |
| Coding to the visible tests | Hidden checks on Submit | Done |
| Desktop-only editors | Phone tabs and a code key bar | Done |
| Review skills | Review mode | P2a-2 |
| Repetition of the same exercise | Fresh practice from engine data (P2a-2), AI scenarios (P2d) | Next |

## P2a-2 spec: review mode, live previews, fresh practice, the checking engine, 12 jobs
**Leaders**
- *Code review:* GitHub pull requests are where real teams review; CodeSignal and some interview platforms add
  "find the bug" questions. Most courses never teach reviewing at all.
- *Seeing the result:* CodeCombat and Scratch show the program acting; most code courses show only a pass/fail list.
- *Practice variety:* Exercism and Codewars have fixed exercises; once solved, a learner has nothing new to try.
- *Content quality:* authors' tests are trusted as written; a wrong expected value is found by learners, not before.

**Their gaps for our learners:** review skills (needed in PM-01 PA0404, pull requests) are not practised; results
are abstract; practice runs out; nobody proves the exercise right before it is published.

**This sub-sprint**
1. **Review mode** in the same workbench, step by step: predict the output *before* running, run the branch, mark the
   faulty lines on the diff, approve or request changes, and give a reason for the assessor.
2. **Live preview** driven by the learner's code: a till receipt or a board (queue, rank, schedule).
3. **Fresh practice with new data:** each job carries several sets of checks made from new data (different baskets,
   taxis, marks); "New data" in practice swaps them in. Expected values are computed from the reference solution.
4. **The checking engine** runs in CI over every job: the solution passes every check and every fresh set; a fix job's
   starting code fails; a review job's predicted answer matches what the code really does, and its branch fails a check
   the fixed version passes. A job that fails is never published.
5. **12 JavaScript jobs** across PM-02 (variables, functions, arrays, loops, data types, operators, conditions), each
   tied to its PA codes. Jobs live as JSON files so the engine (Node) and the server (PHP) read the same file.

**Gaps we fill and best recommendations**
| Gap | Recommendation | When |
|---|---|---|
| Review never taught | Review mode with predict, mark lines, decide, reason | This sub-sprint |
| Abstract results | Receipt and board previews driven by the code | This sub-sprint |
| Practice runs out | New data sets per job; AI-made new jobs in P2d | This sub-sprint / P2d |
| Wrong answers found by learners | Engine proves every job in CI | This sub-sprint |
| Git practice (PA0401–PA0405) | Git simulator | P2b |

## P2a-2 report
**Built**
- **Review mode** in the same workbench: the pull request (who, branch, why), a line diff (removed then added), and
  four scored steps: predict the output (before running), run the branch and mark the faulty lines on the diff,
  approve or request changes, and the review comment for the assessor. A wrong answer is shown as "Not quite" and
  counted as a mistake; the right answers live only in the scored steps.
- **Live preview** driven by the code: till receipt (JSP-S01) or a board (taxis, symbols, SMS outbox, countdown,
  re-order list). An error shows on the preview, as it would on the real screen.
- **Fresh practice:** "New data" in practice swaps in one of 4 sets of checks made from new data per job.
- **Checking engine** (`web/src/test/workbench-jobs.test.ts`, runs in CI): each job is run in a sandbox with a time
  limit; the solution must pass every check, hidden check and fresh set; a fix or review job's starting code must fail;
  a review's predicted answer must be what the code really returns. `UPDATE_WORKBENCH=1` writes expected values and
  fresh sets from the solution, so no answer is typed by hand.
- **12 JavaScript jobs** (JSON files read by both the engine and the server), PM-02 plus PA0404 (reviewing a pull
  request): 6 build, 4 fix, 2 review; Soweto spaza, Bara taxi rank, Umlazi kiosk, Chatsworth High, Mamelodi clinic,
  Kwa-Thema stokvel, PowerWatch app, TVET registration, Kasi Eats, Pillay's Garage.
- **Refresh:** a proven job file refreshes its job on deploy while nobody in HQ has edited it (content version goes up).
- **First load:** the workbench's English now loads with the workbench, so first load is 168.2 KB (was 169.8 KB) and
  later workbench text does not add to it.

## Gaps we fill and best recommendations (P2a-2)
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Code review not taught | Review mode: predict, run, mark lines, decide, comment | Done |
| Abstract pass/fail lists | Receipt and board previews driven by the code | Done |
| Practice runs out | 4 new-data sets per job; AI-made new jobs | Done / P2d |
| Errors in exercises found by learners | Checking engine proves every job in CI | Done |
| Authors need a form, not JSON | Coding job form in Scenario Studio with "Check this job" | P2a-3 |
| Assessed results trusted from the device | Server re-run for attempts that count | P2c |

## P2a-3 spec: the coding job form in Scenario Studio, with "Check this job"

**Why.** Today a coding job is a JSON file that only a developer can write. Muzi's experts need to write, check
and fix jobs themselves in HQ, and nothing may reach a learner unless the checking engine has proved it.

### What the leaders do
- **CodeSignal:** authors write the solution first. "Autogenerate Output" runs it to fill expected outputs, and it
  can generate random tests from parameters.
- **HackerRank:** sample (visible) and hidden test cases. A Quality Review counts tests and sample tests; it
  recommends 8–15 tests per question.
- **Exercism, GitHub Classroom:** tests and an example solution live in a repo, and CI proves the example passes.
  Authoring is code and YAML, not a form.

### Their weaknesses for our authors
- Only one shape: the candidate writes code that passes tests. No "fix the code" job where the platform proves the
  bug is real, and no code-review job (predict the output, mark the lines, decide).
- Quality checks count tests rather than prove them. Hand-typed expected values can be wrong, and nobody finds out
  until a learner complains.
- Input/output text, not South African workplace tasks with a receipt or board the code drives.
- No record that the job was checked after its last edit.

### This sub-sprint
1. **The coding job form.** A coding job (kit `code`) opens a form instead of Causes and steps. Its sections:
   - The job: mode (Build it, Fix the code, Review a change), topic, file name, task, how long the answer is,
     outcome, minutes, pass mark.
   - The ticket from a person at work (optional), the requirements, and an example.
   - The code: starting code (for a review job, the branch's code), the reference solution, and for review the
     code before the change.
   - Checks: visible ones, hidden ones, and new-data sets for fresh practice.
   - Up to 3 hints, and an optional receipt or board preview.
   - For a review job: the pull request, the prediction question with its options and the right one, the lines with
     problems, and approve or request changes.
2. **"Fill expected values from the solution".** Runs the reference solution and writes every expected value: no
   hand-typed answers (like CodeSignal's Autogenerate Output).
3. **"Check this job".** The same proofs as the checking engine in CI, run in a sandboxed browser worker:
   - the solution passes every check, hidden check and new-data set;
   - the stored expected values are what the solution really gives;
   - a fix or review job's starting code fails at least one check, and each new-data set still catches the bug;
   - a review job's marked prediction is what the branch's code returns, its options don't repeat, and the marked
     lines exist;
   - the preview runs.

   Results show as a plain checklist, with the fix for each failure.
4. **Checked stamp.** When a check passes, saving records a fingerprint of the job, and publishing a coding job
   needs a stamp that matches the current job. Any edit after the check means checking again. Jobs loaded from the
   proven files get the stamp when they load, because CI proved them.
5. **Fixes found on the way.** The Studio dropped three things when it loaded a scenario: the workbench, the
   customer voice and the job's outcome. So a Studio save could wipe a coding job, and the voice choice was lost on
   publish. The Studio now keeps all three. The server also rebuilds a review job's answers from its steps when the
   form doesn't send them.
6. **AI improve is hidden for coding jobs.** It rewrites steps, and a coding job's steps are built by the server.
   P2d brings AI to coding jobs, with the engine proving every result.

Translations of a coding job's text (task, ticket, hints) come later. Code stays the same in every language, and
learners see the English task until then.

### Budgets
- The form is its own lazy chunk (≤25 KB gzip) and loads only for coding jobs.
- It reuses the editor chunk for the code fields.
- No change to the learner shell.

## P2a-3 report
- **Coding job form.** Experts write build, fix and review jobs in plain fields, and the code fields use the
  learner's editor. In a review job they mark the faulty lines by clicking them in the branch's code.
- **Fill expected values from the solution** writes every expected value by running the reference solution,
  new-data sets included.
- **"Check this job"** runs the engine's proofs in the learner's sandbox and shows a checklist, with a fix for each
  failure.
  - A new test runs it over all 12 proven JavaScript jobs, and every one passes. So the browser check and the CI
    engine agree.
- **Checked stamp.** Publishing a coding job needs a passing check after its last change. Checking a live job that
  nobody changed stamps it in place: no new draft and no new version for learners. Jobs loaded from the proven files
  are stamped on load, and those already in production are stamped on the next deploy.
- **Fixed:**
  - the Studio dropped a coding job's workbench and outcome, so a save could wipe the job;
  - it also dropped the customer voice;
  - the server now keeps a review job's answers when the form sends the job back without them;
  - AI improve is hidden for coding jobs.
- **Checks:**
  - API 408 tests (2 new, and new cases in the workbench test);
  - web 288 tests (8 new);
  - first load 168.2 KB, unchanged;
  - the form is its own 4.7 KB chunk.
- **Watch:** the isiZulu and isiXhosa HQ text parts are at 14.8 KB of their 15 KB budget. The next HQ text should
  move the coding-job text to its own part (as `en/code` did for the workbench).

## Gaps we fill and best recommendations (P2a-3)
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Authoring needs code or YAML (Exercism, GitHub Classroom) | A form in Scenario Studio, with clickable problem lines | Done |
| Hand-typed expected outputs | Fill from the solution (as CodeSignal does), and the check refuses a mismatch | Done |
| Quality review counts tests, doesn't prove them (HackerRank) | Check this job proves the solution, the bug, the prediction and the preview | Done |
| No record that a job was checked after an edit | Checked stamp; publishing needs it to match the job | Done |
| Fix jobs whose bug the tests don't catch | The check fails when the starting code or a new-data set passes | Done |
| Translating coding jobs' text | Task, ticket and hints in isiZulu, isiXhosa, Afrikaans | Proposed (after P2b) |
| Authors write the new-data sets by hand | AI suggests data and the engine proves it | P2d |
| A check from the author's browser is trusted | Server re-run of the proofs | P2c |
