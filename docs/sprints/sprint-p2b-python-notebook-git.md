# P2b: Python on the workbench, a notebook for Spatial Intelligence, and a Git simulator

Srini (14 Dec 2026): "continue one after other to finish P2". P2b brings the P2a workbench to the Python Programmer
(SP-230375), adds a notebook view for the Spatial Intelligence Data Scientist (SP-210604), and adds a Git simulator.
Every coding programme's PM-01 asks for Git ("Getting started with GIT").

## What the leaders do
- **Python in the browser:** JupyterLite and Pyodide-based tools (and several learning sites) run CPython compiled
  to WebAssembly on the learner's device: no server, no install. DataCamp and Kaggle run Python on their servers.
- **Exercises:**
  - Codecademy and DataCamp check the learner's code against expected output or variables, with hints.
  - Exercism runs real test suites and has mentors.
- **Notebooks:** Jupyter, Colab and Kaggle give cells you run in order, with tables and charts under each cell.
  Exercises inside notebooks (e.g. nbgrader) check variables after the cells run.
- **Git:**
  - Learn Git Branching is a client-side pseudo-git: a command line and a live commit tree, with tutorial levels,
    "git golf" and a level builder.
  - It deliberately leaves out `git add` and the staging area.
  - GitHub Skills uses real repositories and Actions to check each step.

## Their weaknesses for our learners
- **Data cost.** Python in the browser is a several-megabyte download (Pyodide 314: about 6.4 MB gzipped, once).
  Server-run Python needs a constant connection. Neither tells the learner what it will cost them.
- **Exercises aren't work.** They are "write a function that returns x". There is no ticket from a person, no
  workplace data, and no "fix the code" or "review the change" with a proven bug.
- **Notebooks have no guard rails.** Running cells out of order gives confusing results, and graders check only the
  final variables.
- **Git tools teach either commands or the real thing.** Learn Git Branching has no staging, no conflicts to resolve
  by hand and no pull requests. GitHub Skills needs a GitHub account and a stable connection.
- **Little matching to QCTO practical activities**, and no evidence for the logbook.

## The plan (three sub-sprints)

### P2b-1: Python on the workbench
- **Pyodide on our own server**, never a third-party CDN, so learner traffic stays with us (POPIA). It downloads
  only when a learner opens a Python job, and the browser caches it for good.
- **Before the first download** the learner sees the size ("about 6 MB, once; Wi-Fi is best") and can continue or
  come back later. After that it starts from the cache.
- **The same workbench** in Python, with all three modes (Build it, Fix the code, Review a change), previews, fresh
  practice, the coach and the hint ladder. Each run uses a fresh interpreter in a throw-away worker with a time
  limit, so an endless loop is stopped as in JavaScript.
- **A Python coach** for the common mistakes:
  - `IndentationError`;
  - `=` instead of `==`;
  - an off-by-one `range`;
  - `str + int` (`TypeError`), and text that should be a number;
  - a function with no `return` (it gives `None`);
  - `/` where `//` is meant;
  - a name that isn't defined;
  - changing a list while looping over it.
- **The checking engine proves Python jobs in CI** with the same Pyodide (Node), exactly as the JavaScript jobs.
- **12 Python jobs** linked to PYP practical activities (PM-02 data types, PM-03 decisions, loops, functions and
  dates, PM-04 classes, files and exceptions). Workplace tasks: a spaza shop till, taxi rank fares, electricity
  units, stokvel payouts, clinic queues, matric results.
- **The coding job form** gets a language field, and "Check this job" runs Python jobs in the same Python sandbox.

### P2b-2: Notebook view (Spatial Intelligence Data Scientist)
- Cells that run in order with their outputs: text, tables and simple charts.
  - A cell edited above re-runs the cells below, so results never come from a stale order (our guard rail).
- Notebook jobs check variables and outputs after the cells run, proven in CI.
- Small, local datasets: ward populations, clinic locations, rainfall. Only the packages a job needs load (numpy,
  pandas), and the learner sees their size first.
- Map output (points on a simple map) for the spatial programmes, drawn from the learner's data.

### P2b-3: Git simulator
- A small Git that runs in the browser, with a command line and a live commit graph:
  - files, the staging area, commits, branches, switching, merging;
  - a merge conflict the learner resolves in the editor;
  - a remote, push and a pull request.
- Levels are workplace jobs, for example "Your teammate merged first: pull, fix the conflict in fees.js, push."
  - Each level is checked on the repository's final state, not on the commands typed, so any correct route passes.
  - The fewest commands is shown as a tip, not a score.
- Linked to PM-01 "Getting started with GIT" in the JavaScript, Python and C++ programmes.

## Budgets
- No change to the app shell (first load ≤170 KB gzip).
- Pyodide is its own download, only on Python and notebook jobs. Its size is shown before it downloads, and the
  budget script checks it as a separate file.
- The Git simulator is its own lazy chunk (≤25 KB gzip).

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Hidden data cost of browser Python | Size shown before a one-time download, cached for good, served from our server | P2b-1 |
| Python exercises aren't work | Workplace tickets, fix and review jobs with proven bugs, previews | P2b-1 |
| Generic error messages | Python coach naming the common mistakes, pointing at the line | P2b-1 |
| Notebook cells run out of order | Edits re-run the cells below; checks run on a clean run | P2b-2 |
| Git tools skip staging, conflicts and PRs | Staging, a conflict to resolve and a pull request, checked on the end state | P2b-3 |
| No link to QCTO practical activities | Every job is linked to its PA code, with evidence for the logbook | All |
| Low-data learners can't download Python | Server-run Python for "save data" mode (with the C++ sandbox) | Proposed for P2c |

## P2b-1 report
- **Python on the workbench**, using Pyodide 314.0.8 (Python 3.14 in WebAssembly):
  - served from our own server under `/pyodide/314.0.8/`, cached for good (Caddy: immutable);
  - one warm worker per device: the first start takes about 3 s, then each run takes milliseconds;
  - each run uses a fresh namespace;
  - the worker is cut off from the network, and the bridge modules (`js`, `pyodide_js`, `micropip`) are blocked
    before any learner code runs;
  - `input()` is replaced with a plain message.
- **Endless loops** are stopped by a step limit on the learner's own lines (300,000). The limit is the same on
  every device and in CI; in Chrome a `while True` stops in about 60 ms. A 6-second worker limit is the backstop.
- **One-time download.** Before the first download, learners see "about 6.4 MB, once; Wi-Fi is best". The budget
  script measures the real size (6.1 MB gzip) and fails the build if it is ever bigger than what learners are told.
- **Python coach:**
  - `IndentationError`; `=` in an if; a name that isn't defined; `None` returned (print instead of return);
  - `str + int`; text instead of a number; `range` and index errors; `/` instead of `//`;
  - changing a list while looping over it; a missing dictionary key;
  - the editor marks the line the error names. The on-screen keys get an indent key and a colon.
- **12 Python jobs (PYP-S01 to S12):** 4 build, 6 fix, 2 review. They are linked to PM-02, PM-03 and PM-04
  practical activities.
  - Workplaces: spaza till, taxi rank, municipal electricity, matric symbols, clinic queue, stokvel, a loan desk, a
    taxi association wallet, hardware slips, courier zones, catering payments, expired stock.
  - Each job has 4 new-data sets.
  - The checking engine proves all 24 jobs (JavaScript and Python) in CI with the same harness.
- **The coding job form** gets a language choice, and "Check this job" runs Python jobs in the Python sandbox. All
  24 jobs pass it.
- **Checks:**
  - API 409 tests;
  - web 303 tests;
  - first load 168.2 KB, unchanged;
  - editor chunk 100.7 KB of 110 with the Python mode.

## Gaps we fill and best recommendations (P2b-1)
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Hidden data cost of browser Python | Size shown before download, one-time, cached, our own server; the build fails if the size grows past what we tell learners | Done |
| Browser Python can reach the page and network | Worker without network; `js`, `pyodide_js` and `micropip` blocked | Done |
| Endless loops freeze the tab | Step limit on the learner's lines, the same everywhere; worker limit as a backstop | Done |
| Python exercises aren't work | 12 workplace jobs with tickets, fix and review jobs whose bugs are proven | Done |
| Generic tracebacks | Python coach in plain words, pointing at the line | Done |
| Low-data learners | Server-run Python in "save data" mode | Proposed (P2c, with the C++ sandbox) |
| Python job text in other languages | Translate the task, ticket and hints | Proposed (after P2b) |
