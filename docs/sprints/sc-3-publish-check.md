# SC-3: every step played before a simulator edit is published (22 Dec 2026)

Srini, 22 Dec 2026: "go ahead" with the automatic simulator check before an HQ edit is published (proposed in SC-2;
simulator editing is locked meanwhile, so this is the guard for when it is unlocked).

## What leaders do

Articulate, iSpring and Labster rely on the author previewing before publishing. Weakness: nothing stops a publish
with a broken step; problems are found by learners.

## What we built

- **Save in the Scenario Studio plays every step of every cause** in the author's browser, the way SC-1/SC-2 check
  live simulators: the right move at each step, and a stop at any step a learner couldn't do (a target not on the
  screen, hidden at that moment, or a step that doesn't move on). Steps that can't be done are listed above the editor.
- Only a draft where every step can be done is **stamped** (a fingerprint of exactly that draft). **Publishing needs
  the stamp**; any later change to the steps, causes or scene needs playing again. Reviews and translations keep it;
  an AI rewrite drops it.
- An unchanged draft without a stamp (older drafts) shows **Check every step and save**; a "Every step checked"
  badge shows when it is stamped. Coding jobs keep their own "Check this job".
- Tests: ScenarioStudioTest (SC-3), scenarioStudio.test.tsx (stamped save; unplayable step listed, not stamped).

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| A broken step can be published | Publish needs a play-through of exactly that draft | This sprint |
| The author learns of problems from learners | Problems listed at save, by step and cause | This sprint |
| Engine desks (code, Git, logs…) | Their own checks (coding check, engine tests) | Already there |
| Phone-size play-through before publish | Run the SC-2 browser player on the draft in CI | Proposed later |
