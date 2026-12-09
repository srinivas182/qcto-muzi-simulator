# Sprint CW3 report: shipped as specified below

## Why
Srini (9 Dec 2026): "Continue with Cellphone Repair; once done we'll show it to Muzi, and based on his feedback modify it or replicate it to the other programmes." Cellphone Repair is the flagship programme for Muzhi Academy's demo.

## What we build
**17 new simulators (CPR-S09 to CPR-S25), giving 25 in five skill families of five.** Each family has easy, medium and tough jobs, so the W9 rotation always gives a learner three different jobs:

| Family | Jobs |
|---|---|
| Customer intake and handover | Booking in a cracked phone; Handing back; Closing the shop on Friday; "I need it back in an hour"; Five phones from a taxi company |
| Diagnostics | A phone that won't charge (2 causes); Lines across the screen (2 causes: connector or panel); Nobody can hear me on calls; Only charges at an angle (2 causes: lint or worn port); Battery dies by lunchtime |
| Module repairs | Replacing a cracked screen; A swollen battery; A new battery for a tired phone; The new screen that flickers (test before glue, return the part); Putting a phone back together (screws, seal) |
| Board and liquid damage | A phone that fell in the bath; Green crust on the charging port; A loose pin (supervised soldering); Dead after a fall (meter and board diagram); Dropped in the sea |
| Software and ownership | "Can you unlock it?"; Stuck on the logo (safe fixes first, consent before a wipe); "I forgot my screen lock"; Buying a second-hand phone (2 outcomes: clean or blacklisted IMEI); Phone full: back up before the update |

- 13 jobs are on the 3D phone bench and 12 are counter conversations.
- Earlier jobs move into the new families only where HQ hasn't set a family itself.
- A new test plays the right move for every step of all 50 Technical Support and Cellphone Repair simulators, for every cause, and checks each finishes with full marks. That catches any step that can't be completed.

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| Cellphone Repair families too small for the rotation | 25 jobs, five families of five | **CW3** |
| A broken job slipping into content | Every job proven completable, in every cause, by a test | **CW3** |
| Muzi's feedback on the format | Show it to him, then adjust the format before replicating it | Next (Srini with Muzi) |
| The other 11 programmes | Replicate once the format is approved | After Muzi's feedback |
| Questions for the new jobs | The existing CPR banks cover every outcome; more scenario-based questions can follow | Later |

## Checks
- The content test passes: 25 + 25 simulators, five families of five each, and all 50 jobs completable in every cause. PHPStan and Pint are clean.
- e2e: 9 journeys pass.
