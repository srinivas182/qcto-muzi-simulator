/**
 * P2b-1: runs Python for the workbench in one warm worker (loading Python takes a moment; each run then takes
 * milliseconds). A run that passes the time limit throws the worker away; the next run starts a new one.
 */
import type { CodeTest, RunResult } from '../desk/code';
import { PYODIDE_VERSION, type CellOutput } from './python';

const LOAD_MS = 90_000;
const RUN_MS = 6_000;
const READY_KEY = `sw.py.${PYODIDE_VERSION}`;

type Pending = (r: RunResult | CellOutput[]) => void;
let worker: Worker | null = null;
let loading: Promise<Worker> | null = null;
let next = 1;
const pending = new Map<number, Pending>();

/** True once this device has downloaded Python (the browser keeps it), so no size notice is needed. */
export function pythonDownloaded(): boolean {
  try { return localStorage.getItem(READY_KEY) === '1'; } catch { return false; }
}

function drop() {
  worker?.terminate();
  worker = null;
  loading = null;
}

/** Starts Python (downloading it the first time). Resolves when it is ready to run code. */
export function startPython(): Promise<Worker> {
  if (loading) return loading;
  loading = new Promise<Worker>((resolve, reject) => {
    const w = new Worker(new URL('./pyWorker.ts', import.meta.url), { type: 'module' });
    const timer = setTimeout(() => { drop(); reject(new Error('Python took too long to start. Check your connection and try again.')); }, LOAD_MS);
    w.onmessage = (e: MessageEvent<{ ready?: boolean; error?: string; id?: number; result?: RunResult | CellOutput[] }>) => {
      if (e.data.ready !== undefined) {
        clearTimeout(timer);
        if (!e.data.ready) { drop(); reject(new Error(e.data.error ?? 'Python could not start.')); return; }
        try { localStorage.setItem(READY_KEY, '1'); } catch { /* private mode */ }
        worker = w;
        resolve(w);
        return;
      }
      const done = e.data.id !== undefined ? pending.get(e.data.id) : undefined;
      if (done && e.data.result) { pending.delete(e.data.id!); done(e.data.result); }
    };
    w.onerror = (e) => { e.preventDefault(); clearTimeout(timer); drop(); reject(new Error(e.message || 'Python could not start.')); };
  });
  return loading;
}

const failed = (tests: CodeTest[], error: string | null, timedOut: boolean): RunResult =>
  ({ results: tests.map((t) => ({ name: t.name, ok: false, got: '—', expected: JSON.stringify(t.expect) })), logs: [], error, timedOut });

/** The same contract as runInWorker for JavaScript. */
export async function runPythonInWorker(code: string, tests: CodeTest[]): Promise<RunResult> {
  let w: Worker;
  try { w = await startPython(); } catch (e) { return failed(tests, e instanceof Error ? e.message : String(e), false); }
  const id = next++;
  return new Promise<RunResult>((resolve) => {
    const timer = setTimeout(() => { pending.delete(id); drop(); resolve(failed(tests, null, true)); }, RUN_MS);
    pending.set(id, (r) => { clearTimeout(timer); resolve(r as RunResult); });
    w.postMessage({ id, code, tests });
  });
}

/** P2b-2: runs notebook cells in order from a clean start, for the output under each cell. */
export async function runNotebookInWorker(cells: string[]): Promise<CellOutput[]> {
  const stopped = (error: string): CellOutput[] => [{ logs: [], value: null, shown: [], error }];
  let w: Worker;
  try { w = await startPython(); } catch (e) { return stopped(e instanceof Error ? e.message : String(e)); }
  const id = next++;
  return new Promise<CellOutput[]>((resolve) => {
    const timer = setTimeout(() => { pending.delete(id); drop(); resolve(stopped('TimeoutError: the code ran too long (an endless loop?)')); }, RUN_MS);
    pending.set(id, (r) => { clearTimeout(timer); resolve(Array.isArray(r) ? r : stopped(r.error ?? 'Error')); });
    w.postMessage({ id, code: '', tests: [], cells });
  });
}
