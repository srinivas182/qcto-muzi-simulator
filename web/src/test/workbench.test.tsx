import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { scoreRun, type ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { runTests, type RunResult } from '../sim/desk/code';
import { coach, coachCpp, coachPy, lineOf, lineOfCpp, lineOfPy } from '../sim/workbench/coach';

/** P2a-1: the coding workbench (Srini, 14 Dec 2026). */
describe('common-mistake coach', () => {
  const tags = (code: string, tests: { name: string; call: string; expect: unknown }[]) => coach(code, runTests(code, tests));

  it('names the mistake a learner made, in order of usefulness', () => {
    const vat = [{ name: 'total', call: 'total([{ p: 18.5, q: 2 }])', expect: 42.55 }];
    expect(tags('function total(xs) { let s = 0; for (const x of xs) s += x.p * x.q; return (s * 1.15).toFixed(2); }', vat)).toEqual(['text-not-number']);
    expect(tags('function total(xs) { let s = 0; for (const x of xs) s += x.p * x.q; s * 1.15; }', vat)).toEqual(['no-return']);
    expect(tags('function add(a, b) { return a + b; }', [{ name: 'add', call: 'add("2", "3")', expect: 5 }])).toEqual(['joined-text']);
    expect(tags('function f(xs) { let n = 0; for (let i = 0; i <= xs.length; i++) { if (xs[i].ok) n++; } return n; }', [{ name: 'f', call: 'f([{ ok: true }])', expect: 1 }])).toEqual(['off-by-one']);
    expect(tags('function f(x) { if (x = 3) { return "three"; } return "other"; }', [{ name: 'f', call: 'f(4)', expect: 'other' }])).toEqual(['assign-in-if']);
    expect(tags('function f() { return totl; }', [{ name: 'f', call: 'f()', expect: 1 }])).toEqual(['not-defined']);
    expect(tags('function f() { return 2; }', [{ name: 'f', call: 'f()', expect: 3 }])).toEqual(['wrong-value']);
    // Text in strings and comments is not mistaken for code; nothing is said when every check passes.
    expect(tags('// if (a = b) is wrong\nfunction f() { return "x == y"; }', [{ name: 'f', call: 'f()', expect: 'x == y' }])).toEqual([]);
  });

  it('points at the line to look at', () => {
    expect(lineOf('let a = 1;\nreturn a.toFixed(2);', 'text-not-number')).toBe(2);
    expect(lineOf('function f(xs) {\n  for (let i = 0; i <= xs.length; i++) {}\n}', 'off-by-one')).toBe(2);
    expect(lineOf('let a = 1;', 'wrong-value')).toBeNull();
  });
});

describe('workbench job', () => {
  const content = {
    scene: 'code-workbench', pass_mark: 70, job: null, variants: [],
    steps: [
      { id: 'wbcode', type: 'type', target: 'code', prompt: 'Fix it.', answers: ['pass'], hints: ['Look at the loop.'], why: '', outcome: 'JSP-PM02-PA0501', lesson: null, critical: false, only: [], sets: {}, wrong: [] },
      { id: 'wbwhy', type: 'type', target: 'why', prompt: 'Why?', answers: ['*'], hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] },
    ],
    workbench: {
      language: 'javascript', mode: 'fix', file: 'rank.js', task: { title: 'countFull(taxis) crashes. Find the bug and fix it.', detail: 'Change as little as you can', lines: '4–8' },
      ticket: { from: 'Bongani Zulu', role: 'Rank marshal', text: 'The board shows an error.' }, requirements: ['Return how many taxis are full.'], example: '', topic: 'for loops (PA0501)',
      starter: 'function countFull(t) { return 0; }', tests: [{ name: 'Empty rank', call: 'countFull([])', expect: 0 }], hidden: [], hints: ['Look at the loop.'],
    },
  } as unknown as ScenarioContent;

  it('shows the task pinned above the code, the job, and the checks', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('YOUR TASK · FIX THE CODE')).toBeInTheDocument();
    expect(screen.getByText('countFull(taxis) crashes. Find the bug and fix it.')).toBeInTheDocument();
    expect(screen.getByText(/Look at lines 4–8/)).toBeInTheDocument();
    expect(screen.getByText('“The board shows an error.”')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /Submit fix/ }).length).toBeGreaterThan(0);
    expect(screen.getAllByRole('button', { name: /Hint/ }).length).toBeGreaterThan(0); // practice: hints on
  });

  it('a real job hides hints and the coach', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="job" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    await screen.findByText('YOUR TASK · FIX THE CODE');
    expect(screen.queryByRole('button', { name: /Hint/ })).toBeNull();
  });

  it('is scored on the device exactly as on the server: pass, then the learner\'s own explanation', () => {
    const events = [
      { step: 'wbcode', action: 'type' as const, value: 'code=fail:0/1:off-by-one', t: 5 },
      { step: 'wbcode', action: 'type' as const, value: 'code=pass', t: 30 },
      { step: 'wbwhy', action: 'type' as const, value: 'why=too short', t: 40 },
      { step: 'wbwhy', action: 'type' as const, value: 'why=The loop went one past the last taxi.', t: 50 },
    ];
    const score = scoreRun(content, events, 'practice');
    expect(score.completed).toBe(true);
    expect(score.passed).toBe(true);
    expect(score.score).toBeLessThan(100);
  });
});

describe('P2a-2: review, preview and fresh practice', () => {
  it('diffs a pull request by line, numbering the new code', async () => {
    const { diffLines } = await import('../sim/workbench/diff');
    const rows = diffLines('a\nb\nc\n', 'a\nB\nc\nd\n');
    expect(rows.map((r) => `${r.kind}:${r.line ?? '-'}:${r.text}`)).toEqual(['same:1:a', 'del:-:b', 'add:2:B', 'same:3:c', 'add:4:d']);
  });

  const review = {
    scene: 'code-workbench', pass_mark: 70, job: null, variants: [],
    steps: ['predict', 'lines', 'decision', 'why'].map((target, i) => ({ id: `wb${target}`, type: 'type', target, prompt: target, answers: [['1', '6', 'request', '*'][i]!], hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] })),
    workbench: {
      language: 'javascript', mode: 'review', file: 'delivery.js', task: { title: 'Review the pull request.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: 'switch (PA0806)',
      starter: "function fee(z) {\n  let f = 60;\n  switch (z) {\n    case 'A':\n      f = 25;\n    case 'B':\n      f = 40;\n      break;\n  }\n  return f;\n}\n",
      tests: [{ name: 'A costs 25', call: "fee('A')", expect: 25 }], hidden: [], hints: [], fresh: [],
      review: { title: 'Use switch for zones', author: 'Musa', branch: 'switch-zones', description: 'Same behaviour, easier to read.', before: "function fee(z) {\n  return z === 'A' ? 25 : z === 'B' ? 40 : 60;\n}\n",
        predict: { question: "What does fee('A') return?", call: "fee('A')", options: ['25', '40', '60'] } },
      preview: { kind: 'board', title: 'Zone A fee', call: "fee('A')", lines: [] },
    },
  } as unknown as ScenarioContent;

  it('reviews step by step: predict before running, then mark lines, decide and comment', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const onMove = vi.fn();
    render(<I18nProvider><SimRunner content={review} mode="practice" customer={null} onMove={onMove} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText('YOUR TASK · REVIEW THE PULL REQUEST')).toBeInTheDocument();
    expect(screen.getAllByText('Use switch for zones').length).toBeGreaterThan(0);
    // Predict first: running the branch waits for the prediction.
    for (const b of screen.getAllByRole('button', { name: 'Run the branch' })) expect(b).toBeDisabled();
    fireEvent.click(screen.getAllByRole('radio', { name: '25' })[0]!);
    fireEvent.click(screen.getAllByRole('button', { name: 'Lock in my prediction' })[0]!);
    expect(await screen.findByRole('alert')).toHaveTextContent(/Not quite/); // a wrong prediction is a mistake, not the answer
    fireEvent.click(screen.getAllByRole('radio', { name: '40' })[0]!);
    fireEvent.click(screen.getAllByRole('button', { name: 'Lock in my prediction' })[0]!);
    expect(await screen.findAllByRole('button', { name: 'Mark line 6' })).not.toHaveLength(0);
  });

  it('offers new data in practice when a job has fresh sets', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const withFresh = {
      scene: 'code-workbench', pass_mark: 70, job: null, variants: [],
      steps: [{ id: 'wbcode', type: 'type', target: 'code', prompt: 'Build it.', answers: ['pass'], hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] }],
      workbench: { language: 'javascript', mode: 'build', file: 'rank.js', task: { title: 'Count the full taxis.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '',
        starter: 'function countFull(t) {}', tests: [{ name: 'Empty rank', call: 'countFull([])', expect: 0 }], hidden: [], hints: [], fresh: [[{ name: 'Rank 1', call: 'countFull([])', expect: 0 }]] },
    } as unknown as ScenarioContent;
    render(<I18nProvider><SimRunner content={withFresh} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    expect((await screen.findAllByRole('button', { name: /New data/ })).length).toBeGreaterThan(0);
  });
});

/** P2b-1: Python on the workbench. */
describe('Python workbench', () => {
  const py = (_code: string, results: { got: string; ok?: boolean; expected?: string }[], extra: Partial<RunResult> = {}): RunResult =>
    ({ results: results.map((r, i) => ({ name: `c${i}`, ok: r.ok ?? false, got: r.got, expected: r.expected ?? '1' })), logs: [], error: null, ...extra });

  it('names the common Python mistakes and the line to look at', () => {
    expect(coachPy('def f(x):\n    if x = 3:\n        return 1\n', py('', [], { error: "SyntaxError: invalid syntax (line 2)" }))).toEqual(['py-assign-in-if']);
    expect(coachPy('def f():\nreturn 1\n', py('', [], { error: 'IndentationError: expected an indented block (line 2)' }))).toEqual(['py-indent']);
    expect(coachPy('def f(q):\n    return "R" + q\n', py('', [{ got: 'TypeError: can only concatenate str (not "int") to str (line 2)' }]))).toEqual(['py-str-int']);
    expect(coachPy('def f(n):\n    print(n)\n', py('', [{ got: 'null', expected: '3' }]))).toEqual(['py-no-return']);
    expect(coachPy('def f(n):\n    return n / 15\n', py('', [{ got: '2.4', expected: '3' }]))).toEqual(['py-int-div']);
    expect(coachPy('def f(n):\n    return str(n)\n', py('', [{ got: '"3"', expected: '3' }]))).toEqual(['py-text-not-number']);
    expect(coachPy('def f(xs):\n    for x in xs:\n        if x < 0:\n            xs.remove(x)\n    return xs\n', py('', [{ got: '[-1]', expected: '[]' }]))).toEqual(['py-mutate-loop']);
    expect(coachPy('x', py('', [{ got: 'TimeoutError: the code ran too long (an endless loop?)' }], { timedOut: true }))[0]).toBe('endless-loop');
    expect(coachPy('def f():\n    return 1\n', py('', [{ got: '1', ok: true }]))).toEqual([]);
    expect(lineOfPy('a = 1\nb = a + "x"\n', 'py-str-int', py('', [{ got: 'TypeError: unsupported operand (line 2)' }]))).toBe(2);
    expect(lineOfPy('def f(n):\n    return n / 2\n', 'py-int-div', null)).toBe(2);
  });

  it('shows the size of the one-time Python download before anything runs', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const step = (id: string, target: string, answers: string[]) => ({ id, type: 'type', target, prompt: id, answers, hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] });
    const pyContent = { scene: 'code-workbench', pass_mark: 70, job: null, variants: [], steps: [step('wbcode', 'code', ['pass']), step('wbwhy', 'why', ['*'])],
      workbench: { language: 'python', mode: 'fix', file: 'rank.py', task: { title: 'Fix it.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '',
        starter: 'def count_full(t):\n    return 0\n', tests: [{ name: 'Empty', call: 'count_full([])', expect: 0 }], hidden: [], hints: [] } } as unknown as ScenarioContent;
    render(<I18nProvider><SimRunner content={pyContent} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></I18nProvider>);
    expect(await screen.findByText(/one-time download of about 6.4 MB/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Download Python' })).toBeInTheDocument();
    for (const b of screen.getAllByRole('button', { name: /Submit fix/ })) expect(b).toBeDisabled();
  });
});

/** P2b-2: the survey notebook. */
describe('notebook', () => {
  const cells = [
    { kind: 'text' as const, text: 'A stand.' },
    { kind: 'code' as const, source: 'k = 2', edit: false },
    { kind: 'code' as const, source: 'def f(x):\n    return x', edit: true, solution: 'def f(x):\n    return x * k' },
  ];

  it('is one program: given cells, then the learner\'s (or the reference) code, in order', async () => {
    const { notebookCode } = await import('../sim/workbench/notebookCode');
    expect(notebookCode(cells, 'source')).toBe('k = 2\n\ndef f(x):\n    return x');
    expect(notebookCode(cells, 'solution')).toBe('k = 2\n\ndef f(x):\n    return x * k');
    expect(notebookCode(cells, 'source', ['def f(x):\n    return 1'])).toBe('k = 2\n\ndef f(x):\n    return 1');
  });

  it('draws the plan to scale with north up and a scale bar', async () => {
    const { Plan } = await import('../sim/workbench/Plan');
    render(<Plan title="Stand 4512" points={[['A', 0, 0], ['B', 30, 40]]} lines={[['A', 'B']]} />);
    expect(screen.getByRole('img', { name: 'Stand 4512' })).toBeInTheDocument();
    expect(screen.getByText('B')).toBeInTheDocument();
    expect(screen.getByText('N')).toBeInTheDocument();
    expect(screen.getByText('10 m')).toBeInTheDocument();
  });

  it('shows text, given and learner cells, and each cell\'s output', async () => {
    const { Notebook } = await import('../sim/workbench/Notebook');
    const onRunTo = vi.fn();
    render(<I18nProvider><Notebook cells={cells} sources={['def f(x):\n    return x']} onSource={vi.fn()} busy={false} disabled={false} onRunTo={onRunTo} activeRef={null}
      outputs={[{ logs: ['k is 2'], value: null, shown: [{ kind: 'table', headers: ['Join', 'm'], rows: [['A→B', 46.832]] }], error: null }, { logs: [], value: null, shown: [], error: 'NameError: name \'k\' is not defined (line 2)' }]} ran={2} /></I18nProvider>);
    expect(screen.getByText('A stand.')).toBeInTheDocument();
    expect(screen.getByText('Given')).toBeInTheDocument();
    expect(screen.getByText('Your cell')).toBeInTheDocument();
    expect(screen.getByText('k is 2')).toBeInTheDocument();
    expect(screen.getByText('46.832')).toBeInTheDocument();
    expect(screen.getByText(/NameError/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Run cells 1 to 2' }));
    expect(onRunTo).toHaveBeenCalledWith(1);
  });
});

/** P2c: C++ runs on the server, through whatever the page provides. */
describe('C++ workbench', () => {
  const step = (id: string, target: string, answers: string[]) => ({ id, type: 'type', target, prompt: id, answers, hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] });
  const cppContent = { scene: 'code-workbench', pass_mark: 70, job: null, variants: [], steps: [step('wbcode', 'code', ['pass'])],
    workbench: { language: 'cpp', mode: 'build', file: 'vat.cpp', task: { title: 'Write withVat.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '',
      starter: 'double withVat(double p) { return p * 1.15 }', tests: [{ name: 'R100', call: 'withVat(100)', expect: 115 }], hidden: [], hints: [] } } as unknown as ScenarioContent;

  it('names C++ compile and runtime mistakes in plain words', () => {
    const r = (extra: Partial<RunResult>, results: { got: string; expected?: string }[] = []): RunResult =>
      ({ results: results.map((x, i) => ({ name: `c${i}`, ok: false, got: x.got, expected: x.expected ?? '1' })), logs: [], error: null, ...extra });
    expect(coachCpp('int f() { return 1 }', r({ error: "CompileError: expected ';' before '}' token (line 1)" }))).toEqual(['cpp-semicolon']);
    expect(coachCpp('int f() { return totl; }', r({ error: "CompileError: 'totl' was not declared in this scope (line 1)" }))).toEqual(['cpp-undeclared']);
    expect(coachCpp('int x;', r({ error: 'CompileError: no matching function (in a check: is a function or its parameters named as the task says?)' }))).toEqual(['cpp-check-name']);
    expect(coachCpp('double a(int t, int n) { return t / n; }', r({}, [{ got: '62', expected: '62.5' }]))).toEqual(['cpp-int-div']);
    expect(coachCpp('for (size_t i = 0; i <= v.size(); i++) {}', r({}, [{ got: 'RuntimeError: Segmentation fault (…)' }]))).toEqual(['cpp-off-by-one']);
    expect(coachCpp('int f(int m) { if (m = 100) return 1; return 0; }', r({}, [{ got: '1', expected: '0' }]))).toEqual(['cpp-assign-in-if']);
    expect(lineOfCpp('a\nint f() { return 1 }', 'cpp-semicolon', r({ error: "CompileError: expected ';' (line 2)" }))).toBe(2);
  });

  it('sends the code to the server the page provides, and says where it ran', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const { ServerRunContext } = await import('../sim/workbench/serverRun');
    const server = vi.fn().mockResolvedValue({ results: [{ name: 'R100', ok: false, got: '—', expected: '115' }], logs: [], error: "CompileError: expected ';' before '}' token (line 1)", timedOut: false });
    render(<I18nProvider><ServerRunContext value={server}><SimRunner content={cppContent} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} /></ServerRunContext></I18nProvider>);
    expect((await screen.findAllByText('Compiled and run on our server')).length).toBeGreaterThan(0);
    fireEvent.click(screen.getAllByRole('button', { name: /^Run$/ })[0]!);
    await screen.findAllByText(/CompileError: expected/);
    expect(server).toHaveBeenCalledWith('double withVat(double p) { return p * 1.15 }', 'visible', -1);
    expect(screen.getAllByText(/is missing its semicolon/).length).toBeGreaterThan(0);
  });
});

/** P2c-2: save-data Python on the server, and the final code kept for the server re-check. */
describe('save data and the server re-check', () => {
  const step = (id: string, target: string, answers: string[]) => ({ id, type: 'type', target, prompt: id, answers, hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] });
  const py = { scene: 'code-workbench', pass_mark: 70, job: null, variants: [], steps: [step('wbcode', 'code', ['pass'])],
    workbench: { language: 'python', mode: 'build', file: 'a.py', task: { title: 'Add.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '',
      starter: 'def add(a, b):\n    return a + b\n', tests: [{ name: 'a', call: 'add(1, 2)', expect: 3 }], hidden: [], hints: [] } } as unknown as ScenarioContent;

  it('runs Python on the server instead of downloading it, and keeps the submitted code', async () => {
    localStorage.removeItem('sw.py.server');
    const { SimRunner } = await import('../components/sim/SimRunner');
    const { FinalCodeContext, ServerRunContext } = await import('../sim/workbench/serverRun');
    const server = vi.fn().mockResolvedValue({ results: [{ name: 'a', ok: true, got: '3', expected: '3' }], logs: [], error: null, timedOut: false });
    const final = { current: null as string | null };
    render(<I18nProvider><ServerRunContext value={server}><FinalCodeContext value={final}>
      <SimRunner content={py} mode="job" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} />
    </FinalCodeContext></ServerRunContext></I18nProvider>);
    fireEvent.click(await screen.findByRole('button', { name: 'Save data: run on our server' }));
    expect(screen.getByText(/your Python runs on our server/)).toBeInTheDocument();
    expect(localStorage.getItem('sw.py.server')).toBe('1');
    fireEvent.click(screen.getAllByRole('button', { name: /^Submit$/ })[0]!);
    await vi.waitFor(() => expect(server).toHaveBeenCalledWith('def add(a, b):\n    return a + b\n', 'visible', -1));
    expect(final.current).toBe('def add(a, b):\n    return a + b\n');
    localStorage.removeItem('sw.py.server');
  });
});

/** P2d: a new job by AI in practice, run with its own checks, never reported to the scenario. */
describe('new job by AI', () => {
  const step = (id: string, target: string, answers: string[], hints: string[] = []) => ({ id, type: 'type', target, prompt: id, answers, hints, why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] });
  const wb = (title: string, starter: string) => ({ language: 'cpp', mode: 'build', file: 'main.cpp', task: { title, detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '',
    starter, tests: [{ name: 'a', call: 'f(1)', expect: 2 }], hidden: [{ name: 'h', call: 'f(2)', expect: 4 }], hints: [] });
  const source = { scene: 'code-workbench', pass_mark: 70, job: null, variants: [], steps: [step('wbcode', 'code', ['pass'])], workbench: wb('Add.', 'int add(int a, int b) { return 0; }') } as unknown as ScenarioContent;
  const made = { id: '7b1e8f2a-0000-4000-8000-000000000001', targets: ['cpp-int-div'], content: { scene: 'code-workbench', pass_mark: 70, job: null, variants: [],
    steps: [step('wbcode', 'code', ['pass'], ['Double it.'])], workbench: wb('Write f(x): twice x.', 'int f(int x) { return 0; }') } as unknown as ScenarioContent };

  it('swaps in the AI job, runs its own checks, and never reports to the scenario', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const { AiJobContext, ServerRunContext } = await import('../sim/workbench/serverRun');
    const server = vi.fn().mockResolvedValue({ results: [{ name: 'a', ok: true, got: '2', expected: '2' }, { name: 'h', ok: true, got: '4', expected: '4' }], logs: [], error: null, timedOut: false });
    const maker = vi.fn().mockResolvedValue(made);
    const onMove = vi.fn();
    render(<I18nProvider><ServerRunContext value={server}><AiJobContext value={maker}>
      <SimRunner content={source} mode="practice" customer={null} onMove={onMove} onDone={vi.fn()} onQuit={vi.fn()} />
    </AiJobContext></ServerRunContext></I18nProvider>);
    fireEvent.click((await screen.findAllByRole('button', { name: 'New job by AI' }))[0]!);
    expect(await screen.findByText(/Made by AI, checked by our engine/)).toBeInTheDocument();
    expect(maker).toHaveBeenCalledWith([], []);
    expect(screen.getAllByText('Write f(x): twice x.').length).toBeGreaterThan(0);
    fireEvent.click(screen.getAllByRole('button', { name: /^Submit$/ })[0]!);
    expect(await screen.findByText(/All checks passed, hidden ones too/)).toBeInTheDocument();
    expect(server).toHaveBeenCalledWith('int f(int x) { return 0; }', 'visible', -1, made.id);
    expect(onMove).not.toHaveBeenCalled();
    // Another one: the learner is not given the same job again.
    fireEvent.click(screen.getByRole('button', { name: 'Another AI job' }));
    await vi.waitFor(() => expect(maker).toHaveBeenLastCalledWith([], [made.id]));
    fireEvent.click(screen.getByRole('button', { name: 'Back to the job' }));
    expect(screen.getAllByText('Add.').length).toBeGreaterThan(0);
  });

  it('is not offered in a real job', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    const { AiJobContext } = await import('../sim/workbench/serverRun');
    render(<I18nProvider><AiJobContext value={vi.fn()}>
      <SimRunner content={source} mode="job" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} />
    </AiJobContext></I18nProvider>);
    await screen.findAllByText('Add.');
    expect(screen.queryByRole('button', { name: 'New job by AI' })).toBeNull();
  });
});


/** P2d-2: "Practise my weak spots" opens the job with an AI job aimed at that mistake. */
describe('weak spots', () => {
  it('asks for an AI job aimed at the mistake as soon as the workbench opens', async () => {
    const st = { id: 'wbcode', type: 'type', target: 'code', prompt: 'wbcode', answers: ['pass'], hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] };
    const content = { scene: 'code-workbench', pass_mark: 70, job: null, variants: [], steps: [st], workbench: { language: 'javascript', mode: 'build', file: 'a.js', task: { title: 'Add.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: '',
      starter: '', tests: [{ name: 'a', call: 'add(1, 2)', expect: 3 }], hidden: [], hints: [] } } as unknown as ScenarioContent;
    const { SimRunner } = await import('../components/sim/SimRunner');
    const { AiAutoContext, AiJobContext } = await import('../sim/workbench/serverRun');
    const maker = vi.fn().mockReturnValue(new Promise(() => undefined));
    render(<I18nProvider><AiJobContext value={maker}><AiAutoContext value={['off-by-one']}>
      <SimRunner content={content} mode="practice" customer={null} onMove={vi.fn()} onDone={vi.fn()} onQuit={vi.fn()} />
    </AiAutoContext></AiJobContext></I18nProvider>);
    await vi.waitFor(() => expect(maker).toHaveBeenCalledWith(['off-by-one'], []));
    expect(await screen.findByText(/Making a new job and checking it/)).toBeInTheDocument();
    expect(maker).toHaveBeenCalledTimes(1);
  });
});
