# Sprint 11: desk apps for batch 2 (code editor with tests, drone flight planner)

Two programmes need practice that a list of buttons cannot give:
- **Systems Development:** writing real code that passes real tests.
- **Drone Piloting:** planning a legal, safe flight on a map before the drone leaves the ground.

Both become new **desk kit blocks**. Any simulator can use them from its data, and they score through the same reducer as everything else, so stars, XP, the replay and the reports all work unchanged.

## Requirements
1. **Code editor block** (`kind: 'code'`):
   - **The editor:** starter code, line numbers, auto-indent, Tab and Shift+Tab, bracket pairs, monospace, and a phone-friendly bar of symbol keys (`( ) { } ; = < > " ' [ ]`).
   - **Run tests:**
     - The learner's JavaScript runs in a sandboxed Web Worker: no page access, a 2-second time limit and no network.
     - Each test turns green or red, with "expected X, got Y". Console output is shown.
     - Running tests is free.
   - **Submit:** this is the scored move. It sends `pass` when every test passes, otherwise `fail:k/n`. A failing submit counts as a mistake with the message "k of n tests pass".
   - **Hidden tests** (optional) run only on Submit. They stop hard-coding: "your code passed the visible tests but not the hidden edge cases".
   - **Reset to the starter code.**
   - **Safety:**
     - code length is capped at 4 KB;
     - only the pass/fail result goes to the server, never the code (minimal data).
2. **Flight planner block** (`kind: 'flight'`):
   - **The map:** a top-down site map with the pilot's take-off spot and a 500 m line-of-sight ring.
   - **Zones:**
     - an aerodrome no-fly zone;
     - people and roads, which need a 50 m buffer;
     - the inspection targets to photograph.
   - **Weather:** the wind arrow and speed.
   - **Planning:**
     - tap to add waypoints, then drag or remove them;
     - set the height per leg;
     - a "Return home" leg is added automatically.
   - **Live checks**, shown as a checklist that ticks itself:
     - every target visited;
     - never inside a no-fly zone;
     - at least 50 m from people;
     - within 500 m of the pilot;
     - height of 120 m or less;
     - lands with at least 25% battery. Battery use comes from distance, height changes and headwind.
   - **Submit plan:** this is the scored move. It sends `ok` or `fail:<first broken rule>`.
   - **Before take-off:** a "Pre-flight" choose step in the scenario (propellers, battery, compass, NOTAMs) stays a normal step.
3. **New simulators:**
   - **SD-S04 "Write the VAT calculator, test-first".** Read the story, make the tests pass with a function that adds 15% VAT and rounds to cents, handle bad input, then submit.
   - **DPR-S04 "Plan a roof inspection near the airport".** Read the job card, plan the flight (3 roof targets, around a no-fly zone and a school), submit the plan, and choose the right pre-flight checks.

   Both are in the Simulator gallery. They are marked "AI-drafted, waiting for the subject expert" like the others.
4. **Works in the app:** the app's offline desk view (`embed/sim-desk.html`) gets both blocks, within its 100 KB budget.
5. **Languages:** the blocks' own words are in 4 languages; scenario text follows the existing translation flow.

## What market leaders do

| Leader | What they do | Weaknesses for our learners |
|---|---|---|
| **Codecademy, freeCodeCamp, Replit** | In-browser editors with tests | Generic exercises, not workplace stories. English only. Heavy on data. Nothing ties a pass to a QCTO outcome or a provider's report |
| **HackerRank, Codility** | Hidden tests, time limits | Built for hiring tests, not learning. Feedback is a score, not coaching |
| **DroneDeploy, DJI Pilot, Litchi** | Real mission planners | Need a real drone or account. No teaching. They don't explain *why* a plan is illegal |
| **RealFlight, Zephyr and drone simulators** | Flight physics on a PC | Need a gaming PC and a controller. Little on SA rules (SACAA Part 101). No planning or paperwork |
| **Typical SA providers today** | Slides and a printed checklist | Nothing to practise with |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Coding practice is not tied to a real job story | A story card, then code, tests and a pull request in one simulator, scored to SD outcomes | **11.1–11.3** |
| Learners can't code on a phone | A symbol key bar, auto-indent and a light editor; no heavy IDE | **11.1** |
| Hard-coding to pass tests | Hidden edge-case tests on Submit | **11.1** |
| Unsafe code running | Sandboxed worker, 2 s limit, no network, no page access | **11.1** |
| Drone tools assume a drone | Plan on a map on any phone, offline | **11.2** |
| They don't explain why a plan is illegal | A live checklist names each broken rule in plain words, on the map | **11.2** |
| Learning is not game-like | Tests light up one by one, a "5/5" burst on pass; the route turns green when every rule is met; stars, XP and replay as usual | **11.1–11.2** |
| Python for Systems Development | Python in the browser (Pyodide) is about 10 MB, too heavy for cheap phones | Later, as an option per provider |
| Real flight physics practice | Stick-and-throttle hover practice in 3D | Later (after the pilot) |
| Wind changing mid-flight | A "conditions change" variant that needs a re-plan | Later |

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **11.1** | Code block: editor, worker test runner, hidden tests, Submit; core types and scoring; web and embed | Unit tests (runner, time limit, hidden tests) |
| **11.2** | Flight block: map, waypoints, rule checks, battery model, Submit | Unit tests (each rule) |
| **11.3** | SD-S04 and DPR-S04 content (API seeder and gallery), translations, app embed | API, web and mobile tests |
| **11.4** | Browser journey (write code until the tests pass; plan a legal flight); report | e2e passes; report merged |

## Honest limits
- JavaScript only for now. Systems Development curricula often use Python, C# or Java. The task is about test-first habits, which carry over to any language.
- The drone rules follow SACAA Part 101 as commonly taught: 120 m height, visual line of sight (we use 500 m), 50 m from people, and no flying near aerodromes without approval. A subject expert must confirm them before learners rely on them.
- The battery model is simple and is for teaching only.
