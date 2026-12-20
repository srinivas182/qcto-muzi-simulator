# Learner workbench layout fixes (20 Dec 2026)

Found while making learner-side previews of the guided Python and JavaScript workbench for Srini.

## What was wrong
- On a learner's desktop the workbench sat in a narrow 768 px column: the job, the code and the checks were stacked,
  long code lines were cut off, and "Stop" wrapped onto its own line after a run.
- "Python runs on your device…" was squeezed to one word per line beside its buttons.
- On a phone the learner bar (academy name, bell, search, language, theme, avatar) was wider than the screen, so every
  learner page scrolled sideways by about 40 px. The workbench's Run / Submit bar sat behind the bottom menu, and
  "New data" was cut off.

## What changed
- A coding workbench gets a wide page (`max-w-6xl`): the job, the code and the checks side by side.
- The Python download notice wraps under its text when space is short.
- The learner bar lets the academy name shorten first, so it always fits the screen.
- The workbench's action bar floats above the bottom menu on phones (`--sw-dock`, set by the learner shell; zero inside
  full-screen runs). "New data" shrinks to its icon when space is tight; buttons never break mid-label.

## What market leaders do
Codecademy, freeCodeCamp and Exercism put the instructions, editor and results side by side on desktop and switch to
tabs on phones, with the Run button always in reach.

## Their weaknesses
Their phone layouts are an afterthought (Codecademy asks you to use a computer for most projects).

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
| --- | --- | --- |
| Narrow column on desktop | Wide three-column workbench | This change |
| Sideways scroll on phones | Learner bar fits any phone | This change |
| Run hidden behind the bottom menu | Action bar above the menu | This change |
| Guided coding is "practice with hints", not a walk-through | A "Show me" step for guided coding jobs: the solution typed out line by line with a short reason for each, then the learner does it | Proposed |
| Hints sit on the Job tab on phones | Show the newest hint as a small card above the code on phones | Proposed |

## Checks
Web lint, types, 508 tests, build and size budget (first load 161.5 KB).
