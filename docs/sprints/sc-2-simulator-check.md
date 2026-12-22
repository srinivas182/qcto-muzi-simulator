# SC-2: every simulator checked in a real browser before learners test (21 Dec 2026)

Srini, 21 Dec 2026: "yes, we want to make sure we fix simulators before they login as student and test". SC-1 made the
live simulators match their files, locked editing, added HQ → Simulator health and the learner's "Report a problem" on
the web. SC-2 checks the simulators the way a learner meets them: in a real browser, on a computer and a phone.

## What market leaders do

| Leader | What they do | Weakness for us |
|---|---|---|
| Labster, Transfr, Immerse | Content QA by hand before release; learner feedback forms | Manual QA misses steps that only break on one screen size or one cause; no proof per release |
| Articulate / Rise, iSpring | Preview in the authoring tool | Previews the author's draft, not the live copy learners get |
| Game studios | Automated play-throughs ("bots") in CI | Not available in training platforms |

## What we built

- **HQ → Simulator health → Play:** any live simulator, exactly as learners get it (the live copy, every cause), in
  guided, practice or real-job mode, with Previous / Next to walk through all of them one by one.
- **A browser player (`e2e/simplay.mjs`, full run `e2e/simplay-run.mjs`):** plays every simulator, every cause, at computer (1280 px) and phone (390 px)
  sizes, by tapping and typing what is on the screen. Guided mode marks the current step on the page (`data-sim-step`,
  target and answer), so the player follows the same path a learner does and reports any step whose button is missing,
  covered or does nothing, with a screenshot.
- **In CI (`e2e/simulators.spec.ts`):** on every change to the stack, HQ plays a sample of the live simulators on a
  computer and on a phone against the production build; any simulator that cannot be finished fails the build.
- **Fix found by the player:** tap steps aimed at a text box (the work note, the command prompt), e.g. TS-S35 and
  TS-S36, could not be done by tapping; writing in the box and pressing Enter now completes them.
- **Lessons follow their files too:** on every deploy a lesson that nobody edited in HQ is brought up to its file, as
  simulators are since SC-1. Translations stay for unchanged blocks, an expert's review stays, and media made for the
  live lesson (presenter video, audio, captions, pictures) is kept.
- **"Report a problem" in the Android app:** the same report as on the web, sent with the step; HQ sees it in Simulator
  health.

## Results

- Full run on the current simulators, computer and phone: **138 of 138** step-by-step simulators finish after the
  text-box fix (TSN-02 failed once on timing and passed on re-run), and **468 of 468** engine runs (code, Git, logs,
  numbers, networks, Windows, shift, safety; every cause, both sizes) open cleanly with something to do.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Leaders check content by hand | Every simulator played by a machine, on two screen sizes, each release | This sprint |
| A learner's broken step was invisible to HQ | Reports from web and app, at the step, in Simulator health | This sprint (app) |
| Fixes in lesson files didn't reach live lessons | Lessons refresh like simulators, keeping translations and media | This sprint |
| The CI run plays a sample | Run the full player nightly and email HQ any failure | Proposed later |
| HQ edits could break a simulator again | Run the player on a simulator before HQ can publish an edit | Proposed later (editing is locked meanwhile) |
