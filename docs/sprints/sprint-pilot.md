# Pilot go-live — content live before the experts' review

Srini, 13 Dec 2026: "Let's auto-approve all simulators, lessons and quizzes. If anything is there, they will review and
come back; we can rebuild or modify. All existing lessons, simulators and quizzes can go live."

## Leaders, and their weaknesses

- **Coursera and LinkedIn Learning beta courses:**
  - Strengths: they ship before the full review and fix from learner feedback.
  - Weaknesses: the learner cannot tell what is unreviewed, and reviewers lose track of what is left.
- **LMS "publish" buttons (Moodle, Canvas):** publishing is the review. Nothing records that an expert still has to look.

## What we build

- **A pilot switch per programme** (HQ → Programme, platform admins only, audited). When it is turned on:
  - every lesson and simulator of the published version is published;
  - knowledge tests are published **without an expert's sign-off**. A test whose questions are incomplete (a structural
    problem) is held and named;
  - simulators may be offered on the academies' websites before validation (C6a);
  - content loaded later (content waves, on every deploy) goes live the same way.
- **Nothing is ever marked as reviewed on an expert's behalf.**
  - Live tests keep their draft, so they stay in the experts' review queue until one signs off.
  - Simulators keep "awaiting validation".
  - The audit log records `expert_reviewed: false` on each such publication.
- **Turning it off** stops new unreviewed content going live. What is already live stays live.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| A review backlog blocks a pilot | Go live now; experts review afterwards | **This sprint** |
| Publishing hides what is unreviewed | Live tests stay in the review queue; simulators keep "awaiting validation" | **This sprint** |
| Reported problems lost | Experts report from the gallery and comments; HQ fixes and republishes | **This sprint** (existing V1 tools) |
| Learners can't tell a pilot test | A "pilot" tag on results until reviewed | Later |
| No deadline for the review | A weekly digest to HQ of what is still unreviewed | Later |
