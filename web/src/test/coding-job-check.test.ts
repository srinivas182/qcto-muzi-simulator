// @vitest-environment node
/**
 * P2a-3: "Check this job" in the coding job form proves a job with the same rules as the checking engine in CI.
 * Every proven job file must pass it, and the usual authoring mistakes must each be caught with a fix to make.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import vm from 'node:vm';
import { execFileSync } from 'node:child_process';
import { loadPyodide } from 'pyodide';
import { beforeAll, describe, expect, it } from 'vitest';
import type { ScenarioContent, Workbench } from '@simuwork/core';
import { notebookCode } from '../sim/workbench/notebookCode';
import { runTests, type CodeTest, type RunResult } from '../sim/desk/code';
import { preparePython, runWithPython, type PyRuntime } from '../sim/workbench/python';
import { asOption, checkJob, fillExpected, fingerprint, parseExpect, readGot, showExpect, withAnswers, type Runner } from '../pages/hq/coding/check';

/** The learner's sandbox, as in the worker, with a time limit (an endless loop is stopped, as on the device). */
const run: Runner = (code: string, tests: CodeTest[]) => {
  const ctx = vm.createContext({ code, tests });
  try {
    return Promise.resolve(vm.runInContext(`(${runTests.toString()})(code, tests)`, ctx, { timeout: 500 }) as RunResult);
  } catch {
    return Promise.resolve({ results: tests.map((t) => ({ name: t.name, ok: false, got: '—', expected: JSON.stringify(t.expect) })), logs: [], error: null, timedOut: true });
  }
};

/** C++ through the server's runner script (P2c). */
const cppRun: Runner = (code, tests) => Promise.resolve(JSON.parse(execFileSync('python3', [join(__dirname, '../../../runner/run.py')], { input: JSON.stringify({ language: 'cpp', code, tests }) }).toString()) as RunResult);

/** Python as in the learner's worker (P2b-1). */
let pyRun: Runner = () => Promise.reject(new Error('Python not loaded'));

const DIR = join(__dirname, '../../../api/database/data/workbench');
const files = readdirSync(DIR, { recursive: true }).map(String).filter((f) => f.endsWith('.json')).sort();
type File = { code: string; content: { workbench: Workbench & { review?: { issues?: number[]; decision?: 'approve' | 'request' } } } };

const fixJob = (): Workbench => ({
  language: 'javascript', mode: 'fix', task: { title: 'Fix the fare.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '', file: 'fare.js',
  starter: 'function fare(n) { return n * 12 + 1; }', solution: 'function fare(n) { return n * 12; }',
  tests: [{ name: 'Two', call: 'fare(2)', expect: 24 }], hidden: [{ name: 'None', call: 'fare(0)', expect: 0 }], hints: [], review: null, preview: null, fresh: [],
});

describe('Check this job', () => {
  beforeAll(async () => {
    const py = (await loadPyodide()) as unknown as PyRuntime;
    preparePython(py);
    pyRun = (code, tests) => Promise.resolve(runWithPython(py, code, tests));
  }, 60_000);

  it('passes every proven job file, JavaScript, Python and C++, as the engine does', { timeout: 120_000 }, async () => {
    expect(files.length).toBeGreaterThanOrEqual(40);
    for (const f of files) {
      const job = JSON.parse(readFileSync(join(DIR, f), 'utf8')) as File;
      const wb = job.content.workbench;
      // A notebook is checked as one program, as the server builds it (P2b-2).
      if (wb.notebook) Object.assign(wb, { starter: notebookCode(wb.notebook.cells, 'source'), solution: notebookCode(wb.notebook.cells, 'solution') });
      const lines = await checkJob(wb, wb.language === 'python' ? pyRun : wb.language === 'cpp' ? cppRun : run);
      expect(lines.filter((l) => !l.ok), `${job.code}`).toEqual([]);
    }
  });

  it('catches a wrong expected value, a starting code with no bug, and a wrong prediction', async () => {
    const wrong = { ...fixJob(), tests: [{ name: 'Two', call: 'fare(2)', expect: 25 }] };
    expect((await checkJob(wrong, run)).find((l) => !l.ok)?.fix).toMatch(/the solution gives 24, the check expects 25/);

    const noBug = { ...fixJob(), starter: 'function fare(n) { return n * 12; }' };
    expect((await checkJob(noBug, run)).find((l) => !l.ok)?.what).toBe('The starting code fails a check.');

    const review: Workbench = { ...fixJob(), mode: 'review', review: {
      title: 'Fare', author: 'Sipho', branch: 'fare', description: '', before: 'function fare(n) { return n; }',
      predict: { question: 'fare(2)?', call: 'fare(2)', options: ['24', '25', '25'], answer: 0 }, issues: [1, 9], decision: 'request' } };
    const fails = (await checkJob(review, run)).filter((l) => !l.ok).map((l) => l.fix);
    expect(fails).toEqual([
      "The branch's code returns 25, not 24. Mark that option, or change the options.",
      'Two options are the same; make each one different.',
      "The branch's code has 1 lines; line 9 is not in it.",
    ]);
  });

  it('catches a Python fix job whose bug no check finds, and fills Python values', async () => {
    const wb: Workbench = { ...fixJob(), language: 'python', file: 'fare.py', starter: 'def fare(n):\n    return n * 12 + (1 if n > 99 else 0)\n',
      solution: 'def fare(n):\n    return n * 12\n', tests: [{ name: 'Two', call: 'fare(2)', expect: null }], hidden: [] };
    const filled = await fillExpected(wb, pyRun);
    expect(filled.wb.tests[0]!.expect).toBe(24);
    expect((await checkJob(filled.wb, pyRun)).find((l) => !l.ok)?.what).toBe('The starting code fails a check.');
  });

  it('fills expected values from the solution, fresh sets included, and reports a call that fails', async () => {
    const wb = { ...fixJob(), tests: [{ name: 'Two', call: 'fare(2)', expect: null }], fresh: [[{ name: 'Five', call: 'fare(5)', expect: null }]] };
    const r = await fillExpected(wb, run);
    expect([r.wb.tests[0]!.expect, r.wb.fresh![0]![0]!.expect, r.errors]).toEqual([24, 60, []]);
    const bad = await fillExpected({ ...wb, tests: [{ name: 'Oops', call: 'nope()', expect: null }] }, run);
    expect(bad.errors[0]).toMatch(/"Oops": the solution fails with ReferenceError/);
    expect(bad.wb.tests[0]!.expect).toBeNull();
  });

  it('a fresh set that no longer catches the bug is flagged', async () => {
    const wb = { ...fixJob(), fresh: [[{ name: 'Zero', call: 'fare(0) * 0', expect: 0 }]] };
    expect((await checkJob(wb, run)).find((l) => !l.ok)?.what).toBe('New data set 1 catches the bug.');
  });

  it('a job reads the same after the server returns its keys in another order', () => {
    const a = { scene: 'code-workbench', workbench: { mode: 'fix', tests: [{ name: 'x', call: 'f()', expect: { a: 1, b: 2 } }] } } as unknown as ScenarioContent;
    const b = { scene: 'code-workbench', workbench: { tests: [{ expect: { b: 2, a: 1 }, call: 'f()', name: 'x' }], mode: 'fix' } } as unknown as ScenarioContent;
    expect(fingerprint(a)).toBe(fingerprint(b));
  });

  it('reads values and authored expectations', () => {
    expect([readGot('"R 12.50"'), readGot('undefined').error, readGot('TypeError: x').error]).toEqual([{ value: 'R 12.50', error: null }, 'returns nothing (undefined)', 'TypeError: x']);
    expect([asOption('"yes"'), asOption('40')]).toEqual(['yes', '40']);
    expect([parseExpect('12.5'), parseExpect('[1, 2]'), parseExpect('"12"'), parseExpect('R 12')]).toEqual([12.5, [1, 2], '12', 'R 12']);
    expect(showExpect('12')).toBe('"12"');
  });

  it('puts a saved review job’s answers back from its steps for the form', () => {
    const job = JSON.parse(readFileSync(join(DIR, 'javascript/JSP-S10.json'), 'utf8')) as File;
    const saved = job.content.workbench;
    const answers = { answer: saved.review!.predict.answer, issues: saved.review!.issues, decision: saved.review!.decision };
    const stripped = { ...saved, review: { ...saved.review!, predict: { ...saved.review!.predict, answer: undefined }, issues: undefined, decision: undefined } };
    const sc = { scene: 'code-workbench', pass_mark: 70, job: null, variants: [], workbench: stripped, steps: [
      { id: 'wbpredict', answers: [String(answers.answer)] }, { id: 'wblines', answers: [answers.issues!.join(',')] }, { id: 'wbdecide', answers: [answers.decision] },
    ] } as unknown as ScenarioContent;
    const back = withAnswers(sc)!.review!;
    expect({ answer: back.predict.answer, issues: back.issues, decision: back.decision }).toEqual(answers);
  });
});
