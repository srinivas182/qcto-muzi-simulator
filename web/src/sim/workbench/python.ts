/**
 * P2b-1: Python on the workbench. The harness is Python source run by Pyodide (CPython in WebAssembly). The same
 * harness runs in the learner's worker, in the HQ "Check this job" and in the checking engine in CI, so a job behaves
 * the same everywhere.
 *
 * Each run gets a fresh namespace. An endless loop is stopped by a step limit counted on the learner's own lines
 * (the same on every device and in CI); the worker also has a time limit as a backstop.
 */
import type { CodeTest, RunResult, TestResult } from '../desk/code';

export const PYODIDE_VERSION = '314.0.8';
/** Served from our own server, never a third-party CDN (POPIA), under a versioned path the browser keeps for good. */
export const PYODIDE_BASE = `/pyodide/${PYODIDE_VERSION}/`;
/** What a learner downloads once (gzip), shown before the first download. */
export const PYODIDE_MB = 6.4;
export const PY_STEP_LIMIT = 300_000;

/** Defines __sw_run(code, tests_json) -> JSON text: each call's value as JSON (or its error), the printed lines. */
export const PY_HARNESS = String.raw`
import sys, io, json, builtins

class SWStepLimit(BaseException):
    pass

def __sw_json(v):
    def default(o):
        if isinstance(o, (set, frozenset)):
            try:
                return sorted(o)
            except TypeError:
                return list(o)
        return repr(o)
    return json.dumps(v, default=default)

def __sw_error(e, steps):
    if isinstance(e, SWStepLimit):
        return "TimeoutError: the code ran too long (an endless loop?)"
    line = None
    tb = e.__traceback__
    while tb is not None:
        if tb.tb_frame.f_code.co_filename == "main.py":
            line = tb.tb_lineno
        tb = tb.tb_next
    if isinstance(e, SyntaxError) and e.filename == "main.py":
        line = e.lineno
    text = type(e).__name__ + ": " + (e.msg if isinstance(e, SyntaxError) else str(e))
    return text + (" (line %d)" % line if line else "")

def __sw_run(code, tests_json, limit=${PY_STEP_LIMIT}):
    tests = json.loads(tests_json)
    out = io.StringIO()
    steps = [0]
    def local(frame, event, arg):
        if event == "line":
            steps[0] += 1
            if steps[0] > limit:
                raise SWStepLimit()
        return local
    def tracer(frame, event, arg):
        return local if frame.f_code.co_filename == "main.py" else None
    def no_input(*a):
        raise RuntimeError("input() is not used here: the checks pass values to your function")
    ns = {"__name__": "__main__", "input": no_input}
    result = {"results": [], "logs": [], "error": None}
    old = sys.stdout
    sys.stdout = out
    try:
        try:
            compiled = compile(code, "main.py", "exec")
            sys.settrace(tracer)
            try:
                exec(compiled, ns)
            finally:
                sys.settrace(None)
        except BaseException as e:
            result["error"] = __sw_error(e, steps)
        for t in tests:
            if result["error"] is not None:
                result["results"].append({"got": None, "error": "not run"})
                continue
            steps[0] = 0
            sys.settrace(tracer)
            try:
                v = eval(compile(t["call"], "check", "eval"), ns)
                sys.settrace(None)
                result["results"].append({"got": __sw_json(v), "error": None})
            except BaseException as e:
                sys.settrace(None)
                result["results"].append({"got": None, "error": __sw_error(e, steps)})
    finally:
        sys.settrace(None)
        sys.stdout = old
    result["logs"] = [l[:300] for l in out.getvalue().splitlines()[:50]]
    return json.dumps(result)
`;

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
