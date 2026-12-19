# Hotfix — topped-up quizzes go live (19 Dec 2026)

## Problem
After #254 the build wrote the extra quiz questions into the draft of a lesson that is already live. Pilot go-live
publishes only items that are not live yet; edits to a live lesson stay edits. So Technical Support's build finished
("19 of 19") but 12 topics still showed a red Quiz square and 21/33 topics ready.

## Fix
- `ProgrammeBuild::quiz()` puts the lesson live straight after the top-up when the programme is live for testing
  (pilot). Otherwise the questions wait for an expert's review, like any other change to a live lesson.
- Questions already written into a lesson's draft are reused: the build publishes them with no new AI call.
- The board shows `waiting` (written, not live) per short quiz, and the estimate charges nothing for those topics.

## Gaps we fill and best recommendations
| Recommendation | Status |
|---|---|
| A rebuild never pays twice for the same questions | this hotfix |
| Top up scenario pools to 6 per topic from the build | proposed (next) |
| Top up each topic's assessment bank to 30 questions from the build | proposed (next) |

Tests: ProgrammeBuildTest `a short topic quiz is topped up from the build` (pilot off: waiting at no cost; pilot on:
published with no AI call; 0 quizzes missing).
