/// <reference lib="webworker" />
/**
 * SEC-3: the learner's JavaScript runs here, in a worker file of its own, so only this file is allowed to evaluate code
 * (its response carries a policy with 'unsafe-eval'); the app itself forbids eval. No network, no storage, a time
 * limit set by the page.
 */
import { runTests, type CodeTest } from './code';

const g = self as unknown as Record<string, unknown>;
for (const k of ['fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource', 'importScripts', 'indexedDB', 'caches', 'BroadcastChannel']) {
  try { g[k] = undefined; } catch { /* read-only in some browsers */ }
}
self.onmessage = (e: MessageEvent<{ code: string; tests: CodeTest[] }>) => { self.postMessage(runTests(e.data.code, e.data.tests)); };
