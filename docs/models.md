# 3D models for the Detailed look

The simulators draw every scene in code; that's the Simple and Standard looks. The **Detailed** look swaps some props for real models. The swap is per prop: a prop without a model keeps its shape, and if a model fails to load, the shape stays.

## Adding a model (artist, CC0 library, or AI generator)

1. **Make or get the model** to these rules:

   | Rule | Why |
   |---|---|
   | glTF binary (`.glb`), metres, Y up | What the loader expects |
   | **Same centre, size and direction as the prop's shape.** Example: the spudger is 12 × 4 × 140 mm, lying along Z, centred on its middle | The scene places the model where the shape was |
   | About 5,000 triangles or fewer per prop; up to 20,000 for a hero model (the phone) | Budget phones |
   | Textures WebP or JPEG, 1024 px at most, ideally none (colours on materials) | Download size |
   | Separate meshes for parts that move, named clearly (`screen`, `battery`, `screw-1`) | Animation in later sprints |

2. **Put the file in `web/models-src/`** with a short name (`suction-cup.glb`).
3. **Record where it came from** in `web/models-src/manifest.json`:
   - **CC0-1.0:** source and url;
   - **CC-BY-4.0:** author and url (they will show in the credits);
   - **commissioned:** a contract reference;
   - **own:** made by Mayura Consultancy Services.
4. **Run `npm run models`** in `web/`. It compresses the model with meshopt into `web/public/scenes/models/` and prints the before and after size.
5. **Point the prop at it:** `model: 'suction-cup.glb'` in the scene (`web/src/sim/scenes/…`).
6. **Set the scene's download size:** `detail_kb` in `packages/core/src/scenes/index.ts`. The test tells you the exact number.
7. **Run `npx vitest run src/test/models.test.ts`.** CI runs the same checks:
   - every model has a licence on record;
   - every model a scene asks for exists;
   - a scene's models total **300 KB or less**;
   - `detail_kb` is the real size;
   - models are compressed, and textures are WebP or JPEG.

When a prop gets a model, the model also replaces the prop's fixed decoration, such as a handle or a screen. Parts that change with the scenario state, such as the screws in the tray, stay as they are.

## Models built in code

`web/models-src/make.mjs` builds the first models from turned, extruded and rounded shapes: the suction cup, the spudger, the USB meter and the screw mat. They are our own licence and need no download. Their sources are regenerated in `models-src/built/` (not committed). An artist's model with the same file name in `models-src/` takes over by removing the code-built one from `make.mjs`.

## Sizes today

| Scene | Models | Detailed download |
|---|---|---|
| Cellphone repair bench | suction cup 13.4 KB, USB meter 13.3 KB, screw mat 9.7 KB, spudger 7.4 KB | 44 KB |
