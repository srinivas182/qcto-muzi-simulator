# Sprint W5: talk, AR and rush hour

Three things that make practice feel like the real job:
- **say** your reply to the customer out loud instead of tapping it;
- **put the workbench on your real table** with the phone camera;
- a **rush hour** where jobs arrive back to back against the clock.

## Requirements
1. **Speak replies (speech-to-text):**
   - **Where it appears:** a microphone button on every conversation step.
   - **How a spoken reply is matched:**
     - The learner speaks.
     - The words are matched to the closest reply (shared meaningful words, ignoring filler words and case).
     - A confident match is chosen and scored like a tap.
     - Otherwise: "I heard '…'. Say it again or tap a reply."
   - **With AI roleplay switched on**, the microphone fills the free-text reply instead.
   - **Languages:** the speech language follows the app language: en-ZA, af-ZA and zu-ZA. isiXhosa falls back to en-ZA where the browser has no isiXhosa.
   - **POPIA:**
     - A one-time note: the browser's own speech service turns the voice into text, and we keep only the words, never the recording.
     - Learners can switch the microphone off.
     - The text goes no further than the existing run record.
   - **Without a speech service:** when the browser has none (Firefox, some iPhones), the button is not shown.
2. **AR bench (Android, WebXR):**
   - A "See it on your table" button on 3D bench simulators when the phone supports AR (Chrome on ARCore phones).
   - **Inside AR:**
     - point at a table and a ring shows where the bench will go;
     - tap to place it at table size;
     - from then on, every tap goes to the part you tap, as on the screen;
     - the step prompt and feedback stay on screen (a DOM overlay);
     - "Exit AR" returns to the normal view with progress kept.
   - The button does not appear on phones without AR. No extra download.
3. **Rush hour:**
   - **Where:** a button on the programme page.
   - **Three jobs** back to back: the programme's shortest published simulators, in job mode (no hints), on one shared clock (60% of their combined minutes).
   - **Scoring:** a combo multiplier for each job finished at 70% or more without going over time.
   - **At the end:** a score (each job's score × the combo, plus seconds to spare), stars, and **"Personal best!"** when the score beats the last one.
   - **Saved progress:** each run is saved as a normal attempt, so XP, stars, the strengths map and the reports count it. The rush-hour best is kept on the device.

## What market leaders do

| Leader | What they do | Weaknesses for our learners |
|---|---|---|
| **Call-centre trainers (Second Nature, Hyperbound, Exec)** | Speak with an AI customer and get scored | Built for US sales teams, expensive per seat, English only, need a fast connection |
| **Duolingo** | Speaking exercises, streaks, timed challenges | Language learning only, not workplace tasks |
| **AR apps (IKEA Place, JigSpace)** | Place 3D objects on real surfaces | Look-only: you can't do a task. They often need an app download |
| **VR trainers (Transfr, Interplay)** | Immersive practice | Need a headset, which is out of reach for most SA learners |
| **Game "rush" modes (Overcooked, Cooking Fever)** | Back-to-back orders against a clock, combos | Fun, but teach nothing about the job |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Speaking practice is English-only and costly | Browser speech in the learner's language, free, no AI needed | **W5.1** |
| Tapping a reply is easier than saying it | Say it: the words must carry the meaning of the right reply | **W5.1** |
| AR is look-only and needs a headset | Do the real task on your own table, with the phone you have | **W5.2** |
| Practice lacks pressure | Rush hour: three jobs, one clock, combos, personal best | **W5.3** |
| Speaking in the app (not only the browser) | A native speech module in the Android app | W6 (needs app bundle room) |
| Rush-hour class league | Server-side best scores per class | W6 |
| Pronunciation and tone feedback | AI feedback on how it was said | Later (cost and privacy review) |

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **W5.1** | `matchSpoken` in core; dictation helper; microphone on conversation steps and in AI roleplay; consent note; words in 4 languages | Unit and web tests |
| **W5.2** | WebXR AR session in the 3D view: hit-test placement, tap-to-act, DOM overlay, exit | Unit test for the support check; manual check on an ARCore phone |
| **W5.3** | Rush hour page: picks the jobs, shared clock, combo, summary, personal best | Web test and browser journey |
| **W5.4** | Report | Merged |

## Honest limits
- Speech-to-text uses the browser's speech service (Google on Chrome and Android, Apple on Safari). The sound goes to that service; we never receive or keep it. Learners who prefer not to use it simply tap.
- AR needs an ARCore phone with Chrome. Many budget phones are not ARCore-certified, so AR is a bonus, never required.
- The Android app keeps tap replies for now. Speaking in the app comes in W6.
