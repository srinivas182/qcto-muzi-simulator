/**
 * Code editor block (Sprint 11.1): the learner's JavaScript runs against tests in a sandboxed Web Worker (no page,
 * no network, a time limit). `runTests` is self-contained on purpose: its source is what runs inside the worker,
 * and the same function is unit-tested directly.
 */
export interface CodeTest { name: string; call: string; expect: unknown }
export interface TestResult { name: string; ok: boolean; got: string; expected: string }
export interface RunResult { results: TestResult[]; logs: string[]; error: string | null; timedOut?: boolean }

export const MAX_CODE = 4000;
export const TIME_LIMIT_MS = 2000;

export function runTests(code: string, tests: CodeTest[]): RunResult {
  const show = (v: unknown): string => {
    if (v === undefined) return 'undefined';
    if (typeof v === 'number' && !Number.isFinite(v)) return String(v);
    try { return JSON.stringify(v) ?? String(v); } catch { return String(v); }
  };
  const same = (a: unknown, b: unknown): boolean => {
    if (typeof a === 'number' && typeof b === 'number') return Math.abs(a - b) < 1e-9 || (Number.isNaN(a) && Number.isNaN(b));
    return show(a) === show(b);
  };
  const logs: string[] = [];
  const fakeConsole = { log: (...a: unknown[]) => { if (logs.length < 50) logs.push(a.map((x) => (typeof x === 'string' ? x : show(x))).join(' ').slice(0, 300)); } };
  let probe: (expr: string) => unknown;
  try {
    // The learner's declarations live inside this function; the returned probe evaluates each test call in that scope.
    probe = new Function('console', `"use strict";\n${code}\n;return function (__expr) { return eval(__expr); };`)(fakeConsole) as (expr: string) => unknown;
  } catch (e) {
    return { results: tests.map((t) => ({ name: t.name, ok: false, got: '—', expected: show(t.expect) })), logs, error: e instanceof Error ? `${e.name}: ${e.message}` : String(e) };
  }
  const results = tests.map((t) => {
    try {
      const got = probe(t.call);
      return { name: t.name, ok: same(got, t.expect), got: show(got), expected: show(t.expect) };
    } catch (e) {
      return { name: t.name, ok: false, got: e instanceof Error ? `${e.name}: ${e.message}` : String(e), expected: show(t.expect) };
    }
  });
  return { results, logs, error: null };
}

/** What Submit sends to the scenario: "pass" when every test passes, else how many did. */
export const verdict = (r: RunResult): string => {
  const ok = r.results.filter((x) => x.ok).length;
  return r.error === null && !r.timedOut && ok === r.results.length && r.results.length > 0 ? 'pass' : `fail:${ok}/${r.results.length}`;
};

const WORKER = `"use strict";
for (const k of ['fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource', 'importScripts', 'indexedDB', 'caches', 'BroadcastChannel']) { try { self[k] = undefined; } catch (e) {} }
const runTests = ${runTests.toString()};
self.onmessage = (e) => { self.postMessage(runTests(e.data.code, e.data.tests)); };`;

/** Run in a fresh worker that is thrown away afterwards; an endless loop is stopped after the time limit. */
export function runInWorker(code: string, tests: CodeTest[]): Promise<RunResult> {
  return new Promise((done) => {
    const url = URL.createObjectURL(new Blob([WORKER], { type: 'text/javascript' }));
    const w = new Worker(url);
    const finish = (r: RunResult) => { clearTimeout(timer); w.terminate(); URL.revokeObjectURL(url); done(r); };
    const timer = setTimeout(() => finish({ results: tests.map((t) => ({ name: t.name, ok: false, got: '—', expected: JSON.stringify(t.expect) })), logs: [], error: null, timedOut: true }), TIME_LIMIT_MS);
    w.onmessage = (e: MessageEvent<RunResult>) => finish(e.data);
    w.onerror = (e) => { e.preventDefault(); finish({ results: [], logs: [], error: e.message || 'Error' }); };
    w.postMessage({ code: code.slice(0, MAX_CODE), tests });
  });
}

/** Editor helpers: indent after an opening bracket, and outdent a closing one. */
export function newlineIndent(before: string): string {
  const line = before.slice(before.lastIndexOf('\n') + 1);
  const indent = /^\s*/.exec(line)![0];
  return '\n' + indent + (/[{[(]\s*$/.test(line) ? '  ' : '');
}

export const PAIRS: Record<string, string> = { '(': ')', '{': '}', '[': ']', '"': '"', "'": "'", '`': '`' };
