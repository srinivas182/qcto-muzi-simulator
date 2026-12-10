# Sprint B1 spec and report: build a programme in one go

## Why
On 10 Dec 2026 Srini set the priority: Technical Support, Systems Support and Cybersecurity. For each, every lesson needs an avatar video, a practical simulator and an assessment that tests the possible scenarios. It should be very easy: import the curriculum and generate everything in one go, instead of working through many menus, then ship it all together for review and publishing.

## What market leaders do
- **Docebo, TalentLMS and 360Learning:** AI course generators make slides and quizzes from a document, one course at a time. They have no QCTO structure and no simulators.
- **Labster and Transfr:** studio-made simulations; customers can't generate their own.

Their weakness for us is that no one goes from a QCTO curriculum to lesson, simulator and assessment for each outcome, with expert review built in.

## What we build
1. **Import the curriculum:**
   - Upload a PDF, Word or text file. The AI reads the modules, outcomes (in the curriculum's own words, plus plain English), evidence and qualification details, and lists anything unclear.
   - HQ checks the preview, then saves it as the programme's next version. A platform admin can approve and publish it at once; others send it for review.
   - Outcome codes follow the programme prefix, so existing content carries over by outcome.
2. **Generate everything:**
   - One button queues every missing item, for every outcome: a simulator, then the lesson (so it ends with a "Try it" link), then the assessment.
   - Lessons get the avatar presenter video when the HeyGen key is set.
   - It runs in the background, one item at a time, with live progress. A failed item is recorded and skipped.
   - Each simulator is a hands-on 3D job linked to its outcome; each assessment has six scenario questions.
3. **Review and publish on one page:**
   - The table shows every outcome with its lesson, simulator and assessment: missing, queued, AI draft, reviewed or live. Each cell opens its studio.
   - "Publish reviewed" publishes everything an expert has signed off. Nothing reaches learners without an expert's review.
4. **Navigation:** "Build a programme" in the HQ Content menu.
5. **Shell size:** English HQ studio text now loads with HQ screens instead of in the app shell, taking the first load from 169.4 KB to 162.4 KB.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Curriculum to structure without retyping | **Done (B1)** |
| Lesson, simulator and assessment for every outcome, in one click | **Done (B1)** |
| One page to review and publish everything | **Done (B1)** |
| Bulk expert review (open the next unreviewed item straight after ticking one) | Proposed B2 |
| New programmes created from a curriculum, not only the 13 in the catalogue | Proposed B2 |
| Avatar videos for existing lessons in bulk | Proposed B2 |

## Report
- **Shipped:** everything above.
- **Tests:**
  - `ProgrammeBuildTest`: import, preview and publish with the outcome codes; queueing in order, one build at a time; each item drafted as an AI draft and never marked reviewed; publish leaves unreviewed items as drafts.
  - Web: 216 tests.
  - PHPStan and Pint: clean.
