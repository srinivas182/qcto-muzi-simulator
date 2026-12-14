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

## P2b-2 spec: the survey notebook (Spatial Intelligence Data Scientist)
**What the curriculum asks.** SP-210604's practical modules are survey and geospatial computation:
- PM-01: distance and direction between two coordinated points (PA0104, PA0201), fixing a point by polar
  (PA0204), levelling (PA0202), taping (PA0205);
- PM-02: the position of a point from observations (PA0101), quantities from plotted data (PA0103), reducing
  distances (PA0104), verifying field measurements (PA0201).

These are calculations a surveyor does in a field book or a spreadsheet. A notebook with a plan of the points fits
them better than an app-style coding job.

**What the leaders do.**
- Jupyter, Colab and Kaggle: cells run in any order, with output under each cell.
- nbgrader and Codio grade the variables left after the notebook runs.
- Survey software (Trimble Business Center, Leica Infinity) does the computations for the surveyor; training
  courses teach them on paper or in Excel.

**Their weaknesses for our learners.**
- Cells run out of order give results the code no longer explains, and graders check only the end state.
- Generic data science datasets: nothing about a site in Soweto or a stand being fixed for a title deed.
- The software hides the computation. The QCTO assessor wants the learner to compute the join and the area.
- No plan of the points, so a wrong bearing isn't seen until the field.

**This sub-sprint.**
1. **Notebook jobs on the workbench.** Text cells explain the field situation. Given cells hold the field data.
   The learner's cells hold the code they write or fix.
2. **Always in order.** Running a cell runs every cell above it from a clean start, so what you see is always what
   the code gives (our guard rail). Checks run on a clean run of the whole notebook.
3. **Output under each cell:**
   - printed lines and the value of the last line, as in Jupyter;
   - `table(rows)` for a neat table;
   - `plot(points, lines)` for a plan of the survey points, drawn to scale with north up, so a wrong bearing is
     seen at once.
4. **Pure Python plus `math`:** no extra download beyond Python itself.
5. **6 survey jobs (SIDS-N01 to N06):** the join, a polar fix, area by coordinates (fix), levelling by height of
   instrument, slope taping (fix: degrees versus radians), and traverse misclosure against the accuracy standard.
   The checking engine proves them all in CI, with new-data sets.
6. **Coordinates:** a local site grid (Easting, Northing) with bearings clockwise from north. The South African Lo
   system (Y west, X south) is proposed once a subject expert has reviewed how the jobs present it.

**Gaps we fill and best recommendations.**
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Out-of-order cells and stale results | A cell always runs from a clean start with everything above it | P2b-2 |
| Graders see only the end state | The same checks on a clean run, plus the coach on the cell that failed | P2b-2 |
| Survey software hides the maths | Learners compute joins, polars, areas and levels themselves | P2b-2 |
| No picture of the survey | A to-scale plan of the points with north up, from the learner's own results | P2b-2 |
| Generic datasets | South African site jobs: a township stand, a school field, a road reserve | P2b-2 |
| Lo system (Y west, X south) | Present the jobs in the Lo system once a surveyor has reviewed them | Proposed |

## P2b-2 report
- **Notebook jobs on the workbench.**
  - Text, given and learner cells. Running a cell runs every cell above it from a clean start; Run runs the whole
    notebook and the checks.
  - Under each cell: printed lines, the value of its last line, `table()` and `plot()`. The plan is drawn to scale,
    with north up and a scale bar.
  - Checks run on the whole notebook as one program (the code cells joined in order), so every proof, the coach and
    "Check this job" work unchanged.
- **The server builds a notebook's starting code and solution from its cells.** Cell solutions never reach
  learners, and notebook jobs are always Python. Jobs without a notebook are unchanged, so their checked stamps
  still match.
- **6 survey notebooks (SIDS-N01 to N06):** the join, a polar fix, area by coordinates (fix), height-of-instrument
  levelling with the arithmetic check, slope taping (fix: degrees versus radians), and traverse misclosure against
  1 in 5000.
  - Places: Protea Glen, Umlazi, Botshabelo, Inanda, Ngome and KZN.
  - Each has 4 new-data sets.
  - The engine also runs every notebook cell by cell with the solution.
- **The coding job form edits notebooks:**
  - text, given and learner cells, each learner cell with its solution;
  - move and remove cells;
  - "Make it a notebook" for a Python job.
- **Language files:** the coding-job form text moved into its own small HQ part (2 KB). The HQ parts are back to
  13 KB of 15.
- **Checks:**
  - API 410 tests;
  - web 312 tests;
  - first load 168.3 KB;
  - tested in Chrome: the plan, the table and 3 of 3 checks pass with the solution typed in.

## Gaps we fill and best recommendations (P2b-2)
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Out-of-order cells, stale results | Cells always run from a clean start with everything above | Done |
| Graders see only the end state | The same checks on a clean run; errors shown on the cell that failed | Done |
| Software hides the computation | Learners compute joins, polars, areas, levels and misclosures | Done |
| No picture of the survey | A to-scale plan with north up, from the learner's results | Done |
| Lo system (Y west, X south) | Present jobs in the Lo system after a surveyor's review | Proposed (needs an SME) |
| Notebooks from real field data | Import a CSV of observations into a given cell | Proposed (after P2) |

## P2b-3 spec and report: the Git simulator
**What the curriculum asks.** PM-01 PS04 "Getting started with GIT", in the JavaScript and Python programmes:
create and use a repository (PA0401), start and manage a branch (PA0402), make changes and push them as commits
(PA0403), open and merge a pull request (PA0404). The C++ programme follows once its PM-01 documents arrive.

**What the leaders do.**
- Learn Git Branching: a client-side pseudo-Git with a live commit tree, levels, "git golf" (fewest commands) and a
  level builder. It deliberately leaves out `git add` and the staging area.
- GitHub Skills: real repositories, with GitHub Actions checking each step.
- Oh My Git!: a game with cards for commands.

**Their weaknesses for our learners.**
- Learn Git Branching has no staging, no file editing and no conflicts to fix by hand. Its golf scoring rewards
  memorised command sequences over understanding.
- GitHub Skills needs a GitHub account, an email and a steady connection, and a learner's mistakes are public.
- None of them gives a workplace reason for the work, or links to QCTO practical activities.

**Built (P2b-3).**
- **A small Git in the browser** (pure and deterministic, so CI proves every job):
  - files and the staging area; `status`, `add`, `commit` (`-m`, `-am`), `log`, `diff`, `restore`;
  - `branch`, `switch` and `checkout` (`-c`, `-b`), and `merge`: fast-forward and three-way, with conflict markers
    round only the lines both sides changed, as diff3 does;
  - `merge --abort`, then `push`, `pull` and `fetch` against an `origin`, with a push rejected when the remote is
    ahead;
  - `gh pr create` and `gh pr merge`;
  - errors explain what to do next in plain words.
- **The screen:**
  - a terminal with command history;
  - files with Git's status marks and a "Conflict" badge, edited as in a real editor;
  - a live commit graph showing branches, HEAD and `origin/...`;
  - the goals. Practice ticks goals off as they are met; a real job shows them only when the learner presses
    "Check my work".
  - Any route that meets every goal passes, because goals are checked on the repository's end state.
- **6 jobs (G01 to G06) for QuickDrop Couriers in Durban:**
  - first commit;
  - a branch for zone C;
  - merge and delete the branch;
  - a merge conflict with Musa's change;
  - push and a pull request;
  - a push rejected because Thandi pushed first.

  They load into the JavaScript (JSP-G01 to G06) and Python (PYP-G01 to G06) programmes with their PM-01 PA codes.
- **The checking engine in CI** plays every job's reference solution and proves:
  - every command works;
  - every goal is met at the end;
  - the start doesn't already meet them.
- **Server and Studio.** Kit `git` and scene `git-terminal`; one scored step, so a Git job is scored like every
  simulator. The reference solution is stripped for learners. Scenario Studio previews Git jobs and notes that they
  are written as files and proven by the engine.
- **Checks:**
  - API 411 tests;
  - web 327 tests;
  - first load 168.3 KB;
  - tested in Chrome: the conflict in G04 shows only the FEES line between markers.

## Gaps we fill and best recommendations (P2b-3)
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| No staging, editing or hand-fixed conflicts | Staging area, an editor, diff3 conflicts round the lines both sides changed | Done |
| Golf scoring rewards memorised commands | Goals checked on the end state; any correct route passes | Done |
| Needs a GitHub account and a steady connection | Runs in the browser, nothing to sign up for, mistakes stay private | Done |
| No workplace reason | A courier company's fee table, teammates' changes, a pull request | Done |
| Git jobs written by experts in HQ | A Git job form with "Check this job" | Proposed (after P2) |
| C++ programme's Git jobs | Load the same jobs with CPP codes when PM-01 arrives | Waiting on Muzi |
| Git and coding jobs in the mobile app | The app opens these jobs on the web for now | Proposed |
