# Sprint U — Ease-of-use revamp (learner, training provider, HQ, reviewer)

**Why:** the 15 Dec 2026 demo with Muzi Ndlovu. Feedback: learners must hunt across tabs; HQ has too many menus;
"we look outdated next to the leading LMSs". Srini approved the version 3 previews on 15 Dec 2026
(learner dashboard and phone, training provider home and three reports, HQ readiness, expert reviewer) and the
version 2 previews (lesson flow, timed real job, marks and next challenge, assessments, topic editor, marks book).

**Rule for every screen:** one obvious next action; no tab hunting; everything a learner does is logged and can be
reported.

## What the leaders do

| Leader | What they do well | Weakness for our learners and providers |
|---|---|---|
| Coursera, LinkedIn Learning | Numbered outline, one Continue button, video plus transcript, streaks | Video and quiz only; no practical, no workplace evidence |
| Duolingo | Daily goal, streak, new challenge nudges, levels that get harder | Not tied to occupational outcomes or assessment |
| Moodle, TalentLMS | Gradebook, attempt history, report builder, exports | Hard to use; tabs and settings everywhere; no simulators |
| Labster, Transfr (simulators) | 3D practical simulations, guided then assessed | Same scenario each time (learners memorise); weak provider reports; no SA languages; heavy data |
| Docebo, 360Learning (authoring) | AI course drafting, review by experts in context | Expensive; no simulators or QCTO alignment |

## Gaps we fill and best recommendations

| # | Gap against the leaders | Recommendation | When |
|---|---|---|---|
| 1 | Learners get lost across tabs | Each topic is an ordered path: lesson → guided → practice → real job → quiz, with Next/Previous; the course opens on the next step | U1-1 (this sprint) |
| 2 | Simulators repeat the same case | Scenario pools per mode and level; a learner never gets a scenario they have seen until the pool runs out | U2-1 |
| 3 | No pressure that matches the workplace | Real job is timed (workplace norm ×1.5, longer per level), auto-submits at zero; practice untimed with a target time | U1-2 |
| 4 | Learners drop off after passing | Levels L1–L4; passing unlocks a harder unseen job after 3 days, with push/pop-up (WhatsApp later, opt-in) | U2-1 |
| 5 | Memorisable exams | Mid-course and final papers generated fresh each attempt from the outcome blueprint, timed, Part A questions + Part B unseen real jobs; 70% overall and 50% per area; retake after 3 days | U2-2 |
| 6 | Content waits months for expert review | Srini, 15 Dec 2026: an import builds lessons (text), simulators (guided, practice, real job), quizzes and the question bank with AI and **publishes straight away**, with no draft or review step. Muzi's team test as learners and trainers before go-live and send feedback with a Give feedback button (highlight + verdict + comment); HQ fixes in place. Videos stay a separate, costed button | U2-3 |
| 7 | Providers can't see attempt detail | Reports: every simulator try (job, time, marks per criterion, replay), every assessment try (paper, questions, jobs, time, score), consolidated per learner and per class; PDF, Excel, PoE pack; saved and emailed weekly | U3-2 |
| 8 | Provider home is a list of menus | "Needs you today" with one-click actions, live now, class health | U3-1 |
| 9 | HQ doesn't know what's missing | Readiness grid per programme and topic; "Generate missing" with cost and balance check first | U4-1 |
| 10 | HQ builder spread over many tabs | One programme page with topic cards and a topic editor drawer (lesson, video, material, simulators, quiz, feedback), import new curriculum as a diff | U4-2, U4-3 |
| 11 | Learner dashboard lists everything | Continue card, new challenge, coming up, today's goal and streak, skills by outcome; phone bottom bar Home · Courses · Challenges · Me | U1-3 |
| 12 | Questions while studying | "Ask about this lesson": AI answers from the lesson text only (no learner data to AI) | U1-3 |

Proposed for later: AI coach voice in home language during practice; expert ghost replay; skills passport with a
shareable link; opt-in cohort leaderboard (first names); facilitator live class view with jump-in help.

## Sub-sprints

| Sprint | Sub-sprint | Scope |
|---|---|---|
| U1 Learner journey | U1-1 Topic path | Numbered outline with type icons per step; ordered steps per topic; Next/Previous on every step; course opens on the next step; lesson shows notes, video when there is one |
| | U1-2 Full-screen jobs | Simulators full screen in the same tab; real job countdown, auto-submit, leave warning (logged); result card with marks per criterion and Next |
| | U1-3 Learner home | New dashboard (desktop and phone), daily goal and streak, skills by outcome, Ask about this lesson |
| U2 Content and challenge engine | U2-1 Scenarios and levels | Scenario pools per mode and level, never-repeat picker, L1–L4 unlock, 3-day challenge notifications, full attempt log |
| | U2-2 Assessments | Mid-course and final: blueprint, fresh paper per attempt, timed Part A + Part B, pass rules, retake wait, plan for weak areas |
| | U2-3 Import builds and publishes + feedback | Import → AI builds every topic's lessons, simulators, quizzes and question bank → published; Technical Support (new material) and Cybersecurity through it; Give feedback for testers and an HQ feedback inbox |
| U3 Training provider | U3-1 Provider home | Needs you today, live now, classes, seats |
| | U3-2 Reports | Learner simulator attempts, learner assessments, report builder, class consolidated, PDF / Excel / PoE, saved weekly email |
| U4 HQ | U4-1 Readiness | Programmes readiness grid, Generate missing with cost and balance check |
| | U4-2 Programme builder | One page: details, need, outcomes, topic cards; topic editor drawer; preview as learner |
| | U4-3 Import new curriculum | Upload, show the diff (new / changed / removed outcomes and topics), update or generate on top |

**Consolidated mark (Srini approved 15 Dec 2026):** best real job per topic, averaged over topics; mid-course and final
shown separately with their best attempt.

## Non-negotiables kept

Locked footer; RLS on every new table with isolation tests; POPIA (no learner data to AI, counts only in HQ
reports, opt-in WhatsApp); API under `/api/v1`, thin controllers; web first load ≤ 170 KB gzip (new screens are
lazy chunks ≤ 25 KB); all text in en, zu, xh, af.

## U2-3a: the two new packs (15 Dec 2026)

**Cyber Security Analyst (SAQA 118986, QCTO occupational certificate 252901-001-00):** curriculum, EAS, KM-01–09
(104 knowledge topics), PM-01–08 (48 practical skills), WM-01–03, each with learner guide, workbook, facilitator guide,
summative and memo. The existing module-pack import reads it as it is; the work-experience titles lost a code fragment
(") 00Compliance…"), now trimmed. A new programme in HQ (not Cybersecurity Defender, SP-220330).

**Technical Support (FETC: IT Technical Support, SAQA 78964, NQF 4, 171 credits):** a curriculum outline of 8 skills
programmes and one folder per unit standard (learner guide, facilitator guide, assessment guide, workbook, summative,
memo), plus Julocode's formative and summative assessment per unit standard. New reader `StandardsFolderPack`:

- The outline is a Word 97 table; antiword drops merged cells, so the outline is read with catdoc (added to the image).
- Topics: the 33 unit standards in teaching order (skills programmes 1–8; three extra electives with guides last).
- Outcomes: each learner guide SESSION (one per specific outcome), its learning outcomes as criteria
  (`TSP-US14917-SO1`). A unit standard without sessions gets one outcome and is listed to confirm.
- Every document is kept as source material by unit standard and kind (learner guide, memo, formative, …); Word's
  lock and temp files (~$…, ~WRL…) are skipped.
- Upload limit 120 → 300 MB (the pack is 259 MB).

**Import, build and publish (Srini, 15 Dec 2026):** with publish, the import starts the launch straight away
(lessons, simulators and quizzes built with AI and published as they are made; no videos). No draft or review step;
Muzi's team test as learners and trainers and send feedback.

## U2-3b: Give feedback (15 Dec 2026)

- Every step bar (lesson, simulator, topic quiz) has **Give feedback**: Looks right / Needs a change / Wrong or unsafe,
  a comment (needed unless it looks right) and the words the tester highlighted on the page.
- Stored per academy (`content_feedback`, forced RLS); HQ → **Tester feedback** lists wrong first, then changes,
  with the programme, step, academy and the tester's first name only (POPIA), a link to the studio to fix it, and
  Mark done / Reopen.
- New guard test: every table with a `tenant_id` has forced row-level security (tenant_domains excepted: it maps a
  host to its academy before any academy is known).
- Speed: web first load is 169.6 KB of 170 KB. U1-2 starts with a size pass to make room for the next screens.

## U1-2: full-screen simulators and the timed real job (15 Dec 2026)

- **Speed first:** English in the first load is now only learner and play text (16.6 KB); staff and QA text load
  with staff screens (which wait for it, so no raw keys flash), or the first time any screen asks for a key it
  lacks. First load 169.6 → 152.8 KB of 170, room for the screens to come. The public phone check's text moved to
  the play part.
- **Full screen:** every practice and real-job run fills the screen in the same tab (title and mode on top).
- **Real job is time-bound:** a countdown (red in the last minute) and at zero the job is handed in as it stands.
  Leaving a real job asks first ("Leave the real job? The clock keeps running…"). Leaving the screen (another tab or
  app) is counted. The result card says time taken of the limit, "Time's up" when it ran out, and how often the
  learner left the screen.
- **Practice is untimed:** it shows the time so far against the target ("4:10 · aim for 12 min").
- **Server:** for a real job the attempt records `limit_seconds`, `timed_out` (worked out on the server from the
  duration, never trusted from the device) and `away`, for the provider reports (U3-2).

## U2-1: scenario pools, levels and new challenges (15 Dec 2026)

- **Four levels:** L1 easy, L2 medium, L3 tough and a new **L4 expert** that HQ can set on a scenario (migration
  widens the database check). Scenario Studio and the learner's sections show it.
- **Never a repeat, climbing the levels** (`familyPicks`): in each skill, the real job (the one that counts) is the
  easiest scenario not yet tried as a job, at most one level above the learner's best passed job; practice is
  another scenario not yet practised (no harder than the job where possible); guided shows a third. Ties are broken
  per learner, so a class doesn't all meet the same case. The topic outline shows each step's level.
- **New challenge every 3 days** (`challenges`): after a real job is passed, the next unseen job one level up (or the
  same level when none is higher) opens three days later. The course page shows "New challenge unlocked · Level n"
  with Take the challenge, and pops up once per challenge; before it opens, it says in how many days.
- **Attempt log:** every simulator attempt now records the skill family and level (with the steps, score, time,
  `timed_out` and `away` from U1-2). The learner's results carry `passed_at` and `tries` per mode.
- **Proposed for later:** the 3-day challenge as a WhatsApp or SMS message (needs Meta template approval and has a
  cost per message); the new home screen (U1-3) shows it too.

**Scenario pools:** the pools grow from the AI build on import (U2-3a) and from the seeded engines in U2-4, where
every attempt is a fresh case.

## U1-3: the learner home (16 Dec 2026)

- **Continue opens the next step of the topic path** (lesson, guided, practice, real job or the topic quiz), with its
  unit, step number, minutes and level: the same order as the course outline (U1-1).
- **New challenge** right under Continue when one is open (or when it opens), and at the top of Challenges.
- **Coming up:** the next four steps after Continue, with their kind and level; locked ones say they open after the
  step before.
- **Today:** a ring for today's goal (2 steps a day, new on the server: `rewards.today`), the streak, the weekly goal
  and stars, flashcards due and open assessments.
- **Skills by outcome:** the four that need work first (weak, growing, not tried), each with Practise (opens the
  simulator that trains it most in practice mode), and "See all my skills".
- **Phone bottom bar:** Home · Courses · Challenges · Me. "Simulate" became Challenges (new challenges first, then every
  simulator and the rush hour); "Progress" became Me (my report, assessments, stars and badges, my details).
- **Ask about this lesson:** the lesson's coach button now says so; the answer comes from the lesson's text only. With
  no AI key (or when the AI is down) it still answers, with the lesson's own sentence that best matches the question
  ("These are the lesson's own words…"), or says the lesson doesn't cover it and to ask the trainer. Questions are not
  stored (a daily count only), and only the lesson text and the question go to the AI.
- Speed: first load 153.6 KB of 170; the learner language part about 13 KB of 15.

### Gaps we fill and best recommendations (U1-3)

- *Gap (Coursera, Duolingo):* a Continue button and a streak, but nothing about workplace skills. **Ours:** Continue goes
  to the next practical step, and the home shows skills by QCTO outcome with what to practise (this sprint).
- *Gap:* an AI tutor that needs a paid key to work at all. **Ours:** the lesson's own words answer when there is no
  key (this sprint).
- *Proposed later:* the daily goal set by the learner (1, 2 or 3 steps); the challenge as an opt-in WhatsApp message.

## U2-2: the mid-course and final assessments (16 Dec 2026)

- **Made automatically** from the programme, no authoring: the **mid-course** covers the first half of the units
  (20 questions, 30 minutes, 1 real job); the **final** covers every unit (30 questions, 45 minutes, 2 real jobs).
  Each is offered once its units have at least 8 questions.
- **Blueprint and fresh papers:** Part A shares its questions evenly over the units it covers (a short unit gives way)
  from the lessons' questions; a retake gets questions it hasn't had first. Part B picks real jobs the learner has
  not done as a real job (nor in an earlier attempt), one per unit where it can. The answer key stays on the server.
- **Timed:** Part A's minutes plus 25 minutes per job; Part B jobs run full screen like any real job (one try, then
  back to the assessment). When time runs out, the attempt ends with what it has.
- **Pass rules:** Part A and Part B count half each; pass with 70% overall and at least 50% in every unit of Part A.
- **Retake:** after three days; once passed, it is done.
- **Plan for weak areas:** the units under 70% in Part A, or whose job failed, with a link to revise.
- **Where:** in the course outline (mid after the first half of the units, final at the end) and its own page with
  the rules, the attempt, the result per unit and every attempt (Part A, Part B, overall, time).
- **Record for reports:** every attempt (paper, marks per unit, jobs with marks and time, start, finish) is kept per
  academy (new table `course_assessments`, forced RLS) for the provider reports in U3-2.

### Gaps we fill and best recommendations (U2-2)

- *Gap (Moodle, TalentLMS):* quizzes of fixed questions that learners pass around. **Ours:** a fresh paper and unseen
  real jobs every attempt (this sprint).
- *Gap (Labster):* simulations not part of a timed assessment. **Ours:** Part B is real jobs inside the assessment clock
  (this sprint).
- *Proposed later:* the provider sets the stage sizes and the pass rules per class; a facilitator can allow an early
  retake.

## U3-1: the training provider home (16 Dec 2026)

- **Needs you today** at the top, most urgent first, each with Open (and a one-click action where there is one):
  learners quiet for a week (**Remind them** sends the standard reminder to all of them at once, within the same
  limits as the daily reminders: once a week, three in a row, never when the learner turned reminders off; audited),
  registers still open today, results waiting for an assessor, learners who didn't pass a mid-course or final
  assessment in the last two weeks, workplace days to confirm, licences ending within 30 days, and free seats.
- **Learning now:** learners in a lesson or simulator in the last 15 minutes (first names, what and how long),
  with live classes as before.
- **Seats in use** (managers): used of total across the academy's active licences.
- A manager sees the whole academy; a facilitator sees their own classes (and no seats). The rest of the home (numbers,
  my classes, registers, assessing, moderation) stays below.

### Gaps we fill and best recommendations (U3-1)

- *Gap (Moodle, TalentLMS):* dashboards of menus and charts, no "do this now". **Ours:** a short list of today's work
  with the action one click away (this sprint).
- *Proposed later:* the reminder by WhatsApp template (needs Meta approval and costs per message); a facilitator's live
  view of who is stuck in a simulator, with jump-in help.

## U3-2: provider reports: every try, every attempt, the consolidated mark (16 Dec 2026)

- **On each learner's report** (staff): **Tries and marks**:
  - the **consolidated mark** (approved 15 Dec 2026): the best real job in each topic that has simulators, averaged
    over those topics (a topic with no real job yet counts 0), with how many topics have one;
  - the **mid-course and final** apart: best, number of attempts, passed;
  - **topics**: practice tries, real-job tries and the best real job per topic;
  - **every mid-course and final attempt**: when, Part A (and per unit), Part B (each job and its mark), overall, time;
  - **every simulator try** (all, real jobs or practice): when, the simulator with its skill and level, the time
    against the limit, ran out of time, left the screen, the score and passed, and the criteria right first time by
    outcome.
- **On each class report:** the **marks book**: per learner the consolidated mark, topics passed, practice and
  real-job tries (and passes), and the mid-course and final (best and number of attempts).
- **Download for Excel** (CSV) for both, audited (`reports.exported`), for staff with the export right.
- Proposed next (U3-2b): the PDF and PoE pack of the same, the report builder (choose columns and classes, save it),
  and the saved report emailed weekly.

## U4-1: HQ readiness and Generate missing (16 Dec 2026)

- **HQ → Readiness** (new menu item): every programme with its topics as coloured squares (ready: a live lesson, a
  live simulator and at least 5 quiz questions; partly ready; missing), the percentage ready and the counts. Each
  square says its topic, lessons, simulators and questions.
- **Generate missing** per programme: choose lessons (text), simulators (guided, practice and real job) and quizzes;
  it shows how many of each are missing and the **cost before anything starts** (about R… for n items), with this
  month's AI spend and budget. It won't start without the AI key, or when the cost is more than the budget left
  (the launch's "draft the gaps" step obeys the same check). In a programme live for testing, each item goes live as
  it is made; videos stay a separate button.
- **AI spend:** every AI call now records its tokens per month and model (no content, no learner data); the rand
  figure is an estimate from prices set on the server (`ANTHROPIC_PRICE_IN`, `ANTHROPIC_PRICE_OUT`, `USD_ZAR`;
  defaults 3 and 15 US$ per million tokens and R18.50: set the real ones). HQ sets the **monthly AI budget**
  (Settings right), audited.

### Gaps we fill and best recommendations (U4-1)

- *Gap (Docebo, 360Learning):* AI authoring with no view of what is missing or what it will cost. **Ours:** a readiness
  grid and a cost check before one click (this sprint).
- *Proposed later:* the cost per provider when a provider pays for its own AI drafts; an alert at 80% of the budget.

## U4-2: the programme on one page: topic cards and the topic editor (16 Dec 2026)

- An HQ programme now opens on **Topics**: one card per topic with its readiness (ready, partly, missing), lessons,
  simulators, quiz questions and open tester feedback. The other tabs stay for the details.
- **The topic editor** opens beside the cards: the topic's outcomes; its lessons (live or not, with or without a video,
  their questions), each one click from Lesson Studio; its simulators (skill and level), each one click from Scenario
  Studio and with Preview; whether the topic quiz has enough questions (5); its open feedback, linked to the inbox.
- **Generate what's missing** for that topic only (lessons, simulators, quizzes for its outcomes), with the cost shown
  and the same AI key and budget checks as U4-1.

## U4-3: import a new curriculum and see what changes (16 Dec 2026)

- Choosing a curriculum pack (.zip) in Build a programme now **compares it with the published curriculum first**,
  before Import is pressed, and saves nothing: topics new, removed and kept; outcomes new, removed, reworded (with the
  new wording) and the same; and how many lessons and simulators are linked to outcomes that go away (they come
  across and are linked again through the crosswalk: the MCS map, the AI, then an expert).
- Works for all three pack layouts (QCTO module packs, unit-standard packs, one folder per unit standard).
- After the import, Readiness and the topic cards show the new topics and outcomes; Generate missing makes what they
  need, on top of what came across.
