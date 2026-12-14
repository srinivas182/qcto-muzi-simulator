/// <reference lib="webworker" />
/**
 * P2b-1: the Python worker. Loads Pyodide once from our own server, prepares the harness, then cuts the worker off
 * from the network before any learner code runs. Each message runs one piece of code against its checks.
 */
import type { CodeTest } from '../desk/code';
import { PYODIDE_BASE, preparePython, runWithPython, type PyRuntime } from './python';

type Loader = { loadPyodide: (o: { indexURL: string }) => Promise<PyRuntime> };

const ready = (async () => {
  const mod = (await import(/* @vite-ignore */ `${PYODIDE_BASE}pyodide.mjs`)) as Loader;
  const py = await mod.loadPyodide({ indexURL: PYODIDE_BASE });
  preparePython(py);
  const self_ = self as unknown as Record<string, unknown>;
  for (const k of ['fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource', 'importScripts', 'indexedDB', 'caches', 'BroadcastChannel']) {
    try { self_[k] = undefined; } catch { /* read-only in some browsers */ }
  }
  return py;
})();

ready.then(() => postMessage({ ready: true }), (e: unknown) => postMessage({ ready: false, error: e instanceof Error ? e.message : String(e) }));

self.onmessage = async (e: MessageEvent<{ id: number; code: string; tests: CodeTest[] }>) => {
  const { id, code, tests } = e.data;
  try {
    postMessage({ id, result: runWithPython(await ready, code, tests) });
  } catch (err) {
    postMessage({ id, result: { results: [], logs: [], error: err instanceof Error ? err.message : String(err) } });
  }
};
