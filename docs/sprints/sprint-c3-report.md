# Sprint C3 report — the Hardware family, cinematic

Merged and deployed green: C3a (#128), C3b (#130), and the hotfix for the No 3D view (#131).

## Delivered

- **C3a:**
  - The graphics card (MCS AI model, stretched per axis with `fitStretch`) and the real ESD strap on the PC bench.
- **C3b:**
  - TS-S28 "The PC that dies under load" and TS-S29 "A faster PC for the design team", each with two causes.
  - New bench parts that start hidden and come out only through each job's variant start states.
  - Stress test and Device Manager screens.
  - The tapped part's name shown on the 3D view.
  - The MCS SSD model. The PC bench downloads 2,495 KB.
- **C3c, recheck:**
  - The earlier PC bench jobs (S01, S11, S12, S26) were rendered at their key moments: strap on, latches open, beep
    screen, new memory in A1. They look right.
  - The laptop bench had no model changes, so S07, S10 and S27 are unaffected.
- **Hotfix:** the PC bench monitor is touchable, so TS-S28's stress-test step also works in the No 3D view.

## Gaps we fill and best recommendations

| Gap | Status |
|---|---|
| Substitution taught as theory | Done: a real swap with a tested power supply (TS-S28) |
| Consent before touching user data | Done: a backup-with-consent first step (TS-S29) |
| Part names | Done: shown on tap; the Explore descriptions cover every new part |
| The case looks plain | Proposed for later: the bought desktop tower, after the experts validate the scenes |
| Content guard | Recommended: a server check that no step taps a shown-only part (this is what the hotfix fixed by hand) |
