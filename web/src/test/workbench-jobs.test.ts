// @vitest-environment node
/**
 * P2a-2: the checking engine. Proves every coding job before any learner sees it, in CI:
 *  - the reference solution passes every check, hidden checks and every fresh data set;
 *  - a fix or review job's starting code fails at least one check (the bug is real);
 *  - a review job's predicted answer is what the branch's code really returns, and its marked lines exist;
 *  - stored expected values and fresh sets are exactly what the solution gives (no hand-typed answers).
 * `UPDATE_WORKBENCH=1 npx vitest run src/test/workbench-jobs.test.ts` writes the expected values and fresh sets
 * (deterministic: seeded random), the same way UPDATE_SCENES works for scenes.
 * P2b-1: Python jobs run in Pyodide (CPython in WebAssembly) with the learner's own harness (sim/workbench/python.ts).
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import vm from 'node:vm';
import { execFileSync } from 'node:child_process';
import { loadPyodide } from 'pyodide';
import { beforeAll, describe, expect, it } from 'vitest';
import type { NotebookCell } from '@simuwork/core';
import { notebookCode } from '../sim/workbench/notebookCode';
import { preparePython, runNotebookWith, runWithPython, type PyRuntime } from '../sim/workbench/python';

const DIR = join(__dirname, '../../../api/database/data/workbench');
const UPDATE = process.env.UPDATE_WORKBENCH === '1';
const FRESH_SETS = 4;

type Test = { name: string; call: string; expect: unknown };
type Job = {
  code: string; outcomes: string[]; engine?: { fresh?: string };
  content: { workbench: {
    language?: 'javascript' | 'python' | 'cpp'; mode: 'build' | 'fix' | 'review'; notebook?: { cells: NotebookCell[] }; starter: string; solution: string; tests: Test[]; hidden: Test[]; fresh?: Test[][];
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

/** One language's runner, as the checking engine uses it. */
type Runner = {
  value: (code: string, call: string) => unknown;
  catches: (code: string, tests: Test[]) => boolean;
  runTests: (code: string, tests: Test[]) => { results: { name: string; ok: boolean; got: string; expected: string }[]; error: string | null };
  /** How a value is written in this language's code (fresh data). */
  lit: (v: unknown) => string;
};
const JS: Runner = { value, catches, runTests, lit: (v) => JSON.stringify(v) };

let PY: Runner | null = null;
let pyRuntime: PyRuntime | null = null;
/** Python as the learner's device runs it: same Pyodide, same harness, same step limit. */
async function python(): Promise<Runner> {
  const py = (await loadPyodide()) as unknown as PyRuntime;
  preparePython(py);
  pyRuntime = py;
  const run = (code: string, tests: Test[]) => runWithPython(py, code, tests);
  const lit = (v: unknown): string => (v === null ? 'None' : v === true ? 'True' : v === false ? 'False'
    : Array.isArray(v) ? `[${v.map(lit).join(', ')}]`
      : typeof v === 'object' ? `{${Object.entries(v as Record<string, unknown>).map(([k, x]) => `${JSON.stringify(k)}: ${lit(x)}`).join(', ')}}` : JSON.stringify(v));
  return {
    value: (code, call) => {
      const r = run(code, [{ name: 'v', call, expect: null }]);
      if (r.error) return r.error;
      const got = r.results[0]!.got;
      try { return JSON.parse(got) as unknown; } catch { return got; }
    },
    catches: (code, tests) => { const r = run(code, tests); return r.error !== null || !!r.timedOut || r.results.some((x) => !x.ok); },
    runTests: (code, tests) => { const r = run(code, tests); return { results: r.results, error: r.error }; },
    lit,
  };
}

/** P2c: C++ through the server's own runner script (the same code the runner container runs). */
const RUNNER = join(__dirname, '../../../runner/run.py');
function cppRun(code: string, tests: Test[]) {
  const out = execFileSync('python3', [RUNNER], { input: JSON.stringify({ language: 'cpp', code, tests }), maxBuffer: 1 << 22 }).toString();
  return JSON.parse(out) as { results: { name: string; ok: boolean; got: string; expected: string }[]; error: string | null; timedOut: boolean };
}
const CPP: Runner = {
  value: (code, call) => {
    const r = cppRun(code, [{ name: 'v', call, expect: null }]);
    if (r.error) return r.error;
    const got = r.results[0]!.got;
    try { return JSON.parse(got) as unknown; } catch { return got; }
  },
  catches: (code, tests) => { const r = cppRun(code, tests); return r.error !== null || r.timedOut || r.results.some((x) => !x.ok); },
  runTests: (code, tests) => { const r = cppRun(code, tests); return { results: r.results, error: r.error }; },
  lit: (v) => (Array.isArray(v) ? `{${v.map((x) => CPP.lit(x)).join(', ')}}` : JSON.stringify(v)),
};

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
  beforeAll(async () => { if (files.some((f) => /^(python|spatial)/.test(f))) PY = await python(); }, 60_000);
  it('finds the jobs', () => { expect(files.length).toBeGreaterThanOrEqual(40); });

  for (const file of files) {
    it(file, { timeout: 30_000 }, () => {
      const path = join(DIR, file);
      const job = JSON.parse(readFileSync(path, 'utf8')) as Job;
      const wb = job.content.workbench;
      const L = wb.language === 'python' ? PY! : wb.language === 'cpp' ? CPP : JS;
      expect(wb.language ?? 'javascript', `${job.code}: its folder and language agree`).toBe(/^(python|spatial)/.test(file) ? 'python' : file.startsWith('cpp') ? 'cpp' : 'javascript');
      // P2b-2: a notebook's code cells, joined in order, are its starting code and solution (as the server builds them).
      if (wb.notebook) {
        wb.starter = notebookCode(wb.notebook.cells, 'source');
        wb.solution = notebookCode(wb.notebook.cells, 'solution');
      }
      const fill = (tests: Test[]) => tests.map((t) => ({ ...t, expect: L.value(wb.solution, t.call) }));

      if (UPDATE) {
        wb.tests = fill(wb.tests);
        wb.hidden = fill(wb.hidden);
        if (job.engine?.fresh) {
          const make = new Function(`return (${job.engine.fresh});`)() as (r: ReturnType<typeof rng>, lit: Runner['lit']) => { name: string; call: string }[];
          const sets: Test[][] = [];
          for (let seed = 1; sets.length < FRESH_SETS && seed < 40; seed++) {
            const set = fill(make(rng(seed * 7919 + job.code.length), L.lit).map((c) => ({ ...c, expect: null })));
            // A fresh set for a fix or review job must still catch the bug; otherwise it teaches nothing.
            if (wb.mode !== 'build' && !L.catches(wb.starter, set)) continue;
            sets.push(set);
          }
          wb.fresh = sets;
        }
        const saved = wb.notebook ? { ...job, content: { ...job.content, workbench: { ...wb, starter: '', solution: '' } } } : job;
        writeFileSync(path, `${JSON.stringify(saved, null, 2)}\n`);
      }

      // The solution passes everything, and every stored expected value is what it really returns.
      for (const set of [wb.tests, wb.hidden, ...(wb.fresh ?? [])]) {
        const run = L.runTests(wb.solution, set);
        expect(run.error, `${job.code}: the solution does not run`).toBeNull();
        for (const r of run.results) expect(r.ok, `${job.code} "${r.name}": expected ${r.expected}, the solution gives ${r.got}`).toBe(true);
      }
      expect(wb.tests.length, `${job.code}: no visible checks`).toBeGreaterThan(0);
      if (job.engine?.fresh) expect(wb.fresh?.length ?? 0, `${job.code}: no fresh sets (run with UPDATE_WORKBENCH=1)`).toBeGreaterThan(0);

      if (wb.mode !== 'build') {
        expect(L.catches(wb.starter, [...wb.tests, ...wb.hidden]), `${job.code}: the starting code passes every check, so there is no bug to find`).toBe(true);
      }
      if (wb.mode === 'review') {
        const r = wb.review!;
        const got = String(L.value(wb.starter, r.predict.call));
        expect(r.predict.options[r.predict.answer], `${job.code}: the marked prediction is not what the code returns (${got})`).toBe(got);
        expect(new Set(r.predict.options).size, `${job.code}: prediction options repeat`).toBe(r.predict.options.length);
        const lines = wb.starter.split('\n').length;
        for (const n of r.issues) expect(n >= 1 && n <= lines, `${job.code}: line ${n} is not in the code`).toBe(true);
      }
      if (wb.preview) expect(String(L.value(wb.solution, wb.preview.call))).not.toMatch(/Error:/);
      // A notebook runs cell by cell without an error, with the reference solution in the learner's cells.
      if (wb.notebook) {
        const cells = wb.notebook.cells.flatMap((c) => (c.kind === 'code' ? [c.edit ? c.solution ?? '' : c.source] : []));
        const out = runNotebookWith(pyRuntime!, cells);
        expect(out.map((o) => o.error).filter(Boolean), `${job.code}: a cell fails with the solution`).toEqual([]);
        expect(out.length, `${job.code}: every cell runs`).toBe(cells.length);
      }
      expect(job.outcomes.every((o) => /^[A-Z]{2,5}-(KM|PM|WM)\d{2}-[A-Z]{2,3}\d{2,4}$/.test(o)), `${job.code}: outcome codes`).toBe(true);
    });
  }
});
