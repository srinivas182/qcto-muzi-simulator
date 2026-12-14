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
