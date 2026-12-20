# OB-6: a simple learning journey (simulators, lessons, quizzes and the code workbench)

Srini asked how easily a learner moves from a lesson to a simulator, then to the real job and the quiz. He said a simulator "opens an independent page" and learners get lost, asked for a rating out of 10, and asked for the whole journey to be made simple for every simulator and the programming workbench.

## Rating before this sprint: 6/10

What already worked:
- The course player (topics that open and close, with ticks).
- A step bar with Previous and Next on each step.
- "Not quite" feedback scrolled into view (#289).
- The plain topic summary (5c-3).
- A code coach that names common mistakes in practice.

What made learners lose their way:
1. **No map once inside a step.** The course outline sits only on the course page. A simulator, lesson or quiz showed "Topic 2 · step 3 of 9", but there was no way to see or jump to the rest without going back.
2. **A run hid where you are.** Starting a simulator opens it full screen, showing only the title and "Practice". It didn't say which topic or step this was, what this mode means, or what the goal is.
3. **Jargon on the simulator page.** The three cards said "Guided", "Practice" and "Real job", with no order and nothing marking which to do next.
4. **Opened from a list, Next disappeared.** Next only showed when the simulator was opened from the course outline (`?step=`). From the simulator list, a lesson's "Try it" link or Home, there was no Next.
5. **The wrap-up didn't lead anywhere.** After a pass, "Try again" was the big button and Next sat underneath. After a fail, there was no suggestion to watch how it's done.

## What market leaders do

| Product | Strength | Weak spots for our learners |
|---|---|---|
| Coursera and Udemy course players | The outline is always one click away; "Next item" at the end of each item | Built for videos; no hands-on practice modes; the outline is hard to use on small phones |
| Duolingo | One path and one big "Continue" button; the wrap-up always leads on | No branching for practice or real-job modes; not about workplace tasks |
| Labster (virtual labs) | Clear goal at the start of each simulation | Heavy 3D on cheap phones; the simulation runs as its own app, apart from the course |
| Codecademy | Goal panel beside the code; friendly error hints | English only; errors become technical once the hints run out |

## What we built

- **Course contents from anywhere.** Tap the position ("Topic 2 · step 3 of 5") on any lesson, simulator or quiz and the whole course opens in a drawer:
  - each topic with its steps, what each step is, and ticks for done ones
  - "you are here" marked on the current step
  - tap any step to go there
- **Goal bar on every run.** At the top of each simulator run (full screen):
  - the topic and step
  - the mode in plain words (for example, "Try it yourself: hints are on and mistakes are fine. Pass it to open the real job.")
  - **Your goal:** the job in one sentence
  - the source in the learner's own workbook, if any
- **A simulator page in plain words.**
  - "Do these in order: watch how it's done, try it with hints, then do the real job."
  - The cards are numbered 1, 2 and 3, each with what it means.
  - A **Do this next** ribbon and the main button go on the right card.
  - The real job is locked until practice is passed (the same rule as the course outline), with the reason shown.
- **Next works however you arrive.** A simulator opened from a list, a lesson or Home still finds its step in the course, so the step bar and Next appear.
- **One clear way on after a run.**
  - Passed: a big **Next: …** button first, with "Try again" second.
  - Not passed: **Try again** first, then **Watch how it's done**, plus a short line saying to look at the marked steps.
- **Every simulator and the code workbench.** All of this lives in the shared simulator page and step bar, so it covers every scenario type: 3D bench, desks, chat and call, network, Windows, safety, shift, and the Python, JavaScript and C++ workbench. The workbench keeps its plain-language coach for mistakes in practice.
- **Phone first.** The goal bar stacks on small screens, and the contents drawer fills the screen on a phone.

## Rating after this sprint: 8/10

What would make it 9 or 10 (proposed):
- A "Continue" button that remembers the exact place inside a lesson.
- Voice-over of the goal bar in isiZulu, isiXhosa and Afrikaans.
- An end-of-topic summary screen that celebrates the topic and shows what comes next.

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| Lost inside a step; the outline is only on the course page | Course contents drawer from every step | This sprint |
| A run hides the course and the goal | Goal bar: topic and step, the mode in plain words, the goal | This sprint |
| Jargon mode names with no order | Numbered cards, plain meanings, "Do this next" | This sprint |
| No Next when a simulator is opened from a list or lesson | The step is found by the simulator and mode | This sprint |
| The wrap-up leads to "again", not forward | Next first when passed; try again or watch how when not | This sprint |
| Workbench errors | The plain-language coach in practice (already built) | Done earlier |
| Remember the place inside a lesson | Save the last block read; Continue opens there | Proposed |
| Narrated goal bar in home languages | Voice for the goal and the mode meaning | Proposed |
| Topic finished screen | A summary of the topic and the next one | Proposed |

## Files

- New: `web/src/components/course/ContentsDrawer.tsx`, `web/src/test/learningJourney.test.tsx`.
- Changed:
  - `web/src/components/course/StepNav.tsx`: the position opens the contents drawer.
  - `web/src/lib/steps.ts`: `useTopicTitles`, `stepFor`, `STEP_MEANS`.
  - `web/src/pages/learn/Simulator.tsx`: goal bar, numbered cards, the step found when there is no `?step=`, the wrap-up.
- Locales: `ob6.*` keys in all four languages, in the account part (loaded with the learner part; web only).
