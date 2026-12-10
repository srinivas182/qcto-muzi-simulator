# Real devices in the 3D benches (R2)

Scanned or bought models replace the code-built stand-ins on the phone, PC and laptop benches. The scenario steps, object ids, scoring, guided outline and "Show me" all stay the same: a model only changes how a part looks.

## From scan to scene
1. **Receive the file:** GLB, or OBJ with its textures. Check it against the shop-visit kit's naming list (below).
2. **Clean it in Blender:**
   - cut away the table and background;
   - split the parts that move in a job (screen, battery, shield, screws, RAM stick, cover);
   - remove logos and any personal data;
   - reduce it to about 60k triangles or fewer, with 1024 px textures (WebP or JPEG).
3. **Save the parts** as `web/models-src/scan-<part>.glb`.
4. **Record the licence** in `web/models-src/manifest.json`:
   ```json
   "scan-phone-board.glb": { "licence": "scanned", "author": "<Shop name, town>", "consent": "<form reference, e.g. MCS-SCAN-2026-004>" }
   ```
   CI rejects a scan without the workshop and its consent reference.
5. **Compress:** run `npm run models` in `web/`. It applies meshopt and quantises; the output goes in `public/scenes/models/`.
6. **Point the prop at the model** in the bench's scene file, with `fit` so it drops into the stand-in's space:
   ```ts
   { s: ['box', 0.13, 0.002, 0.12], id: 'board', model: 'scan-phone-board.glb', fit: 'box', ... }
   ```
   The stand-in shape stays as the fallback (on the Simple look, or if the download fails), so nothing breaks.
7. **Update the scene's `detail_kb`** in `packages/core/src/scenes/index.ts`. The test prints the right number. The budget is 4 MB per scene.

## Which look shows them
- Standard, Detailed and Cinematic show the real models, even with data saver on. Srini decided on 10 Dec 2026 that realism matters more than data size.
- Simple, the light fallback that slow phones step down to by themselves, keeps the code-built parts.
