# Plan: module packs and "100% confident" learners (14 Dec 2026)

Srini (14 Dec 2026), with the six zipped programme packs: "after attending each programme, the learner should be
100% confident on the programme: exposure and assessment, with 100% confidence."

## What Muzi sent
Each pack holds the curriculum, the programme document, and for **every module** a Learner Guide, Learner Workbook,
Facilitator Guide, Summative Assessment and its Memo, plus the practical modules (PM) with their practical skills (PS),
practical activities (PA) and assessment criteria (IAC). About 850,000 words in all.

| Programme | Knowledge modules | Practical modules | Practical skills | Practical activities | Words |
|---|---|---|---|---|---|
| C++ Programmer (SP-230374) | KM-01–04 | PM-02–05 (**PM-01 missing**) | 23 | 82 | 196k |
| JavaScript Programmer (SP-220373) | KM-01–03 | PM-01–04 | 26 | 63 | 172k |
| Python Programmer (SP-230375) | KM-01–05 | PM-01–06 | 32 | 73 | 174k |
| Cybersecurity Defender (SP-220330) | KM-01–04 | PM-01–03 | — | 36 | 95k |
| Technopreneur (SP-220328) | KM-01, 03, 04, 05, 12 | PM-01–04 (PM-02 is an old .doc) | 11 | 47 | 170k |
| Spatial Intelligence Data Scientist (SP-210604) | KM-01–02 | PM-01–02 | 5 | 16 | 39k |

Files ending "-ThwalaM-LenovoT440p-Office" are exact duplicates (checked all 78) and are ignored.
The summative assessments are thin (one open question per topic), so our assessment must go much further.
The curricula also require Git and GitHub teamwork (Python ELO 3), so the workbench needs a Git simulator.

## Change to the order: add P1b "Module pack import" before P2
**Why:** the current import reads only the curriculum PDF with AI and keeps at most 25 outcomes per module. These
packs use regular QCTO codes (KM → KT → IAC, PM → PS → PA → IAC), so they can be read exactly, without AI, and the
learner guides become the source for every lesson, video script, quiz and simulator.

- HQ uploads the pack's .zip on the programme ("Import module pack").
- A parser reads every module, topic (KT), practical skill (PS), practical activity (PA) and assessment criterion (IAC)
  word for word, with credits and weightings. Duplicates are skipped; missing modules are listed (C++ PM-01).
- Each module's Learner Guide, Workbook, Facilitator Guide, Assessment and Memo are stored as **source material**,
  private to HQ, never shown to academies as files.
- The coverage map then tracks every KT, PA and IAC, not just module titles.
- Launch will not use AI to invent outcomes for these programmes; it drafts from the guides.
- **Until P1b ships, please don't import these programmes in HQ:** the current import would launch them with short
  presenter videos (HeyGen cost) built from the curriculum alone.

## "100% confident" by design
We cannot promise a feeling, but we can make sure no learner finishes without proof, and show the learner the proof.

**Exposure: every outcome is taught, shown and practised**
- Every knowledge topic (KT) has a classroom lesson (P3): explanation, demo, common mistakes, tips, recap.
- Every practical activity (PA) has at least one simulator job; programming PAs are coding jobs (P2):
  build it, find and fix the bug, read and predict.
- The workbook exercises become practice drills, with model answers from the memos.
- HQ cannot launch a programme until the coverage map shows 100% of KTs and PAs covered.

**Assessment: mastery, not a single test**
- **Mastery gate per PA:** passed unguided, without hints, on two different variants of the job.
- **Mastery gate per KT:** at least 80% on a quiz drawn from a large question bank (built from the guide, the workbook
  and the memo), retried until met, with spaced review a few days later.
- **Readiness check before the summative:** a timed mock with the same structure as the real summative assessment
  plus a capstone practical (for programmers, a small project with hidden tests and a code review).
- **Confidence meter:** after each topic the learner rates their confidence; we compare it with what they actually
  did and flag "confident but not yet able" or "able but unsure" to the facilitator.
- **Ready badge** only when every gate is met; facilitators see exactly which topic or activity is missing.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | When |
|---|---|---|
| Leaders' certificates show completion, not ability | Mastery gates per PA and KT; Ready badge only on proof | After P2/P3 |
| No link between course and the QCTO assessment | Every job, lesson and question tagged to KT/PA/IAC; 100% coverage before launch | P1b |
| Thin official summatives | Large question banks from guides and memos; mock summative | P3 |
| Confidence not measured | Confidence meter compared with performance | After P3 |
| Teamwork with Git not practised | Git and GitHub simulator (branches, commits, pull requests, merge conflicts) | P2 |
| Missing module material | Import lists gaps (C++ PM-01) for Muzi to send | P1b |

## Fresh practice, made by AI and checked by our engine (Srini, 14 Dec 2026)
Rule: the AI writes the scenario; our engine proves it correct before any learner sees it.
- Coding: new task or planted bug in the same skill; the sandbox runs the reference solution against every check
  (and the planted bug must fail them) or the scenario is discarded.
- Cybersecurity: logs generated by our engine (a real attack trail plus noise); AI writes the story and the alert.
- Technopreneur: new township business cases with engine-computed numbers; AI customers with new personalities.
- Spatial: engine-generated datasets with a new municipal question.
- Adaptive: targets the learner's own mistake tags; harder after success; spaced review of mastered skills.
- Practice may be AI-fresh; **assessed attempts use expert-reviewed jobs**. Validated scenarios join a shared pool
  (cost, and experts can review the popular ones). Only skill codes and mistake tags go to the AI, never names.

## Order (about 22 sprints)
P1 pause (done) → P1b module pack import (done) → P2a JavaScript workbench with the checking engine → P2b Python,
notebook, Git → P2c C++ sandbox → **P2d AI fresh practice (all three languages, adaptive)** → P3 classroom lessons →
P4 content per programme (with fresh practice for Cybersecurity, Technopreneur, Spatial) → P5 mastery gates and Ready
badge → Systems Support (if confirmed) → launch.
