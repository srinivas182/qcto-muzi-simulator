# Sprint L1–L2: learner home and course player (13 Dec 2026)

Srini, 13 Dec 2026: "this screen is not user friendly … no group expand or collapse … it doesn't show what program it is … if enrolled for multiple how it is … each role dashboard should be best user experience like leaders". He approved the previews (course player for laptop and phone, and the learner home): "yes, continue to build and complete".

## What leaders do

- **Coursera, LinkedIn Learning:**
  - Home: one "Continue learning" hero and a row of course cards with progress.
  - Course page: the syllabus on the left with modules that expand and collapse, and the item on the right.
- **Docebo, TalentLMS:**
  - Home: assigned courses as cards, plus deadlines and "Up next".
  - Player: a table of contents with completion ticks.
- **Duolingo:** a streak, a daily goal and one obvious next step.

## Their weaknesses for our learners

- They are made for courses, not QCTO programmes. There are no modules with credits, no practice tests per module, and nothing about simulators or assessments.
- The players hide the programme context, so you can't tell which programme, campus or version you are in.
- Some are heavy on phones and data.

## What we built

### Learner home (`/learn`)

- The date, a greeting, and a small QCTO details reminder.
- A **Continue** hero for the programme the learner is busiest with. It shows the programme, the module, the next lesson or simulator, Start or Continue, Open course, and a progress ring. When the programme has not started yet, the hero shows Start learning instead.
- **My programmes:** one compact card per programme, with code, title, class, version, campus, facilitator, days left, progress and the next item. Two programmes sit side by side.
- **Up next** in the programme: the next four items in path order.
- **This week:** streak, weekly goal, stars, flashcards due, and the assessments still open.
- The "Class now" banner and joining a class by code stay.

### Course player (`/learn/enrolments/{id}`, with lessons at `…/lessons/{lessonId}`)

- **Left side:**
  - the programme (code, version, campus), its progress and credits;
  - filters: All, Lessons, Simulators, To do;
  - Expand all and Collapse all;
  - every module shown with its counts (lessons, simulators, practice test, credits). Modules expand and collapse, and each item has a done, started or not-started mark.
  - The module holding the open lesson, or the next item, opens by itself.
  - Empty modules say "Coming soon".
  - Recap checkpoints sit between the modules.
- **Right side:** the open lesson loads in place, with the presenter video, checks and the finish bar under the lesson. Simulators open full screen as before.
- **Nothing open yet:** an Up next card and the rest of the programme (simulators, daily review, assessments, report, Rush hour, attendance, checklist, badges).
- **On a phone:** the lesson comes first, with the module's contents below it.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| No programme context in players | Programme, version and campus at the top of the contents | This sprint |
| Long flat lists | Modules that expand and collapse, filters, To do | This sprint |
| Several programmes unclear | Programme cards side by side; the hero follows the busiest one | This sprint |
| Assessments hidden | Open assessments in This week | This sprint |
| Empty modules look broken | "Coming soon" | This sprint |
| Simulators inside the player | Play simulators in the right pane on wide screens | Proposed for later |
| Notes per lesson | A Notes tab beside the lesson | Proposed for later |
| The phone app | The same home and contents in the Expo app | Proposed for later |

## Checks

- Web tests: learner home, the course player (contents, filters, collapse, overview), Simulate, Courses and the recap card.
- Full web suite: 257 passed.
- First load 168.0 KB; learner language part 12.5 KB or less.
