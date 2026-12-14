/** P2c: HQ runs a draft C++ job's code and checks on the server's runner (the same runner learners use). */
import type { CodeTest, RunResult } from '../../../sim/desk/code';
import { runFailed, type ServerRun } from '../../../sim/workbench/serverRun';
import type { Workbench } from '@simuwork/core';
import { api } from '../../../lib/api';

export async function runCppForAuthor(code: string, tests: CodeTest[]): Promise<RunResult> {
  try {
    return (await api<{ data: RunResult }>('/platform/code/run', { method: 'POST', body: { language: 'cpp', code, tests } })).data;
  } catch (e) {
    return runFailed(e instanceof Error ? e.message : String(e));
  }
}

/** The Studio preview of a draft C++ job: the same choice of checks as the server makes for a published one. */
export function draftServerRun(wb: Workbench): ServerRun {
  return (code, which, set) => {
    if (which === 'preview') return runCppForAuthor(code, wb.preview ? [{ name: 'preview', call: wb.preview.call, expect: null }] : []);
    const fresh = set >= 0 ? wb.fresh?.[set] : undefined;
    const [visible, hidden] = fresh ? [fresh.slice(0, 3), fresh.slice(3)] : [wb.tests, wb.hidden];
    return runCppForAuthor(code, which === 'all' ? [...visible, ...hidden] : visible);
  };
}
