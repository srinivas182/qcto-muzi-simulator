# Models batch 2 (13 Dec 2026)

Srini sent six models made with CGTrader's AI 3D generator: a SO-DIMM, an M.2 NVMe SSD, a laptop with the bottom cover off, a 24-port network switch, an office Wi-Fi router and a 42U server rack. They are recorded as MCS's own in `models-src/manifest.json`.

## Preparing them

- They came at 20–33 MB each, with 4096 px PNG textures.
- `web/scripts/reduce-model.mjs` (new) welds, simplifies to a triangle budget, and turns the textures into WebP of 256–512 px. `npm run models` then compresses them as usual.
- Several came out of the generator at odd angles (the SO-DIMM diagonal, the laptop and SSD on their edge). They were laid flat along their main axes, then checked in the real scene renderer.

## Where they are used (Detailed and Cinematic looks; the Standard look is unchanged)

- **Laptop bench:** the two memory sticks and the old and new M.2 drives (TS-S07 and the laptop jobs). Scene download: 542 KB.
- **Server room:** the switch under the patch panel, and the second, locked rack as a real 42U cabinet (TS-S16 "Desk 14 has no network" and the Systems Support jobs). Scene download: 1,036 KB.
- **Not used in a scene yet:** the laptop with the cover off and the office router. They are kept for the proposed new jobs below. The office corner already has a bought router.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Simple boxes for laptop parts | Real SO-DIMM and M.2 models | This change |
| Server room looked drawn | Real switch and 42U rack | This change |
| More hands-on laptop work | New job: upgrade a laptop's memory and SSD (laptop-with-cover-off model) | Proposed |
| Patching | New job: patch a desk into the switch in the rack | Proposed |
| Office networks | New job: set up and secure a new office router (router model) | Proposed |
