# Sprint W5 report: talk, AR and rush hour

Learners can now **say** their reply to the customer, **put the workbench on their own table** with an AR phone, and play **rush hour**: three jobs on one clock with combos.

## What was built

| # | What | Where |
|---|---|---|
| W5.1 | **Say your reply:**<ul><li>a microphone on every conversation step;</li><li>the words are matched to the closest reply (`matchSpoken`: shared meaningful words, filler words ignored in English, Afrikaans, isiZulu and isiXhosa, tolerant of word endings);</li><li>a confident match counts as choosing that reply. Otherwise: "I heard … Say it again, or tap a reply";</li><li>with AI roleplay on, the microphone fills the free-text reply;</li><li>a one-time note explains that the browser's speech service turns the voice into text and that we keep only the words;</li><li>a blocked microphone is explained;</li><li>the button is hidden where the browser has no speech service</li></ul> | `packages/core/src/spoken.ts`, `web/src/lib/dictation.ts`, `components/sim/SpeakReply.tsx` |
| W5.2 | **AR bench:**<ul><li>"See it on your table" appears on 3D simulators on phones that support WebXR AR (Chrome on ARCore Android);</li><li>a ring finds the table, a tap places the bench at table size, and later taps act on the part under the finger with the same scoring;</li><li>a DOM overlay keeps the step and an Exit button on screen;</li><li>leaving AR restores the normal view, with progress kept;</li><li>loaded only when used (about 2.5 KB)</li></ul> | `web/src/sim/ar.ts`, `sim/view.ts`, `components/sim/Scene3D.tsx` |
| W5.3 | **Rush hour:**<ul><li>a card on the programme page;</li><li>the 3 shortest simulators in job mode on **one shared clock** (60% of their minutes);</li><li>a **combo** that grows with each job at 70% or more and resets on a miss;</li><li>spare seconds are added when every job is finished;</li><li>a summary with stars, confetti and **"Personal best!"**;</li><li>every job is saved as a normal attempt, so it counts for XP and the reports</li></ul> | `web/src/lib/rush.ts`, `pages/learn/Rush.tsx` |

## Checks
- **Web:** 209 tests, including:
  - spoken-reply matching;
  - the microphone flow with a fake speech service;
  - the AR support check;
  - the rush rules;
  - a full rush-hour run.
- **Mobile:** 62 tests. The app's JavaScript bundle is 3.47 MB of 3.5. The words only the web uses are stripped from the app.
- **Sizes:**
  - first load is 164.2 KB of 170;
  - the app's 3D view is 148.1 KB of 160;
  - the learner language part is 13.4 KB of 15.

## Gaps we fill and best recommendations

| Gap against Second Nature, Duolingo, IKEA Place, VR trainers, game rush modes | What we did | Status |
|---|---|---|
| Speaking practice costs money and is English-only | Free browser speech in the learner's language | Done |
| Tapping a reply is easier than saying it | Say it in your own words; it must carry the meaning of the right reply | Done |
| AR is look-only, VR needs a headset | Do the real task on your own table with your own phone | Done (needs an ARCore phone check) |
| Practice lacks pressure | Rush hour with one clock, combos and personal bests | Done |
| Speaking in the Android app | A native speech module | W6 (needs app bundle room: 3.47 of 3.5 MB) |
| Rush-hour class league | Best scores per class on the server | W6 |
| AR on iPhone | WebXR is not in Safari; would need a native AR view | Later (iPhone is last) |
| Feedback on how something was said | AI feedback on tone and clarity | Later (cost and privacy review) |

## Honest limits
- Speech-to-text uses the browser's service (Google on Chrome and Android, Apple on Safari). The sound goes to that service; we never receive it. isiXhosa listens as South African English until speech services support it.
- AR needs an ARCore-certified phone with Chrome. Many budget phones are not, so AR is a bonus. **It has not been tried on a real phone yet.**
- The rush-hour best is kept on the device until the class league comes in W6.
