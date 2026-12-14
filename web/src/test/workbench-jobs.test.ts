// @vitest-environment node
/**
 * P2a-2: the checking engine. Proves every coding job before any learner sees it, in CI:
 *  - the reference solution passes every check, hidden checks and every fresh data set;
 *  - a fix or review job's starting code fails at least one check (the bug is real);
 *  - a review job's predicted answer is what the branch's code really returns, and its marked lines exist;
 *  - stored expected values and fresh sets are exactly what the solution gives (no hand-typed answers).
 * `UPDATE_WORKBENCH=1 npx vitest run src/test/workbench-jobs.test.ts` writes the expected values and fresh sets
 * (deterministic: seeded random), the same way UPDATE_SCENES works for scenes.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import vm from 'node:vm';
import { describe, expect, it } from 'vitest';

const DIR = join(__dirname, '../../../api/database/data/workbench');
const UPDATE = process.env.UPDATE_WORKBENCH === '1';
const FRESH_SETS = 4;

type Test = { name: string; call: string; expect: unknown };
type Job = {
  code: string; outcomes: string[]; engine?: { fresh?: string };
  content: { workbench: {
    mode: 'build' | 'fix' | 'review'; starter: string; solution: string; tests: Test[]; hidden: Test[]; fresh?: Test[][];
    review?: { before: string; issues: number[]; predict: { call: string; options: string[]; answer: number } };
    preview?: { call: string } | null;
  } };
};

const LIMIT_MS = 500;
const show = (v: unknown): string => {
  if (v === undefined) return 'undefined';
  if (typeof v === 'number' && !Number.isFinite(v)) return String(v);
  try { return JSON.stringify(v) ?? String(v); } catch { return String(v); }
};
/** The same comparison the device makes (sim/desk/code.ts). */
const same = (a: unknown, b: unknown) => (typeof a === 'number' && typeof b === 'number' ? Math.abs(a - b) < 1e-9 || (Number.isNaN(a) && Number.isNaN(b)) : show(a) === show(b));

/** Runs the code once in a fresh sandbox with a time limit; each call is then evaluated in its scope. */
function sandbox(code: string) {
  const ctx = vm.createContext({ console: { log() {} } });
  try {
    vm.runInContext(`"use strict";\n${code}\n;globalThis.__probe = (__e) => eval(__e);`, ctx, { timeout: LIMIT_MS });
  } catch (e) {
    return { error: `${(e as Error).name}: ${(e as Error).message}`, call: () => ({ value: undefined as unknown, timedOut: false, error: 'not run' }) };
  }
  return {
    error: null as string | null,
    call: (expr: string) => {
      try {
        return { value: vm.runInContext(`__probe(${JSON.stringify(expr)})`, ctx, { timeout: LIMIT_MS }) as unknown, timedOut: false, error: null as string | null };
      } catch (e) {
        const msg = (e as Error).message ?? String(e);
        return { value: undefined, timedOut: /timed out/i.test(msg), error: `${(e as Error).name}: ${msg}` };
      }
    },
  };
}

/** What a call returns with this code (or the error text, as the device shows it). */
function value(code: string, call: string): unknown {
  const sb = sandbox(code);
  if (sb.error) return sb.error;
  const r = sb.call(call);
  // Values made inside the sandbox are copied out as plain data.
  return r.error ?? (r.value === undefined ? undefined : JSON.parse(JSON.stringify(r.value)));
}

/** True when the (buggy) code fails at least one check; stops at the first failure, so endless loops cost one limit. */
function catches(code: string, tests: Test[]): boolean {
  const sb = sandbox(code);
  if (sb.error) return true;
  return tests.some((t) => { const r = sb.call(t.call); return r.error !== null || !same(r.value, t.expect); });
}

function runTests(code: string, tests: Test[]) {
  const sb = sandbox(code);
  let timedOut = false;
  const results = tests.map((t) => {
    if (sb.error) return { name: t.name, ok: false, got: sb.error, expected: show(t.expect) };
    const r = sb.call(t.call);
    timedOut ||= r.timedOut;
    return { name: t.name, ok: !r.error && same(r.value, t.expect), got: r.error ?? show(r.value), expected: show(t.expect) };
  });
  return { results, timedOut, error: sb.error };
}

/** Small seeded random numbers, so fresh sets are the same on every machine. */
function rng(seed: number) {
  let a = seed >>> 0;
  const next = () => { a = (a + 0x6d2b79f5) >>> 0; let t = a; t = Math.imul(t ^ (t >>> 15), t | 1); t ^= t + Math.imul(t ^ (t >>> 7), t | 61); return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
  return {
    int: (lo: number, hi: number) => lo + Math.floor(next() * (hi - lo + 1)),
    pick: <T,>(xs: T[]) => xs[Math.floor(next() * xs.length)],
    money: (lo: number, hi: number) => Math.round((lo + next() * (hi - lo)) * 100) / 100,
  };
}

const files = readdirSync(DIR, { recursive: true }).map(String).filter((f) => f.endsWith('.json')).sort();

describe('checking engine: every coding job is proven before it is published', () => {
  it('finds the jobs', () => { expect(files.length).toBeGreaterThanOrEqual(12); });

  for (const file of files) {
    it(file, { timeout: 30_000 }, () => {
      const path = join(DIR, file);
      const job = JSON.parse(readFileSync(path, 'utf8')) as Job;
      const wb = job.content.workbench;
      const fill = (tests: Test[]) => tests.map((t) => ({ ...t, expect: value(wb.solution, t.call) }));

      if (UPDATE) {
        wb.tests = fill(wb.tests);
        wb.hidden = fill(wb.hidden);
        if (job.engine?.fresh) {
          const make = new Function(`return (${job.engine.fresh});`)() as (r: ReturnType<typeof rng>) => { name: string; call: string }[];
          const sets: Test[][] = [];
          for (let seed = 1; sets.length < FRESH_SETS && seed < 40; seed++) {
            const set = fill(make(rng(seed * 7919 + job.code.length)).map((c) => ({ ...c, expect: null })));
            // A fresh set for a fix or review job must still catch the bug; otherwise it teaches nothing.
            if (wb.mode !== 'build' && !catches(wb.starter, set)) continue;
            sets.push(set);
          }
          wb.fresh = sets;
        }
        writeFileSync(path, `${JSON.stringify(job, null, 2)}\n`);
      }

      // The solution passes everything, and every stored expected value is what it really returns.
      for (const set of [wb.tests, wb.hidden, ...(wb.fresh ?? [])]) {
        const run = runTests(wb.solution, set);
        expect(run.error, `${job.code}: the solution does not run`).toBeNull();
        for (const r of run.results) expect(r.ok, `${job.code} "${r.name}": expected ${r.expected}, the solution gives ${r.got}`).toBe(true);
      }
      expect(wb.tests.length, `${job.code}: no visible checks`).toBeGreaterThan(0);
      if (job.engine?.fresh) expect(wb.fresh?.length ?? 0, `${job.code}: no fresh sets (run with UPDATE_WORKBENCH=1)`).toBeGreaterThan(0);

      if (wb.mode !== 'build') {
        expect(catches(wb.starter, [...wb.tests, ...wb.hidden]), `${job.code}: the starting code passes every check, so there is no bug to find`).toBe(true);
      }
      if (wb.mode === 'review') {
        const r = wb.review!;
        const got = String(value(wb.starter, r.predict.call));
        expect(r.predict.options[r.predict.answer], `${job.code}: the marked prediction is not what the code returns (${got})`).toBe(got);
        expect(new Set(r.predict.options).size, `${job.code}: prediction options repeat`).toBe(r.predict.options.length);
        const lines = wb.starter.split('\n').length;
        for (const n of r.issues) expect(n >= 1 && n <= lines, `${job.code}: line ${n} is not in the code`).toBe(true);
      }
      if (wb.preview) expect(String(value(wb.solution, wb.preview.call))).not.toMatch(/Error:/);
      expect(job.outcomes.every((o) => /^[A-Z]{2,5}-(KM|PM|WM)\d{2}-[A-Z]{2,3}\d{2,4}$/.test(o)), `${job.code}: outcome codes`).toBe(true);
    });
  }
});
