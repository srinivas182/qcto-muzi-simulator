# Sprint 11 report: desk apps for batch 2

Systems Development learners now **write real code until real tests pass**. Drone learners **plan a legal flight on a map** before they touch the drone.

Both are new blocks in the desk kit. Any simulator can use them from its data. They score through the same reducer, so stars, XP, the replay, the strengths map and the reports work unchanged.

## What was built

| # | What | Where |
|---|---|---|
| 11.1 | **Code editor block:**<ul><li>line numbers, auto-indent, Tab, bracket wrapping, and a symbol key bar for phones;</li><li>the learner's JavaScript runs in a **sandboxed Web Worker**: no page, no network, a 2-second limit that catches endless loops;</li><li>each test turns green or red with "expected X, got Y", plus console output and syntax errors;</li><li>**Run tests** is free. **Submit** is scored and also runs **hidden edge-case tests**;</li><li>only `pass` or `fail:k/n` leaves the device, never the code</li></ul> | `web/src/sim/desk/code.ts`, `blocks.tsx` |
| 11.2 | **Flight planner block:**<ul><li>site map with the pilot's 500 m line-of-sight ring, the airfield no-fly zone, a school with its 50 m buffer shaded, roof targets and the wind;</li><li>tap to add waypoints, drag to move them, set the height per point;</li><li>a **live checklist**: every roof photographed, out of the no-fly zone, 50 m from people, within 500 m, 120 m or lower, lands with 25% battery or more;</li><li>a battery bar (distance, wind and climbs);</li><li>**Submit flight plan** is scored (`ok` or the first broken rule)</li></ul> | `web/src/sim/desk/flight.ts`, `blocks.tsx` |
| 11.3 | **SD-S04 "Write the VAT calculator, test-first"**: 4 visible tests and 3 hidden. **DRN-S03 "Plan a roof inspection near an airfield"**: plan, then pre-flight checks and take-off. Two new desk scenes (`code-desk`, `flight-desk`), the blocks' words in 4 languages, and the app's offline desk view | `DeskScenarios.php`, `DroneScenarios.php`, `scenes.ts`, `scenes/index.ts` |
| 11.4 | **Browser journey:** write the code until every test passes, then plan a legal route around the school and submit | `e2e/journey.spec.ts` |

## Checks
- **API:** 350 tests, plus the scene and demo-simulator checks. Every new step is scored to a real outcome, and an expert run scores 100.
- **Web:** 204 tests, including the test runner, the hidden tests that catch hard-coding, syntax errors, and each flight rule.
- **Mobile:** 62 tests.
- **Sizes:**
  - first load is 164.1 KB of 170;
  - the app's desk view is 88.2 KB of 100;
  - the app's JavaScript bundle is 3.46 MB of 3.5.
- **Browser:** 6 of 6 journeys pass.

## Gaps we fill and best recommendations

| Gap against Codecademy, HackerRank, DroneDeploy, RealFlight | What we did | Status |
|---|---|---|
| Coding exercises aren't workplace stories | Story card → tests → code → pull request, scored to SD outcomes | Done |
| Learners can't code on a phone | Symbol key bar, auto-indent, a light editor (no IDE download) | Done |
| Hard-coding to beat the tests | Hidden edge-case tests on Submit | Done |
| Unsafe code | Sandboxed worker, time limit, no network; code never leaves the device | Done |
| Planners need a real drone and don't explain the law | Plan on any phone, offline; each broken rule is named in plain words and shown on the map | Done |
| Not game-like | Tests light up one by one; the route turns green when every rule is met; stars and XP as usual | Done |
| Python, C# or Java | Python in the browser (Pyodide) is about 10 MB | Proposed: an option per provider, later |
| Stick-and-throttle practice | 3D hover practice with on-screen sticks | Proposed for after the pilot |
| Conditions change mid-flight | A variant where the wind rises and the learner must re-plan | Proposed for W6 |
| The code a learner wrote, for the assessor | Optional "attach my code" to the portfolio, with consent | Later |

## Honest limits
- JavaScript only. The task teaches test-first habits that carry over to any language.
- The drone rules follow SACAA Part 101 as commonly taught. **A subject expert must confirm them.**
- The battery model is for teaching only.
- On choose steps the desk is hidden, as with other desk simulators. The learner sees "all tests pass" on the screen before moving on.
