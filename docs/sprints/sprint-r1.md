# Sprint R1 spec and report: "Real workshop" 3D benches

## Why
After the demo on 10 Dec 2026, Muzi said the 3D looked like boxes. Srini added that learners can't see a real phone, battery, screw, board or RAM, or how a multimeter shows voltage, so they learn nothing from looking at a box. He also said data size shouldn't be a worry: it should look like a real simulator.

## What market leaders do
| Leader | What they do | Weakness for us |
|---|---|---|
| Labster, Transfr, Immerse | Photo-real VR labs built by their own studios | Months per scenario; VR headsets; little or nothing for phone and PC repair; can't be edited by a training provider |
| iFixit (guides) | Real photos of every teardown step | Read-only; no practice, no mistakes, no score |
| Simulations Plus, CompTIA labs | PC hardware labs (drag the RAM in) | Flat 2D or menus; nothing about measuring with a multimeter |
| PhET (Colorado) | Live, accurate circuit meters | Abstract circuits, not real devices |

## What we build (R1)
1. **Engine (no download):**
   - Pictures drawn in code onto parts:
     - phone and PC boards with chips, shields, connectors and gold test pads;
     - battery labels, including swollen ones;
     - Phillips screw heads;
     - RAM with chips, gold contacts and a scorched chip;
     - SSD labels;
     - monitors with the desktop, a BIOS memory error, a blue screen and "plugged in, not charging";
     - a keyboard;
     - an ESD mat;
     - PSU and charger labels;
     - a screw mat.
   - Rounded shapes and a domed swollen battery.
   - Screws that turn out as they lift.
   - Probe leads that follow the probes.
2. **Multimeter (shared by all benches):**
   - a knob that turns to OFF, V~, V⎓, Ω or continuity;
   - red and black probes on leads;
   - a live LCD reading set by the job (for example 4.46 V on an overcharged cell, 19.48 V on a good charger).
3. **Phone bench rebuilt:**
   - a close camera;
   - a real board, battery with its pads, Phillips screws and screwdriver;
   - the new battery;
   - the multimeter;
   - a suction cup that sits on the screen.
4. **PC bench:**
   - a real motherboard;
   - memory slots with latches that open;
   - the faulty stick with a scorched chip;
   - BIOS error and desktop on the monitor;
   - PSU label and case vents;
   - a closer camera.
5. **Laptop bench:**
   - keyboard;
   - a screen with real messages;
   - the bottom cover with Phillips screws;
   - board, RAM and SSD pictures;
   - a battery pack that swells and is replaced;
   - a charger plug to measure;
   - the multimeter.
6. **Three showcase jobs**, family "Real 3D repairs":
   - **CPR-S26 The phone with a lifting back:** measure, open, unscrew, replace the battery.
   - **TS-S26 Three beeps and no picture:** read the error, open the case, release the latches, inspect the stick and replace it.
   - **TS-S27 Plugged in, not charging:** measure the charger, open the laptop and replace the swollen pack.

Because every job on a bench uses that bench's scene, all 25 Cellphone Repair jobs and the Technical Support PC and laptop jobs get the new look at once. Object ids are unchanged.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| "Boxes" that teach nothing: real-looking boards, batteries, screws, RAM and labels | **Done (R1)** |
| Measuring with a multimeter: knob, probes and live reading | **Done (R1)** |
| Screws that unscrew, latches that open, a swollen battery you can see | **Done (R1)** |
| Showcase jobs that use them, one per bench | **Done (R1)** |
| Photo-real hero models (phone teardown, motherboard, laptop internals): bought with licences and loaded in Detailed, with the licence recorded in models-src/manifest.json | Proposed R2 (Srini to buy; shopping list below) |
| Turn the knob step by step and watch the reading change (continuity beep, wrong-range warning) | Proposed R2 |
| Rework the older jobs on each bench to use the screwdriver, probes and latches step by step | Proposed R2 (bench by bench, after Muzi's feedback) |
| The same realism for the other benches (server room, drone, robot cell) | Proposed R3 |

## Shopping list for R2 (optional, photo-real hero parts)
Buy royalty-free models with a commercial licence. Each should be glTF or FBX, use PBR textures, have under 60k triangles and come with separate parts:
1. A smartphone teardown: frame, screen, battery, board, shield and screws.
2. A desktop motherboard with DIMM slots, plus a DDR4 RAM stick.
3. A laptop with a removable bottom cover, battery, fan and M.2 SSD.
4. A digital multimeter with probes.
5. Tools: a precision screwdriver, suction cup and spudger.

## Report
- **Shipped:** everything in "What we build". The app's 3D view budget went from 160 KB to 200 KB gzip, as Srini asked to put realism over data size. The web shell is unchanged at 168.4 KB.
- **Checks:**
  - web: 216 tests, typecheck, lint and build;
  - API: PHPStan, Pint and the full test suite;
  - the content wave proves all 53 jobs complete with full marks.
- **Not reviewed:** the showcase jobs are written by MCS and published for the pilot. A subject expert signs them off in HQ Studio.
