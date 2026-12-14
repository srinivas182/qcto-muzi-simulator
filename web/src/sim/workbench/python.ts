/**
 * P2b-1: Python on the workbench. The harness is Python source run by Pyodide (CPython in WebAssembly). The same
 * harness runs in the learner's worker, in the HQ "Check this job" and in the checking engine in CI, so a job behaves
 * the same everywhere.
 *
 * Each run gets a fresh namespace. An endless loop is stopped by a step limit counted on the learner's own lines
 * (the same on every device and in CI); the worker also has a time limit as a backstop.
 */
import type { CodeTest, RunResult, TestResult } from '../desk/code';
import harness from './harness.py?raw';

export const PYODIDE_VERSION = '314.0.8';
/** Served from our own server, never a third-party CDN (POPIA), under a versioned path the browser keeps for good. */
export const PYODIDE_BASE = `/pyodide/${PYODIDE_VERSION}/`;
/** What a learner downloads once (gzip), shown before the first download. */
export const PYODIDE_MB = 6.4;
export const PY_STEP_LIMIT = 300_000;

/** Defines __sw_run(code, tests_json) -> JSON text: each call's value as JSON (or its error), the printed lines. */
export const PY_HARNESS = harness;

/** Blocks the learner's code from reaching the page or the network through Pyodide's bridge to JavaScript. */
export const PY_LOCKDOWN = String.raw`
import sys
for _m in ("js", "pyodide_js", "pyodide.ffi", "pyodide.http", "micropip"):
    sys.modules[_m] = None
`;

type Raw = { results: { got: string | null; error: string | null }[]; logs: string[]; error: string | null };

const show = (v: unknown): string => {
  if (v === undefined) return 'undefined';
  if (typeof v === 'number' && !Number.isFinite(v)) return String(v);
  try { return JSON.stringify(v) ?? String(v); } catch { return String(v); }
};
/** The same comparison as JavaScript jobs (sim/desk/code.ts): numbers within 1e-9, everything else as JSON. */
const same = (a: unknown, b: unknown): boolean =>
  typeof a === 'number' && typeof b === 'number' ? Math.abs(a - b) < 1e-9 || (Number.isNaN(a) && Number.isNaN(b)) : show(a) === show(b);
const parse = (got: string): unknown => {
  if (got === 'NaN') return NaN;
  if (got === 'Infinity') return Infinity;
  if (got === '-Infinity') return -Infinity;
  return JSON.parse(got) as unknown;
};

/** The harness's answer as the workbench's RunResult. `got` is JSON of the value, or the error text. */
export function toRunResult(rawJson: string, tests: CodeTest[]): RunResult {
  const raw = JSON.parse(rawJson) as Raw;
  const results: TestResult[] = tests.map((t, i) => {
    const r = raw.results[i];
    if (!r || r.got === null) return { name: t.name, ok: false, got: raw.error ? '—' : (r?.error ?? 'not run'), expected: show(t.expect) };
    const value = parse(r.got);
    return { name: t.name, ok: same(value, t.expect), got: show(value), expected: show(t.expect) };
  });
  const timedOut = raw.error?.startsWith('TimeoutError') || raw.results.some((r) => r.error?.startsWith('TimeoutError'));
  return { results, logs: raw.logs, error: raw.error, timedOut };
}

/** Anything that can run Python: Pyodide in a worker, or in Node for the checking engine. */
export interface PyRuntime { runPython: (code: string) => unknown; globals: { get: (name: string) => unknown } }

/** Prepares a freshly loaded Pyodide: the harness, then the lockdown. */
export function preparePython(py: PyRuntime): void {
  py.runPython(PY_HARNESS);
  py.runPython(PY_LOCKDOWN);
}

/** Runs the learner's code and the checks with a prepared Pyodide. */
export function runWithPython(py: PyRuntime, code: string, tests: CodeTest[]): RunResult {
  const run = py.globals.get('__sw_run') as (code: string, tests: string) => string;
  return toRunResult(run(code, JSON.stringify(tests.map((t) => ({ call: t.call })))), tests);
}

/** P2b-2: what one notebook cell gave: printed lines, the value of its last line, tables and plans, or an error. */
export interface CellOutput {
  logs: string[];
  value: string | null;
  shown: ({ kind: 'table'; headers: string[] | null; rows: unknown[][] } | { kind: 'plot'; title: string | null; points: [string, number, number][]; lines: [string, string][] })[];
  error: string | null;
}

/** Runs notebook cells in order from a clean start; stops at the first cell with an error. */
export function runNotebookWith(py: PyRuntime, cells: string[]): CellOutput[] {
  const run = py.globals.get('__sw_notebook') as (cells: string) => string;
  return JSON.parse(run(JSON.stringify(cells))) as CellOutput[];
}
