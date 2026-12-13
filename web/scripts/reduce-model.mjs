/**
 * `node web/scripts/reduce-model.mjs in.glb out.glb [triangles=30000] [px=1024]` (13 Dec 2026): makes a generated or
 * bought model light enough for models-src/: weld, simplify to a triangle budget, textures to WebP at most px.
 */
// Reduce an AI-generated GLB for the web: weld, simplify to a triangle budget, textures to WebP at most 1024 px.
import { NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS } from '@gltf-transform/extensions';
import { dedup, prune, weld, simplify, textureCompress, flatten, join } from '@gltf-transform/functions';
import { MeshoptSimplifier } from 'meshoptimizer';
import sharp from 'sharp';
const [,, input, output, budget = '30000', px = '1024'] = process.argv;
await MeshoptSimplifier.ready;
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS);
const doc = await io.read(input);
const tris = () => doc.getRoot().listMeshes().flatMap((m) => m.listPrimitives()).reduce((n, p) => n + (p.getIndices()?.getCount() ?? p.getAttribute('POSITION').getCount()) / 3, 0);
const tex = doc.getRoot().listTextures().map((t) => `${t.getMimeType()} ${t.getSize()?.join('x')}`);
const before = tris();
await doc.transform(dedup(), weld(), flatten(), join());
const ratio = Math.min(1, Number(budget) / tris());
if (ratio < 1) await doc.transform(simplify({ simplifier: MeshoptSimplifier, ratio, error: Number(process.env.SIMPLIFY_ERROR ?? 0.002), lockBorder: false }));
await doc.transform(textureCompress({ encoder: sharp, targetFormat: 'webp', resize: [Number(px), Number(px)], quality: 80 }), prune(), dedup());
await io.write(output, doc);
console.log(JSON.stringify({ input: input.split('/').pop(), trisBefore: Math.round(before), trisAfter: Math.round(tris()), textures: tex }));
