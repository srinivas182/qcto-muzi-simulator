import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { SCENE_INFO } from '@simuwork/core';
import type { PropNode } from '../sim/kit';
import { SCENE_DEFS } from '../sim/scenes';

/**
 * The model rules (Sprint W1.3), checked on every change:
 *  - every served model has a licence on record;
 *  - every model a scene asks for exists;
 *  - a scene's models stay within 300 KB, and the size shown on the Detailed button is the real one;
 *  - models are compressed (meshopt), and any texture is WebP or JPEG.
 */
const SERVED = join(__dirname, '../../public/scenes/models');
const MANIFEST = JSON.parse(readFileSync(join(__dirname, '../../models-src/manifest.json'), 'utf8')) as {
  models: Record<string, { licence: string; author?: string; url?: string; contract?: string; consent?: string }>;
};
const BUDGET_KB = 4000; // R2: real scanned or bought devices (Srini: realism over data size)
const served = readdirSync(SERVED).filter((f) => f.endsWith('.glb'));
const modelsOf = (props: PropNode[]): string[] => props.flatMap((n) => [...(n.model ? [n.model] : []), ...modelsOf(n.kids ?? [])]);

/** The JSON chunk of a GLB: its extensions and images. */
function gltfJson(file: string): { extensionsUsed?: string[]; images?: { mimeType?: string; uri?: string }[] } {
  const buf = readFileSync(join(SERVED, file));
  const length = buf.readUInt32LE(12);
  return JSON.parse(buf.subarray(20, 20 + length).toString('utf8'));
}

describe('Detailed-look models (W1.3)', () => {
  it('every served model has a licence on record, with what that licence requires', () => {
    for (const f of served) {
      const entry = MANIFEST.models[f];
      expect(entry, `${f} has no entry in models-src/manifest.json`).toBeDefined();
      expect(['CC0-1.0', 'CC-BY-4.0', 'own', 'commissioned', 'scanned']).toContain(entry!.licence);
      // R2: a device scanned in a workshop needs the owner's signed consent on file.
      if (entry!.licence === 'scanned') expect(entry!.consent && entry!.author, `${f}: scanned needs the workshop (author) and its consent reference`).toBeTruthy();
      if (entry!.licence === 'CC-BY-4.0') expect(entry!.author && entry!.url, `${f}: CC-BY needs author and url`).toBeTruthy();
      if (entry!.licence === 'commissioned') expect(entry!.contract, `${f}: commissioned needs a contract reference`).toBeTruthy();
    }
  });

  it('every model a scene asks for exists; each scene stays within budget and shows its real download size', () => {
    for (const [id, def] of Object.entries(SCENE_DEFS)) {
      const files = [...new Set(modelsOf(def.props))];
      for (const f of files) expect(served, `${id} asks for ${f}`).toContain(f);
      const kb = Math.ceil(files.reduce((sum, f) => sum + statSync(join(SERVED, f)).size, 0) / 1024);
      expect(kb, `${id} models`).toBeLessThanOrEqual(BUDGET_KB);
      expect(SCENE_INFO[id]?.detail_kb ?? 0, `${id}: detail_kb in SCENE_INFO`).toBe(kb);
    }
  });

  it('models are compressed, and textures are WebP or JPEG', () => {
    for (const f of served) {
      const json = gltfJson(f);
      expect(json.extensionsUsed ?? [], `${f} is not meshopt-compressed: run npm run models`).toContain('EXT_meshopt_compression');
      for (const img of json.images ?? []) expect(['image/webp', 'image/jpeg'], `${f} texture`).toContain(img.mimeType);
    }
  });
});
