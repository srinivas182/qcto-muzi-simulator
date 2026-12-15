/**
 * U2-4b: the checking engine for network builder jobs. Every stored "fix" case's answer (the fault) is worked out again
 * by the engine; UPDATE_NETBUILD=1 writes it. The engine is checked too: every job starts unfinished, an expert's network
 * meets every need, each fault breaks the network, and cables follow the real rules.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { BUILD_FAULTS, cableProblem, check, done, generate, solve, wiredUp, type BuildFault } from '../sim/netbuild/engine';
import { netBuildSteps } from '../sim/netbuild/practice';

const DIR = resolve(process.cwd(), '../api/database/data/netbuild');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();

describe('network builder engine', () => {
  it('every build starts unfinished and an expert network meets every need; every fault breaks it', () => {
    for (const level of [1, 2, 3, 4] as const) {
      for (const seed of [1, 2, 3, 11]) {
        const c = generate('build', level, seed);
        expect(generate('build', level, seed)).toEqual(c);
        expect(done(c, c.start)).toBe(false);
        expect(wiredUp(c, c.start)).toBe(false);
        const s = solve(c);
        const r = check(c, s);
        expect(c.needs.filter((n) => !r[n]), `${level}/${seed}`).toEqual([]);
        expect(wiredUp(c, s)).toBe(true);
      }
    }
    for (const f of BUILD_FAULTS) {
      for (const seed of [1, 7]) {
        const c = generate('fix', 4, seed, f);
        expect(done(c, c.start), f).toBe(false);
        expect(done(c, solve(c)), f).toBe(true);
      }
    }
  });

  it('cables follow the rules: no PC to PC, laptops are Wi-Fi only, one cable per PC', () => {
    const c = generate('build', 3, 5);
    const b = c.start;
    expect(cableProblem(c, b, 'pc1', 'pc2')).toMatch(/not to each other/);
    expect(cableProblem(c, b, 'lap1', 'sw1')).toMatch(/Wi-Fi/);
    expect(cableProblem(c, b, 'sw1', 'pc1')).toBeNull();
    expect(cableProblem(c, { ...b, cables: [['sw1', 'pc1']] }, 'sw2', 'pc1')).toMatch(/already plugged in/);
  });
});

describe('stored network builder jobs', () => {
  it.each(files)('%s: every case is proven by the engine', (file) => {
    const path = resolve(DIR, file);
    const job = JSON.parse(readFileSync(path, 'utf8'));
    expect(job.content.scene).toBe('net-build');
    let changed = false;
    job.content.netbuild.cases.forEach((k: { kind: 'build' | 'fix'; level: 1 | 2 | 3 | 4; seed: number; fault: BuildFault | null; answers?: unknown }, i: number) => {
      const c = generate(k.kind, k.level, k.seed, k.fault);
      expect(done(c, c.start)).toBe(false);
      if (k.kind === 'fix') {
        const want = { fault: c.answers.fault };
        if (process.env.UPDATE_NETBUILD) { k.answers = want; changed = true; }
        expect(k.answers, `${file} case ${i + 1}`).toEqual(want);
      }
      expect(netBuildSteps({ id: `c${i + 1}`, ...k }).length).toBe(4);
    });
    if (changed) writeFileSync(path, `${JSON.stringify(job, null, 1)}\n`);
  });
});
