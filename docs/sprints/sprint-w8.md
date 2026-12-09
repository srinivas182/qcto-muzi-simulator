# Sprint W8: guided mode, and a guided taster on every programme

## Why
Srini tried the website taster on a phone and didn't know what to do: the 3D view zoomed and nothing said what to tap. A first-time visitor should be shown how the job is done, step by step, before being scored. Every programme page should let a visitor try a job of that programme without signing up, and then apply.

## What market leaders do
- **Transfr, zSpace, Labster:** guided "follow along" for the first run, then unguided practice and assessment.
- **Their weaknesses for us:**
  - They need a headset or a desktop.
  - There is no free public taster on a training provider's own website.
  - They work only in English.
  - The guidance is usually a separate authored track.

## What we build
1. **Guided mode ("Show me how")** in the simulator runner, for all three kits.
   - Step by step, it says exactly what to do: tap, pick up then place, type a given text, or pick the marked reply.
   - The part to use is outlined in amber, both in 3D and on its big button. The camera moves to it, and **Show me** flies there again.
   - On the computer kit, the right app opens by itself and the field or button is outlined.
   - After each correct step, a green line explains why it matters, taken from the step's own "why".
   - There is no score, no hints and no coach.
   - It needs no new content: it uses each step's target, answers and "why".
2. **A taster for every programme at `/try/<programme>`.**
   - It defaults to the programme's shortest simulator, and the academy can pick another per programme in Account → Website.
   - The academy site shows a "Try this job, guided" button on every programme row, on the programme page, and on each hero carousel card.
   - The platform landing page has "Try it, guided" for every programme the showcase academy offers.
3. **The Try page flow.**
   - The visitor starts with **Show me how (guided)** or **Do it on my own (scored)**.
   - The guided run ends with "Job done": a recap of every step and why it matters, then **Do it on my own (scored)**, **Apply** and **Try a job from another programme**.
   - A scored run that doesn't pass offers "Watch the guided run first".
4. **Applying after a try is recorded.** `Apply` links carry `?from=try`, which pre-selects "I tried a simulator on your website" in "Where did you hear about us". The academy sees which applicants came from a taster, with no new personal data.
5. **Platform name.** The HQ browser tab uses `APP_NAME` from the server instead of a fixed "SimuWork".

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| A first-time visitor is lost in 3D on a phone | Guided mode with an outline, camera follow, "Show me" and plain instructions | **W8** |
| Only one taster per academy | A guided taster on every programme, chosen per programme | **W8** |
| No link between trying and applying | Apply after a try is tagged in Applications | **W8** |
| Learners meet the same scenario in every mode | Skill families and rotation across guided, practice and real job | W9 |
| Course modules don't group simulators by mode | Guided, practice and real-job sections per module, with unlocks | W9 |
| Counting taster starts, finishes and applications per programme (counts only) | Proposed | Later |
