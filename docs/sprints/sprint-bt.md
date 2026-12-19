# Sprint BT — Build all tops up pools and question banks (19 Dec 2026)

Approved by Srini after Technical Support showed Pools of 6+ at 24/33 and the assessment bank at 645 of 990.

## What market leaders do
- Content tools generate one quiz per lesson and stop there. Variety in practice is left to authors.

## Their weaknesses
- Small question banks: learners see the same questions again, and assessments draw from too few.
- One or two practice jobs per topic: learners memorise them.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Each topic's lessons hold 30 questions (quiz plus bank). The build adds the rest, 12 per AI call, from the programme's material, without repeating questions already asked | this sprint |
| Questions already written but not live go live on the next build at no AI cost | hotfix #261, kept |
| Each topic has 6 scenarios. The build adds different jobs (another customer, fault and setting), filling the thinner of practice or real-job | this sprint |
| The plan says what will be added and what it costs, on every screen | this sprint |
| Expert review of AI questions and scenarios | unchanged: experts review afterwards, as in pilot |

## Delivered
- `ProgrammeBuild`:
  - **board:** each topic short of 30 questions gets a `quiz` item `{checks, waiting, need}`; each topic with 1–5 scenarios gets a `pool` item `{have, need}`; `missing` adds `quiz_questions`, `quiz_calls`, `pool` and `pool_jobs`.
  - **quiz():** fills the topic to 30, counting its other live lessons. It makes up to three calls of 12 per item and tells the AI the questions already asked. With pilot on, the lesson goes live.
  - **pool():** makes the missing scenarios, alternating practice level (`easy`) and real-job level (`tough`), each told to differ from the topic's existing jobs. Pilot go-live publishes them like any new item.
  - **estimate:** quiz cost by AI calls (not topics); pool cost per scenario. Choosing "Simulators" includes pools; choosing "Quizzes and question banks" includes the bank top-up.
- `AiUsage::PER_ITEM`: `quiz` is one call of 12 questions; `pool` is one scenario.
- `ProgrammePlan::make` adds `quiz_questions`, `pools` and `pool_jobs`. PlanCard, Programmes and the topic plan show "brings N topics up to 30 questions each" and "adds N scenarios so each topic has 6".
- Tests:
  - ProgrammeBuildTest: the bank is topped up to 30 in 3 calls, waits at no cost, then goes live with no new AI call; a pool gets one practice and one real job, asked to differ from the existing jobs;
  - ReadinessTest: counts include pools.
