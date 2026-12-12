# Sprint C3 — the Hardware family, cinematic

Part of `programme-technical-support.md` (approved 12 Dec 2026). Delivered as small PRs.

## Leaders, and their weaknesses

- **TestOut PC Pro:**
  - Strengths: realistic parts and drag-to-install.
  - Weaknesses: desktop only; substitution diagnosis is a quiz rather than a hands-on swap; no South African workplace
    context (job cards, asset register, POPIA consent before touching user data).
- **CompTIA CertMaster Labs:**
  - Strengths: good virtual machines.
  - Weaknesses: the hardware is shown as photos and text, not handled.

## What we build

- **C3a — bench models:**
  - A graphics card (MCS AI-made, stretched to a real card's proportions with the new `fitStretch`) and a real ESD
    wrist strap on the PC bench.
  - Models fit per axis when asked (`fitScales`).
  - The bench is 2.3 MB on the Detailed and Cinematic looks, fetched once on Wi-Fi.
- **C3b — two new simulators on the PC bench** (TS-S28, TS-S29, in the "Real 3D repairs" family, each with two causes):
  - **"The PC that dies under load":** prove the shutdown, check the power supply's rating against the graphics card,
    swap in a known-good unit (substitution), test, replace, and record it (TS-2.2, TS-2.3).
  - **"A faster PC for the design team":** back up with consent, fit a 2.5-inch SSD in the drive cage (the MCS SSD
    model) with SATA data and power, change the graphics card and its power lead, start up, and confirm both are
    seen (TS-2.3, TS-3.4, TS-2.1).
  - Part names when tapped: "DIMM slot A1", "24-pin ATX", "PCIe x16 slot", "SATA port".
- **C3c — recheck the existing hardware simulators** on the new benches (S01, S07, S10, S11, S12, S26, S27), with
  screenshots, and fix anything the new models hide or move.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Substitution taught as theory | A real swap with a known-good power supply and a test under load | **C3b** |
| No consent before touching user data | A backup-with-consent step before any drive work | **C3b** |
| Parts look generic | Real models: motherboard, RAM, PSU, graphics card, strap, SSD | **C2, C3a, C3b** |
| Learners don't learn the part names | The name shows when a part is tapped | **C3b** |
| The case looks plain | The bought desktop tower with its removable side panel | Later (after the scenes are validated) |
| CPU replacement | Kept for Laptop and PC Repair (it is not a Technical Support outcome) | Later |
