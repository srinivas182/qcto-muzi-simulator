# P2d: AI fresh practice for coding jobs (JavaScript, Python, C++)

Srini approved continuing P2 (14 Dec 2026): "yes, proceed to continue". This is the last P2 sprint. Next comes the
Systems Support import.

## What the leaders do
- **Exercism, Codewars, LeetCode:** fixed exercise banks. Once a learner has solved them, there is nothing new at
  that level.
- **Khanmigo, Copilot-style tutors, ChatGPT "make me an exercise":** an AI writes new exercises on request, but
  nobody checks that its tests are right. Learners often meet wrong expected values or tasks that can't be solved.
- **Duolingo-style adaptivity:** practice is chosen from the learner's mistakes, but only from a fixed bank.
- **CodeSignal and HackerRank:** large banks written by authors, with server judging. There is no adaptation to a
  learner's own mistakes.

## Their weaknesses for us
- AI exercises are trusted as written: a wrong test teaches the wrong thing.
- Fixed banks run out, especially for a cohort that repeats a module.
- Adaptive practice doesn't know *coding* mistakes (off-by-one, integer division, text instead of number).
- AI tutors are sent the learner's chat, names and history (POPIA).

## Our design
1. **"New job by AI" in practice.** It appears on build and fix jobs (not notebooks or reviews) when HQ has set up
   the AI key and the code runner. It gives a new job of the same kind, language and outcome, set in a South African
   workplace.
2. **Targets the learner's mistakes.** The mistakes the coach found in this session, plus those kept with the
   learner's recent attempts in this programme, choose up to two mistake types the new job practises.
3. **Every AI job is proven before a learner sees it.** Our runner, not the AI, works out every expected value from
   the job's solution. The solution must then pass every check, and the starting code must fail at least one. The
   job needs three or more visible checks and two or more hidden ones, and must pass the same form rules as an
   author's job. A job that fails is thrown away and the AI tries once more.
4. **A shared pool.** Proven jobs are kept per source job and mistake type, so the next learner gets one at once with
   no AI cost. The pool is topped up in the background. Each source job keeps at most 40.
5. **POPIA.** The AI gets the job's own text, its language, outcome code and the mistake *types*. It never gets a
   name, a learner's code or anything about the provider. The solution never leaves the server.
6. **Practice only, clearly marked.** The job is labelled "Made by AI, checked by our engine". It never counts for
   marks and never stores an attempt. It is not marked as SME-reviewed. C++ and save-data Python run on the server
   with the AI job's own checks.

## Sub-sprints
- **P2d-1 (this PR):** the generator and proof, the pool, the learner endpoint, the button and the AI job player, a
  server run for AI jobs, and four languages of text.
- **P2d-2:**
  - "Practise my weak spots" on the learner's coding path, built from mistake history across jobs;
  - HQ sees the pool for each job (counts, mistake types) and can retire a job;
  - in the coding job form, "Suggest new data with AI", with the expected values worked out by the runner.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| AI exercises with wrong tests | The runner works out every expected value; solution passes, starting code fails | P2d-1 |
| Practice runs out | AI jobs per source job, pooled and topped up | P2d-1 |
| Practice ignores coding mistakes | Targets the coach's mistake types from the session and history | P2d-1 |
| Learner data sent to AI | Only job text and mistake types; never names or code | P2d-1 |
| AI content passed off as reviewed | Labelled AI-made, practice only, never SME-reviewed | P2d-1 |
| Waiting for the AI | Pool first; generation only when nothing new is left | P2d-1 |
| No plan across jobs | "Practise my weak spots" | P2d-2 |
| HQ can't see or retire AI jobs | Pool view per job, retire | P2d-2 |
| Authors type new data by hand | "Suggest new data with AI", proved by the runner | P2d-2 |

## P2d-1 report
**Built**
- `practice_jobs` table holding programme content only: the source job, language, mistake types, the proven
  scenario (with its solution, kept on the server) and the source job's version. A new version of the source job
  starts a fresh pool.
- `PracticeJobs` service:
  - **Targets:** the tags sent from the session count three, tags in the learner's last 30 attempts count one, and
    "wrong value" is ignored as too general. It keeps the top two.
  - **Generation:** the AI gets the published job's text, its outcome and plain-word mistake types. Its own
    expected values are ignored.
  - **Proof:** the runner works out every expected value from the solution. It rejects errors, `null`, NaN and
    duplicate calls. The job must pass the author form rules. The solution must then pass every check, and the
    starting code must fail one. There are two tries.
  - **Pool:** a learner gets a job they haven't seen, matching their mistakes first. Under six jobs, a top-up is
    queued (at most once per ten minutes for each job and mistake types). At most 40 jobs are kept.
- `POST /learn/enrolments/{e}/scenarios/{a}/practice-job`: 12 an hour per learner. It answers 503 with a plain
  message when AI or the runner isn't set up, or when nothing passed the proof. The scenario payload carries
  `ai_practice`.
- `POST …/run` takes `job` to run an AI job with its own checks (C++ and save-data Python).
- Web: "New job by AI" in practice on build and fix jobs, online only. The AI job opens in the same workbench,
  labelled "Made by AI, checked by our engine". The learner can try another (never one already seen) or go back to
  the job. The AI job's result never reaches the scenario or the attempt. There is text in four languages.
- Checked against the real runner with a Python, a JavaScript and a C++ draft: the expected values were worked out
  correctly (for example, C++ `average({1, 2, 2})` gave 1.6666666666666667).

**Checks**
- API: 417 tests passed. Tests cover the proof, the pool, top-up queueing, the AI job's own checks on the server,
  the AI never receiving learner or enrolment ids, and a job whose starter already passes never being kept.
- Web: 342 tests passed; lint and build clean; first load 168.4 KB.
- Mobile: 71 Jest tests passed; bundle unchanged at 3.50 MB (the feature is web-only).

**Gaps we fill (this sub-sprint)**: wrong AI tests are impossible, because the runner sets every answer; practice
no longer runs out; practice is aimed at coding mistakes; no learner data goes to AI; AI work is clearly labelled
and never counts.

**Proposed for later (P2d-2)**: "Practise my weak spots" across jobs; an HQ pool view with retire; AI-suggested new
data in the coding job form.

## P2d-2 report
**Built**
- **Practise my weak spots** (learner menu "Simulate"):
  - `GET /learn/enrolments/{e}/weak-spots` returns the three coding mistakes met most in the learner's last 60
    attempts, each with the coding job in their programme where it happened most. It leaves out "wrong value" and
    shows only when AI practice is set up.
  - The card explains each mistake in the coach's own words (four languages). "Practise with AI" opens that job in
    practice (`?run=practice&ai=tag`), and an AI job aimed at the mistake is requested at once.
- **HQ pool view** in the coding job form:
  - lists the AI practice jobs made from the job, showing title, mode, times served and the mistakes it practises.
    It shows counts only, never learner data;
  - "Retire" takes one out of use;
  - jobs made from an older version of the job show as out of use.
- **Suggest new data with AI** in the coding job form: the AI suggests new calls with South African data. The
  runner keeps only the calls the solution answers and works out their expected values. A set needs at least four
  good calls. The author must still run "Check this job" before publishing, so the checked stamp still guards it.
- Endpoints `POST /platform/code/suggest-data`, `GET /platform/simulators/{a}/practice-jobs` and
  `POST /platform/practice-jobs/{id}/retire` all require the content.author permission.

**Checks**
- API: 420 tests passed; Pint and PHPStan clean.
- Web: 345 tests passed; lint and build clean; first load 168.6 KB; HQ code text 2.4 KB.
- Mobile: 71 Jest tests passed; bundle within 3.5 MB.

**P2 is complete.** Next: the Systems Support (48573) material import.
