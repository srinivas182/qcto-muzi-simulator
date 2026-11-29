/**
 * `npm run models` (Sprint W1.3): rebuilds the code-built models, then compresses every source model in
 * models-src/ into public/scenes/models/ for the Detailed look.
 *
 * Compression: weld and de-duplicate, drop unused data, quantize, then meshopt (EXT_meshopt_compression), which
 * the web view decodes with a small decoder loaded only for Detailed. Textures must already be WebP or JPEG,
 * 1024 px at most: the CI check (src/test/models.test.ts) enforces it, with the 300 KB scene budget and the
 * licence record in models-src/manifest.json.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS, EXTMeshoptCompression } from '@gltf-transform/extensions';
import { dedup, meshopt, prune, quantize, weld } from '@gltf-transform/functions';
import { MeshoptEncoder, MeshoptDecoder } from 'meshoptimizer';

const web = join(dirname(fileURLToPath(import.meta.url)), '..');
const src = join(web, 'models-src');
const out = join(web, 'public', 'scenes', 'models');

execFileSync(process.execPath, [join(src, 'make.mjs')], { stdio: 'inherit' });
await MeshoptEncoder.ready;
await MeshoptDecoder.ready;
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS).registerDependencies({ 'meshopt.encoder': MeshoptEncoder, 'meshopt.decoder': MeshoptDecoder });
mkdirSync(out, { recursive: true });

// Committed sources (artist, CC0) in models-src/, and code-built ones in models-src/built/.
const sources = [src, join(src, 'built')].flatMap((dir) => readdirSync(dir).filter((f) => f.endsWith('.glb')).map((f) => ({ dir, file: f })));
for (const { dir, file } of sources.sort((a, b) => a.file.localeCompare(b.file))) {
  const doc = await io.read(join(dir, file));
  await doc.transform(weld(), dedup(), prune(), quantize(), meshopt({ encoder: MeshoptEncoder, level: 'medium' }));
  doc.createExtension(EXTMeshoptCompression).setRequired(true).setEncoderOptions({ method: EXTMeshoptCompression.EncoderMethod.QUANTIZE });
  const bytes = await io.writeBinary(doc);
  writeFileSync(join(out, file), bytes);
  console.log(`${file.padEnd(22)} ${(statSync(join(dir, file)).size / 1024).toFixed(1).padStart(6)} KB → ${(bytes.byteLength / 1024).toFixed(1).padStart(6)} KB`);
}
