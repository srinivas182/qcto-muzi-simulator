# Sprint: Try page — 3D first, works in pilot, phone-friendly desk (14 Dec 2026)

Srini (14 Dec 2026), from phone screenshots of muzhi-academy's Try page:
"On phone, it's not mobile friendly. For tech support let's unlock a couple of 3D simulators for the end user to
see and explore without sign-up. Now only one question-and-answer guided model is present."

## What the leaders do
- **Labster / Transfr / zSpace public demos** lead with their most visual simulation, usually 3D, playable
  without an account. The text-only or quiz-style content is behind sign-up.
- **Duolingo / Brilliant** let a visitor finish one real lesson before asking for anything.
- Their weaknesses: demos are usually one fixed scene chosen by the vendor, desktop-first (several do not run on
  phones at all), and show no path to the rest of the course.

## Root cause found
The public Try API loaded the programme without its `pilot_live` flag. In a pilot programme no job has an expert
review yet, so every "open" job was treated as unreviewed: the catalogue showed all of them as "Enrol to unlock"
and `?sim=` returned 404. Only the featured taster played, which is what Srini saw.

## This sprint
1. **Fix:** the Try API loads `pilot_live`, so pilot programmes' open jobs play and free jobs unlock with sign-up.
   Regression test plays an unreviewed open job through the public API in pilot.
2. **3D first:**
   - Where the academy has not picked a taster, the default is the shortest **3D workbench** job (it was the
     shortest of any kind, which was a desk or Q&A job).
   - `WebsitePreview::prefer3d()`: in every skill family that has a 3D job, a 3D job is the open one; the old open
     job moves to free sign-up when there is room. It runs in Launch's website step and once on deploy for pilot
     programmes (migration). HQ can still change any level by hand.
   - The catalogue lists 3D jobs first within a family, and families whose open job is 3D come first.
   - Each 3D job shows a "3D workbench" badge (en, af, xh, zu).
3. **Phone layout of desk simulators:**
   - The app tabs show the open app's name and icons only for the others below 640 px, so all tabs fit.
   - Ticket and list rows keep number and title on one line and put the requester on its own line below.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | When |
|---|---|---|
| Their demos are one fixed scene | Up to one open job per skill family, 3D preferred, chosen automatically | This sprint |
| Desktop-first demos | Desk simulators fit a 390 px phone; 3D bench already touch-first | This sprint |
| No sign of what is 3D vs screen-based | "3D workbench" badge on each job card | This sprint |
| Visitors can't see the bench before acting | "Explore the bench" already on every 3D job (W10) | Done earlier |
| One short video of each 3D job on the card | Auto-recorded 8-second loop per 3D job as the card's picture | Proposed for later |
| Desk apps still need horizontal room for wide tables (spreadsheets) | Card view for spreadsheet rows under 640 px | Proposed for later |

## Checks
Pint, PHPStan, API tests, web types/tests/lint/build, size budgets, mobile strip test; screenshots at 390 px.
