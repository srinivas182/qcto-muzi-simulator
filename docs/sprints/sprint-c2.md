# Sprint C2 — cinematic PC repair bench with real models

Approved by Srini, 12 Dec 2026 ("if u think with whatever u have u can make it — proceed to complete it"), after agreeing that every learner should get the "wow" look, not only learners with good phones.

## Goal

The Technical Support PC bench uses real 3D parts: motherboard, RAM, power supply, keyboard, mouse and screwdriver. Every learner starts on the Cinematic look; the models download once and are kept for offline practice.

## What market leaders do

- **Labster, zSpace and similar lab simulators** use detailed bought or studio models. Most are desktop-first, need a strong device, and often run only in a browser that's online.
- **TestOut / CompTIA labs (PC Pro)** use realistic 3D PC parts with drag-to-install, but run as a heavy desktop web app with no phone play and no offline use.
- **Mobile repair trainers** (for example, the AR repair apps) look good, but are single-scenario and tied to one vendor's devices.

## Their weaknesses

- A large download every session, or desktop-only play: a poor fit for learners in South Africa on prepaid data.
- The detailed look is all-or-nothing; low-end phones either crash or get no realism at all.
- No visible licence trail for the bought models.

## What we build

1. **Fitting bought models into scene props.** A prop can say `fit: [turn]`: the model is turned, then scaled and centred into the prop's own box. Very thin sides are not squashed. Its decal label is hidden when the model draws the real one.
2. **PC bench models:**
   - the motherboard, turned so its memory slots are where slot A1 is;
   - the power supply with its fan;
   - the DDR4 stick (installed and in the tray);
   - the keyboard and mouse;
   - the Phillips screwdriver.

   The total is 1.66 MB after meshopt and WebP textures.
3. **Quality policy:**
   - Auto starts at **Cinematic**. If frames are slow, it steps down Cinematic → Standard → Simple, skipping Detailed so a slow phone never starts a download.
   - With data saver on (the default), models still download **on Wi-Fi**; on mobile data they are held back, but the Cinematic lighting stays.
   - A phone without WebGL 2 still gets Simple.
4. **Model budget:** up to 3 MB per scene (was 300 KB), with `detail_kb` kept exact by the test.
5. **Licence trail:** the new `royalty-free` licence in `models-src/manifest.json` requires the marketplace url. The "no AI" term is recorded: these models are never used for AI training.
6. The dev scene page loads models, so the looks can be checked by hand.

## Gaps we fill and best recommendations

| Gap against leaders | Recommendation | When |
|---|---|---|
| Realism only on strong desktops | Cinematic for everyone, automatic step-down on slow phones | **This sprint** |
| Data cost of detailed models | Wi-Fi-only download while data saver is on; fetched once and kept | **This sprint** |
| No licence trail for bought models | `royalty-free` licence with a required url and the "no AI" term | **This sprint** |
| Learner can't see which part is which | Hover or tap labels on real parts ("DIMM slot A1", "24-pin ATX") | Later (C3) |
| Parts don't feel physical | Snap-in animation and click sound for the RAM latch, with screw turns | Later (C3) |
| Only one bench is modelled | CPU, SSD, graphics card and Ethernet models from Srini's AI prompts; the service desk and network corner scenes | Later (C4–C5) |
| Closed tower look | Use the bought desktop tower (named parts, removable side panel) as the case | Later (C3) |

## Checks

- Web: types, lint, unit tests (including the models and quality tests), build and the first-load size.
- Visual: wide view closed and open, RAM close-up, and Standard fallback, rendered on the dev page.
