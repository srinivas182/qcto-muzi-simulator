# Sprint C6e: the final practical assessment (13 Dec 2026)

Part of the Technical Support close-out (`programme-technical-support.md` C6, item 3: "Final practical assessment drawn from the five families"). Srini, 13 Dec 2026: "Anything pending let's complete all sprints".

## What market leaders do

- **TestOut and CompTIA CertMaster:** a final performance-based exam made of fixed labs, auto-scored.
- **Cisco Packet Tracer assessments:** a final network-build activity, scored against an answer network.
- **Moodle, Totara (QCTO providers):** an uploaded portfolio of evidence and a PDF observation checklist, marked by hand.

## Their weaknesses for our learners and providers

- Fixed labs are the same for everyone, so answers circulate.
- Auto-scored labs are not a QCTO assessor's decision, and do not record feedback per step.
- Portfolio and checklist marking lives in files, with no link to the outcomes and no moderation trail.

## What we built

- **"Build final practical"** on the programme's Assessment tab, plus a new Launch step, "Final practical in the assessment plan". It adds:
  - **One practical simulator task per skill family.** It uses the toughest live real job in the family: tough, then medium, then easy, then the later job. The task is linked to that simulator's curriculum outcomes. Learners meet different variants of the job.
    - The assessor judges the learner's real-job run in the existing decisions screen: competent or not yet, feedback linked to the step, rounds and moderation.
    - A family that already has a practical simulator task (for example TS-P01 and TS-P02) is skipped.
  - **One workplace observation, "Final practical: workplace observation".** It has 8 to 12 observable items drafted by the AI from the curriculum outcomes, plus the outcome codes they evidence (unknown codes are dropped). Only programme content is sent to the AI.
- In a **pilot** programme the tasks are published at once, and nothing is marked as reviewed. Otherwise they stay drafts for HQ and the experts.
- **Running it again adds only what is missing.** Everything is audited (`assessment_tasks.final_practical`).
- API: `POST /api/v1/platform/programmes/{code}/final-practical`, which needs content.author and is limited to 5 a minute.

## Gaps we fill and best recommendations

| Gap against the leaders | Recommendation | When |
|---|---|---|
| Same lab for everyone | Toughest job per family, with per-learner variants | This sprint |
| Auto-score instead of an assessor | Assessor decision on the run, with step-linked feedback and moderation | This sprint (existing workspace) |
| Checklists in PDFs | AI-drafted observation checklist inside the plan, linked to outcomes | This sprint |
| Manual set-up of the final | One click, and part of Launch | This sprint |
| Fair rotation across learners | Let a family task accept any tough job in the family (pool), not one fixed job | Proposed for later |
| Integrated final scenario | One long multi-family job (for example a day on the service desk) | Proposed for later |

## Checks

- API: `FinalPracticalTest`, plus `ProgrammeLaunchTest` with the new step. Full suite: 394 passed.
- Web: the Assessment tab button and the Launch step. Full suite: 256 passed. First load 167.3 KB.
