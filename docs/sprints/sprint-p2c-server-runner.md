# P2c: the code runner on our server (C++, server re-checks, save-data Python)

Srini approved (14 Dec 2026): C++ runs in a server sandbox. Two more needs share the same runner:
- attempts that count for mastery are re-checked on the server, so a result can't be faked on the device;
- learners who can't download Python (6 MB) can run Python on the server instead (save data).

## What the leaders do
- **Judge0:** open-source; 60+ languages; runs each submission in `isolate` (the IOI sandbox), which needs
  privileged containers.
- **Piston:** open-source; runs code in an unprivileged container per language, with resource limits.
- **HackerRank, Codility, CodeSignal:** server-side runs with hidden tests; the verdict comes from the server, never
  the browser.
- **Replit:** a full container per user (an online IDE rather than graded jobs).

## Their weaknesses for us
- Judge0's `isolate` needs `--privileged`. That is a host-level risk we won't take on a server that also holds
  learner data.
- Hosted runners (Judge0 cloud, Sphere Engine) send learner code to a third party (POPIA) and charge per run.
- None knows our jobs: tickets, fix and review modes, the mistake coach, fresh data.
- Server-only runs need a steady connection, so a learner on a weak signal waits for every run.

## Our design
1. **One runner container** (`runner/`), built and deployed with the app:
   - no network: it sits on an `internal` compose network that only the app can reach, so there is no internet and
     no database;
   - no secrets, a read-only root filesystem, a non-root user, all capabilities dropped, `no-new-privileges`;
   - limits on processes and memory;
   - a shared token on every request.
2. **Each run** gets a fresh temporary folder (tmpfs), `prlimit` limits (CPU seconds, memory, file size, open
   files) and a wall-clock timeout, and is deleted afterwards. C++ compiles once; each check then runs as its own
   process, so a crash or an endless loop fails only that check.
3. **Languages:**
   - C++17 (g++);
   - Python with the same harness file the browser uses, so results match on the device, the server and CI;
   - JavaScript in Node with the same comparison rules.
4. **The checking engine in CI** calls the runner's own script for C++ jobs, so CI proves jobs with exactly the
   server's code.

## Sub-sprints
- **P2c-1 (this sprint):**
  - the runner service and its deploy;
  - `POST /api/v1/code/run`, for learners and HQ previews, rate-limited;
  - C++ on the workbench (`language: 'cpp'`), with a C++ coach (compile errors in plain words, integer division,
    off-by-one, uninitialised variables, `=` in conditions, missing `return`);
  - 10 C++ jobs on PM-02 and PM-04 practical activities, proven in CI.
- **P2c-2:**
  - server re-check of every attempt that counts (job mode): the final code is sent with the attempt, the server
    re-runs visible and hidden checks, and the attempt counts only if the server agrees;
  - a save-data mode for Python (run on the server; nothing to download).

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Privileged sandboxes on a server with learner data | Unprivileged runner, no network, no secrets, per-run limits | P2c-1 |
| Learner code sent to a third party | Runs on our own server only (POPIA) | P2c-1 |
| A crash fails the whole submission | Each check is its own process | P2c-1 |
| Compiler errors in jargon | The C++ coach explains them in plain words and points at the line | P2c-1 |
| Device results can be faked | Server re-check for attempts that count | P2c-2 |
| Weak-signal learners wait on every server run | Device-first for JavaScript and Python; server for C++ and save-data | P2c-2 |

## P2c-1 report
- **The runner** (`runner/run.py`, `runner/Dockerfile`): C++17, Python (the same `harness.py` as the browser) and
  JavaScript (Node `vm`).
  - Every process gets `prlimit` limits (CPU, memory, file size, open files) and a wall-clock timeout.
  - C++ compiles once, and each check then runs as its own process. A crash or a CPU timeout fails only that
    check, with a plain message ("Segmentation fault (reading memory that isn't yours…)").
  - Compile errors come back as one line with the learner's line number. An error inside a check says the function
    or its parameters are probably named differently from the task.
- **Deploy:**
  - the `runner` service runs on an `internal` network that only the app shares, read-only, with all capabilities
    dropped, `no-new-privileges`, and limits on processes and memory;
  - `deploy.sh` builds `simuwork-runner:<tag>`, creates `RUNNER_TOKEN` once on existing servers and rolls the
    runner back with the app;
  - the stack CI proves the app gets a C++ result, and that the runner can't reach the internet or the database or
    write its own code.
- **API:**
  - `POST /learn/enrolments/{e}/scenarios/{a}/run` (the learner's own published job), and
    `POST /simulators/{a}/run` for the gallery, tenant and platform. Both run the job's own checks (visible, all,
    or the preview); clients can't send their own.
  - `POST /platform/code/run` for authors' "Check this job".
  - Rate limits apply. Without a runner the app answers 503 with a plain message.
- **Web:**
  - `language: 'cpp'` on the workbench, run through the page's server context (learner, gallery, or the Studio's
    draft);
  - "Compiled and run on our server";
  - a C++ coach for semicolons, undeclared names, types, check-name mismatches, integer division, `=` in an `if`,
    off-by-one, crashes and division by zero;
  - C++ in the coding job form.
  - Each language's highlighting loads with its first job: the editor chunk dropped from 107.5 to 93 KB.
- **10 C++ jobs (CPP-S01 to S10):** VAT, averages (integer division), switch, a loop start bug, a struct basket,
  a std::map review (`at` throws), `=` in an `if`, a wallet class, sort/unique, and `std::string + int`. They are
  proven by the engine through the runner's own script, and pass "Check this job".
- **CI:** the web tests now also run when job files or the runner change, and the welcome-tour test no longer
  flakes (it waits until the tour is listening).
- **Checks:**
  - API 414 tests;
  - web 339 tests;
  - first load 168.3 KB.

## P2c-2 report

**Built**
- **Server re-check for mastery.** A real-job coding attempt now carries the learner's final code (up to 20,000 characters). The device's pass is kept as `device_passed`, but the attempt only counts (`passed`) after our runner re-runs the code against every check, hidden ones included. The re-check is a queued job (`RecheckCodeAttempt`), so an offline sync still saves at once. If the runner is busy or down, the job retries with back-off (30 s up to 1 h, 8 tries), then refreshes the learner's progress.
- **Save-data Python.** The Python download notice now offers "Save data: run on our server" for normal jobs (not notebooks). The choice is remembered on the device and can be switched back at any time.
- **Debrief note.** After a passed coding job, the debrief explains that the job counts once our server check passes.

**Checks**
- API: 415 tests passed; Pint and PHPStan clean.
- Web: 340 tests passed; lint and build clean; shell within budget.
- Mobile: 71 Jest tests passed; bundle 3.50 MB, at the 3.5 MB limit (new strings are web-only).

**Gaps we fill (this sprint)**
- The leaders mark a pass on the learner's device, so a pass can be faked. Our mastery comes only from a server re-run that includes hidden checks.
- Learners on small data bundles can now use Python without the 6 MB download.

**Proposed for later**
- Show "checking… / confirmed" on the learner's progress page.
- HQ report counting attempts where the device and the server disagreed (counts only).
