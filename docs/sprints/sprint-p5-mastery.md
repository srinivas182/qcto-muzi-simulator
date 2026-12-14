# P5: mastery gates and the Ready badge

From the "100% confident" plan: no learner finishes without proof, and the learner sees the proof.

## What the leaders do
- **Khan Academy:** mastery levels per skill from practice and quizzes. The learner sees each skill's level.
- **Duolingo:** strength per skill, decaying without review.
- **LMSs and SETA platforms:** completion percentages; a certificate after the last module, whatever the learner
  can actually do.

## Their weaknesses for us
- Completion is not ability: a learner can finish without having done the job unaided.
- Practical skills are rarely proven separately from knowledge, and hints or AI help count as if they were not used.
- Facilitators can't see exactly which outcome is missing before the external assessment.

## P5-1: mastery gates (this PR)
**Built**
- **Per outcome, from the learner's own work** (`GET /learn/enrolments/{e}/mastery`), never stored, so never out
  of date:
  - **Knowledge** (QCTO KM topics, or outcomes taught by lessons): mastered with 80% or more on a **mastery quiz**.
    The quiz is up to 10 questions drawn from the outcome's lessons, question banks included (P3-1). It is offered
    once there are at least 5 questions, has no hints, and is marked on the server. It is kept as a practice run of
    kind "mastery" with its outcome.
  - **Practical** (QCTO PM/WM activities, or outcomes practised in simulators): mastered with **two clean passes**
    (no hint, no coach help) on two different cases of a job or two different jobs. A job with a single case counts
    each clean pass.
- **Summary:** outcomes proven, percentage, and "ready" only when every outcome is proven.
- **"My mastery" page** (from the course overview):
  - a progress ring;
  - every outcome unit by unit, proven or still to prove;
  - the step that proves it: "Mastery quiz" (or "Quiz again (best 70%)") and "Clean passes 1/2", which opens the
    simulator as a real job.
- The quiz runs on the practice-test screen in exam conditions: no hints, 80% to pass. Text in four languages.

**Checks:** a feature test (quiz offered, 67% not enough, 100% masters it; a hinted pass doesn't count, two clean
passes master it; no quiz under 5 questions; own enrolment only) and a web test (page, links, quiz with no hints and
80%).

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Completion counted as ability | Mastery per outcome from the learner's own work | P5-1 |
| Hints and AI help counted | Only clean passes (no hint, no coach help) count | P5-1 |
| One lucky pass | Two different cases or jobs | P5-1 |
| Knowledge checked with a few questions | 80% on a quiz drawn from the question bank | P5-1 |
| No proof shown to the learner | "My mastery" with the next step per outcome | P5-1 |
| Certificate without proof | Ready badge only when every outcome is proven | P5-2 |
| Facilitators can't see what is missing | Class mastery view per outcome | P5-2 |
| Confidence not measured | Confidence meter vs performance, flagged to the facilitator | P5-2 |
