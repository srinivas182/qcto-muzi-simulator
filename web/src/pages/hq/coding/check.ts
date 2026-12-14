/**
 * P2a-3: "Check this job" and "Fill expected values from the solution" for the coding job form. The same proofs as
 * the checking engine in CI (src/test/workbench-jobs.test.ts), run through the learner's sandbox (a throw-away Web
 * Worker with a time limit), so what the author proves is what the learner's device will do.
 */
import type { ScenarioContent, Workbench, WorkbenchTest } from '@simuwork/core';
import { MAX_CODE, type CodeTest, type RunResult } from '../../../sim/desk/code';

export type Runner = (code: string, tests: CodeTest[]) => Promise<RunResult>;

/** One line of the check's checklist: what was proved, or what to fix. */
export interface CheckLine { ok: boolean; what: string; fix?: string }

const NON_JSON = new Set(['undefined', 'NaN', 'Infinity', '-Infinity']);

/** The value a run printed for one call, or an error text. `got` is JSON of the value unless the call threw. */
export function readGot(got: string): { value: unknown; error: string | null } {
  if (NON_JSON.has(got)) return { value: undefined, error: got === 'undefined' ? 'returns nothing (undefined)' : `returns ${got}` };
  try { return { value: JSON.parse(got) as unknown, error: null }; } catch { return { value: undefined, error: got }; }
}

/** How a value reads in the prediction options (a text without its quotes, as the engine compares it). */
export const asOption = (got: string): string => { const r = readGot(got); return r.error === null && typeof r.value === 'string' ? r.value : got; };

/** Expected values as the author types them: JSON when it parses (numbers, lists, "text"), otherwise the text itself. */
export function parseExpect(text: string): unknown {
  const t = text.trim();
  if (t === '') return '';
  try { return JSON.parse(t) as unknown; } catch { return text; }
}
export const showExpect = (v: unknown): string => (v === undefined ? '' : JSON.stringify(v));

/**
 * The job as the form edits it. A saved review job keeps its answers only in the scored steps (so learners never
 * get them in the workbench); the form puts them back on the review so the author can see and change them.
 */
export function withAnswers(sc: ScenarioContent): Workbench | null {
  const wb = sc.workbench;
  if (!wb) return null;
  if (wb.mode !== 'review' || !wb.review) return wb;
  const ans = (id: string) => (sc.steps.find((s) => s.id === id) as { answers?: string[] } | undefined)?.answers?.[0];
  const r = wb.review;
  const lines = r.issues ?? (ans('wblines') ?? '').split(',').map(Number).filter((n) => n >= 1);
  const decision = r.decision ?? (ans('wbdecide') === 'approve' ? 'approve' : 'request');
  const answer = r.predict.answer ?? Number(ans('wbpredict') ?? 0);
  return { ...wb, review: { ...r, issues: lines, decision, predict: { ...r.predict, answer: Number.isInteger(answer) && answer >= 0 ? answer : 0 } } };
}

const all = (wb: Workbench): WorkbenchTest[][] => [wb.tests, wb.hidden, ...(wb.fresh ?? [])];

/** Runs the reference solution and writes every expected value from what it returns. */
export async function fillExpected(wb: Workbench, run: Runner): Promise<{ wb: Workbench; errors: string[] }> {
  const errors: string[] = [];
  const fill = async (tests: WorkbenchTest[], where: string): Promise<WorkbenchTest[]> => {
    if (tests.length === 0) return tests;
    const r = await run(wb.solution ?? '', tests.map((t) => ({ name: t.name, call: t.call, expect: null })));
    if (r.error) { errors.push(`The solution does not run: ${r.error}`); return tests; }
    if (r.timedOut) { errors.push(`${where}: the solution did not finish in time (an endless loop?).`); return tests; }
    return tests.map((t, i) => {
      const got = readGot(r.results[i]?.got ?? 'undefined');
      if (got.error !== null) { errors.push(`${where}, "${t.name || t.call}": the solution ${got.error.startsWith('returns') ? got.error : `fails with ${got.error}`}.`); return t; }
      return { ...t, expect: got.value };
    });
  };
  const tests = await fill(wb.tests, 'Visible checks');
  const hidden = await fill(wb.hidden, 'Hidden checks');
  const fresh: WorkbenchTest[][] = [];
  for (const [i, set] of (wb.fresh ?? []).entries()) fresh.push(await fill(set, `New data set ${i + 1}`));
  return { wb: { ...wb, tests, hidden, fresh }, errors: [...new Set(errors)] };
}

/** True when the code fails at least one of these checks (an error or an endless loop counts as failing). */
async function catches(run: Runner, code: string, tests: WorkbenchTest[]): Promise<boolean> {
  if (tests.length === 0) return false;
  const r = await run(code, tests);
  return r.error !== null || !!r.timedOut || r.results.some((x) => !x.ok);
}

/** The checking engine's proofs, one checklist line each. The job may be published only when every line is ok. */
export async function checkJob(wb: Workbench, run: Runner): Promise<CheckLine[]> {
  const out: CheckLine[] = [];
  const solution = wb.solution ?? '';
  const size = Math.max(solution.length, wb.starter.length);
  if (size > MAX_CODE) out.push({ ok: false, what: 'The code fits the workbench.', fix: `Keep the starting code and the solution under ${MAX_CODE} characters.` });
  if (solution.trim() === '') return [...out, { ok: false, what: 'The reference solution runs.', fix: 'Write the reference solution first.' }];
  out.push(wb.tests.length > 0 ? { ok: true, what: `${wb.tests.length} visible check${wb.tests.length === 1 ? '' : 's'}.` } : { ok: false, what: 'Learners can see at least one check.', fix: 'Add a visible check.' });

  // The solution passes everything, and every stored expected value is what it really returns.
  const sets = all(wb);
  const names = ['visible checks', 'hidden checks', ...(wb.fresh ?? []).map((_, i) => `new data set ${i + 1}`)];
  let solved = true;
  for (const [i, set] of sets.entries()) {
    if (set.length === 0) continue;
    const r = await run(solution, set);
    const bad = r.results.filter((x) => !x.ok);
    if (r.error || r.timedOut || bad.length > 0) {
      solved = false;
      const first = bad[0];
      out.push({ ok: false, what: `The solution passes the ${names[i]}.`,
        fix: r.error ? `The solution does not run: ${r.error}` : r.timedOut ? 'The solution did not finish in time.'
          : `"${first!.name}": the solution gives ${first!.got}, the check expects ${first!.expected}. Use "Fill expected values from the solution", or fix the solution.` });
    }
  }
  if (solved) out.push({ ok: true, what: `The solution passes all ${sets.reduce((n, s) => n + s.length, 0)} checks, hidden ones and new data included.` });

  if (wb.mode !== 'build') {
    const bug = await catches(run, wb.starter, [...wb.tests, ...wb.hidden]);
    out.push(bug ? { ok: true, what: 'The starting code fails a check: the bug is real.' }
      : { ok: false, what: 'The starting code fails a check.', fix: 'The starting code passes every check, so there is nothing to find. Add a check that catches the bug.' });
    for (const [i, set] of (wb.fresh ?? []).entries()) {
      if (!(await catches(run, wb.starter, set))) out.push({ ok: false, what: `New data set ${i + 1} catches the bug.`, fix: 'Change its data so the starting code fails at least one of its checks, or remove the set.' });
    }
  }

  if (wb.mode === 'review' && wb.review) {
    const p = wb.review.predict;
    const r = await run(wb.starter, [{ name: 'predict', call: p.call, expect: null }]);
    const got = r.error ? r.error : r.timedOut ? 'nothing (it did not finish)' : asOption(r.results[0]?.got ?? 'undefined');
    const marked = p.options[p.answer ?? -1];
    out.push(marked !== undefined && marked === got ? { ok: true, what: `The marked prediction is what the branch's code returns (${got}).` }
      : { ok: false, what: 'The marked prediction is right.', fix: `The branch's code returns ${got}${marked !== undefined ? `, not ${marked}` : ''}. Mark that option, or change the options.` });
    if (new Set(p.options).size !== p.options.length) out.push({ ok: false, what: 'The prediction options differ.', fix: 'Two options are the same; make each one different.' });
    const lines = wb.starter.split('\n').length;
    const outside = (wb.review.issues ?? []).filter((n) => n < 1 || n > lines);
    if (outside.length > 0) out.push({ ok: false, what: 'The marked lines are in the code.', fix: `The branch's code has ${lines} lines; line ${outside.join(', ')} is not in it.` });
  }

  if (wb.preview) {
    const r = await run(solution, [{ name: 'preview', call: wb.preview.call, expect: null }]);
    const got = r.error ?? (r.timedOut ? 'did not finish' : readGot(r.results[0]?.got ?? 'undefined').error);
    out.push(got === null ? { ok: true, what: 'The preview runs with the solution.' } : { ok: false, what: 'The preview runs.', fix: `With the solution, the preview's call ${got.startsWith('returns') ? got : `fails: ${got}`}.` });
  }
  return out;
}

/** Keys in a fixed order: the server returns the same job with its keys in another order after a save. */
const canonical = (v: unknown): unknown => (Array.isArray(v) ? v.map(canonical)
  : v !== null && typeof v === 'object' ? Object.fromEntries(Object.keys(v).sort().map((k) => [k, canonical((v as Record<string, unknown>)[k])])) : v);

/** The job exactly as checked, so the form knows when an edit needs another check. */
export const fingerprint = (sc: ScenarioContent): string => JSON.stringify(canonical([sc.workbench, sc.outcome ?? null]));
