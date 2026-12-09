# Sprint W10: 3D first, and "Explore the bench"

## Why
Srini (9 Dec 2026): the simulators felt like question-and-answer. On a phone the 3D bench was small, and a long grid of part names under it read like a quiz. "By default 3D simulators should be on, so people can explore and tap around to learn."

## What market leaders do
- **zSpace and Labster:** a free "sandbox" or "explore" first, then guided tasks.
- **Their weaknesses for us:** they need a desktop or a headset, have no phone-first layout, and are English only.

## What we build
1. **The 3D bench is the hero on phones.**
   - A taller view, up to the screen's width (`min(58vh, 100vw)`).
   - On tall screens the camera no longer pulls all the way back: it crops the far edges a little, and dragging turns the bench.
   - The part-name grid folds behind **List of parts**; the choice is remembered. In guided mode one shortcut button for the part to use stays visible ("Or tap here: …").
2. **Everyone starts again in 3D.** A list view someone chose before is reset once (new storage key). It can still be chosen from "Look".
3. **A first-time tip** over the bench for 4 seconds: "Drag to turn the bench. Tap a part to use it."
4. **Explore the bench**, a free mode before Guided.
   - Turn the bench and tap anything: it lights up in amber, the camera moves to it, and a card gives its name and what it's for.
   - A counter shows how many parts have been explored.
   - Nothing is scored or saved. It ends with "Show me how".
   - There is a one-line "what it's for" for every touchable part on the six workbenches (pc, laptop, phone, server room, robot cell, drone), drafted by MCS for SME review. A test checks none is missing.
   - It's on the website taster ("Explore the bench" is the first button for workbench jobs, and step 1 of "How the taster works") and on the learner's simulator page ("Explore the bench first", or `?run=explore`).
   - Desk and conversation jobs have no bench, so they start at Guided.

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| The 3D looked secondary on phones | Bigger bench, closer camera, the list folded away | **W10** |
| An old "No 3D" choice stuck forever | Reset once to 3D | **W10** |
| No free play to build curiosity | Explore the bench, with what each part is for | **W10** |
| Part descriptions only in English | Translations into isiZulu, isiXhosa and Afrikaans with reviewers | C1 |
| The app (Expo) shows the old layout | The same Explore and folded list in the app's 3D view | Later |
