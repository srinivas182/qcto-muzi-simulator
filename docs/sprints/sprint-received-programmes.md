# Plan: the 8 received programmes, coding workbench, classroom video lessons (14 Dec 2026)

Srini (14 Dec 2026): Muzi has sent 8 programmes. Pause the others in HQ so we work only on these. Muzi's inputs:
each programme needs 3D simulators; programming courses need detailed problem simulators where learners write code
on a workbench and see if it is correct, or get buggy code to debug and fix, like the leaders; videos for each
course must be as detailed as a real classroom (what the topic is, common mistakes, tips), not a few minutes.

## The 8 programmes
| # | Received | In HQ now | Curriculum PDF |
|---|---|---|---|
| 1 | Technical Support | technical-support (live in pilot, 38 sims) | Have |
| 2 | System Support | systems-support | Have |
| 3 | SP-230374 C++ Programmer | **new** | Needed |
| 4 | SP-220373 JavaScript Programmer | **new** | Needed |
| 5 | SP-220330 Cybersecurity Defender | cybersecurity-defender | Needed |
| 6 | SP-220328 Technopreneur | technopreneur | Needed |
| 7 | SP-210604 Spatial Intelligence Data Scientist | **new** | Needed |
| 8 | SP-230375 Python Programmer | **new** | Needed |

Paused (9): Systems Development, BPO and Contact Centre, Robotics, Data Analytics, Cellphone Repair (live in
pilot), Laptop and PC Repair, Drone Piloting and Repairs, Intermediate and Advanced End User Computing.

---

## Sub-sprint P1 — Pause programmes in HQ (small, first)
- HQ Programmes page: **Active / Paused** switch per programme, with a reason; audit-logged.
- Paused means: hidden from academies' catalogues, packages, websites, Try pages, the simulator gallery, Launch and
  the deploy-time content load. Nothing is deleted; HQ still sees and edits it; **Resume** brings it all back.
- Classes already running on a paused programme keep working (no learner loses access mid-course); no new sales
  or enrolments.
- One-off: pause the 9 above; add the 4 new programmes as Active with their SAQA/QCTO codes, empty until
  their curricula are imported.

## Sub-sprint P2 — Coding workbench (the programming "simulator")
**What the leaders do:** Codecademy and freeCodeCamp (write code against a spec, instant tests), Exercism
(mentored exercises, "refactor this"), HackerRank/CodeSignal (hidden tests, timed, the hiring standard),
Scrimba (pause the video and edit the teacher's code), Replit (full browser IDE), CodeCombat (code drives a
visible game world).
**Their weaknesses for our learners:** puzzle-style tasks with no workplace context; US-centric; heavy on data and
always online; no QCTO mapping; assessors see a pass/fail, not how the learner got there.

**What we build:**
- A proper editor (syntax colours, line numbers, auto-indent, error underline) that works on a phone.
- Three job types, each written as a workplace ticket from a South African client:
  1. **Build it:** write code to a spec; visible tests plus hidden tests.
  2. **Find and fix the bug:** broken code plus a bug report; the learner reproduces, fixes, and explains the cause.
  3. **Read and predict / code review:** what will this print, which line is wrong, approve or reject a change.
- **See it work in 3D** (CodeCombat idea, our workplace version): the learner's code drives a 3D scene —
  a shop till, a warehouse robot, a traffic light, a sensor on a server rack — so correct and wrong code are
  visible, not just a red/green list.
- Hint ladder (nudge → concept → worked example), common-mistake detection ("you compared with = not ==").
- Assessor evidence: the final code, test results, number of runs, and the learner's own "why it broke" note.
- **Runtimes:**
  - JavaScript: in the browser (already works in a sandboxed worker).
  - Python: in the browser (Pyodide), downloaded only when a Python job opens, then cached.
  - C++: **recommended** a locked-down compile-and-run sandbox on our server (no network, time and memory limits,
    rate-limited). The in-browser alternative is a very large download, too heavy for learners' phone data.
  - Spatial data science: Python cells with tables, charts and a map view.
- Budget note: the editor and Python runtime load only inside coding jobs. The editor chunk is larger than our
  25 KB lazy-chunk limit, so this needs a stated exception for that chunk only; the shell budget stays as it is.

## Sub-sprint P3 — Classroom video lessons
**What the leaders do:** Udemy/Coursera/Pluralsight (hours of video, 5–15 min chapters), Khan Academy (teacher
works through problems), Scrimba (interactive screencasts).
**Their weaknesses:** long passive videos with high drop-off; no checks inside the video; one accent; no local
workplace examples; costly to update when content changes.

**What we build — one classroom lesson per module, about 20–45 minutes, in 5–10 minute chapters:**
1. Presenter opens: what this topic is and why it matters at work.
2. Concept explained with slides and a whiteboard.
3. Worked demo: live coding (or the 3D bench for hardware) typed and explained step by step.
4. Common mistakes: the wrong way, the error it causes, how to spot and fix it.
5. Tips and good practice from the workplace.
6. Recap, then 2–3 checkpoint questions inside the video before the next chapter.
- Chapters, transcript, captions, speed control, resume where you stopped, download for offline.
- **Recommended way to make them:** the AI presenter (HeyGen) only for openings, key points and recaps; the rest
  narrated in the South African voice over generated slides and code screencasts. In coding lessons the learner
  can pause and edit the teacher's code at that moment (Scrimba-style). This keeps avatar minutes, and cost, a small
  share of each lesson, and lessons can be updated or translated without re-filming.
- Every script is drafted by AI from the curriculum, then reviewed by Muzi's experts as now.

## Then, per programme
Import the curriculum → Launch (lessons, classroom videos, quizzes, final practical) → write the flagship jobs:
- Programmers (C++, JavaScript, Python): 30–40 coding jobs each across build / debug / review.
- Spatial Intelligence Data Scientist: Python and map jobs (clean data, map it, analyse a site).
- Cybersecurity Defender: 3D server room plus SOC desk (logs, alerts, phishing, incident report).
- Technopreneur: business-desk and conversation jobs (customer interviews, costing, pitching).
- Systems Support: 3D server room and admin desk jobs.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | When |
|---|---|---|
| Coding tasks without workplace context | Every coding job is a client ticket with a South African setting | P2 |
| Pass/fail only, no visible effect | Code drives a 3D scene so the learner sees it work | P2 |
| Debugging rarely taught | One in three coding jobs is find-and-fix with an explanation | P2 |
| Heavy data use | JS and Python run in the browser, cached; C++ on the server | P2 |
| Passive long videos | Chapters with checkpoint questions and editable code at any moment | P3 |
| Costly re-filming | Avatar only for key moments; slides and screencasts regenerate from the script | P3 |
| Assessors can't see process | Runs, hints used, final code and "why it broke" note kept as evidence | P2 |
| Pair-programming with an AI mentor that never gives the answer | Proposed for later |  |

## Order
P1 pause (this week) → P2 workbench (JS, then Python, then C++) → P3 classroom lessons (Technical Support first,
as it is live) → programmes in the order the curricula arrive.
