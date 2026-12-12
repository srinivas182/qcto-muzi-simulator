import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
// eslint-disable-next-line @typescript-eslint/no-require-imports
const { isWebOnly } = require('../scripts/babel-strip-locales.js') as { isWebOnly: (name: string) => boolean };

/**
 * M1: the app leaves web-only words out of its bundle. This guards the other side: no key the app's own code uses
 * may ever be left out (a C5 slip would have stripped the desk screens' words). Keys the app builds from a prefix
 * (`sim.desk.${…}` in deskText, `jr.status.${…}`, …) count as used for every key under that prefix.
 */
const root = join(__dirname, '..');
const files = (dir: string): string[] => readdirSync(dir).flatMap((f) => {
  const p = join(dir, f);
  return statSync(p).isDirectory() ? files(p) : /\.tsx?$/.test(f) ? [p] : [];
});
const en = readFileSync(join(root, '../packages/core/src/locales/en.ts'), 'utf8');
const all = [...en.matchAll(/^ {2}'([^']+)':/gm)].map((m) => m[1]!);
const code = [...files(join(root, 'src')), ...files(join(root, 'app'))].map((f) => readFileSync(f, 'utf8')).join('\n');
// Core helpers the app calls that build keys from a prefix.
const coreDynamic = ['sim.desk.', 'sim.state.', 'sim.rate.', 'sim.talk.m.'];
// Prefixes the app builds only from a known set of values (`at.${status}` in the class register).
const builtFrom: Record<string, string[]> = { 'at.': ['present', 'late', 'absent', 'waiting', 'flagged'] };

describe('text left out of the app bundle', () => {
  it('never includes a key the app uses, by name or by prefix', () => {
    const dynamic = [...coreDynamic, ...[...code.matchAll(/`([a-z]+(?:\.[a-zA-Z]+)*\.)\$\{/g)].map((m) => m[1]!)];
    const byPrefix = (k: string, d: string) => k.startsWith(d) && (builtFrom[d]?.includes(k.slice(d.length)) ?? true);
    const used = all.filter((k) => code.includes(`'${k}'`) || dynamic.some((d) => byPrefix(k, d)));
    expect(used.length).toBeGreaterThan(300);
    expect(used.filter(isWebOnly)).toEqual([]);
  });

  it('does leave out web-only pages’ words', () => {
    expect(isWebOnly('jr.share.meta')).toBe(true);
    expect(isWebOnly('sim.explore.lead')).toBe(true);
    expect(isWebOnly('sim.desk.enter')).toBe(false);
    expect(isWebOnly('sim.say.start')).toBe(false);
    expect(isWebOnly('at.export')).toBe(true);
    expect(isWebOnly('at.absent')).toBe(false);
  });
});
