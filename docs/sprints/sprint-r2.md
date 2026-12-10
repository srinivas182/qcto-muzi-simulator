# Sprint R2 spec and report: ready for real devices

## Why
On 10 Dec 2026 Srini asked whether the benches could look like real devices and real scenes. We agreed to scan real devices in Muzi's workshop and other repair shops, and to buy licensed models if needed. R2 makes the platform ready to take those models the day they arrive.

## What market leaders do
- **Labster and Transfr** use studio-made, photo-real models. They look real, but each takes months and providers can't add their own.
- **Sketchfab and iFixit** have real scans and photos, but they aren't interactive or scored.

## What we build
1. **Real models in the default look.** Standard, Detailed and Cinematic load scanned or bought models, even with data saver on (Srini's decision: realism over data size). Simple keeps the code-built parts for slow phones.
2. **`fit` on a prop.** A scan of any size and origin is centred and scaled into the stand-in's space, and the stand-in's painted picture is hidden. Object ids, steps, scoring, the guided outline and "Show me" don't change.
3. **A licence type for scans.** A scanned model must name the workshop and its signed consent reference; CI rejects it otherwise. The model budget is 4 MB per scene, up from 300 KB.
4. **Rendering polish:**
   - soft shadows in every realistic look;
   - more studio reflection;
   - a glossy clear coat on glass and screens.
5. **Shop-visit kit:** `docs/scans/shop-visit-kit.md` has the consent and licence form, the list of 14 parts with file names, how to scan, what to ask technicians, and what never to do. Developer steps are in `docs/scans/README.md`.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| A pipeline to drop real scans into the benches without changing any job | **Done (R2)** |
| Consent and licence for workshop scans (POPIA, IP) | **Done (R2)**: form, plus a CI check |
| Real scanned devices in the phone, PC and laptop benches | Next, as soon as the scans arrive |
| Older jobs on each bench to use the screwdriver, probes and latches step by step | Proposed, bench by bench after the scans |
| The mobile app's offline 3D to carry the models too (bigger offline pack) | Proposed |

## Report
- **Shipped:** items 1 to 5 above.
- **Checks:** web tests, typecheck, lint and build; API unchanged.
