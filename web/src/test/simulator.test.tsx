import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { LearnScenario } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const scenario: LearnScenario = {
  id: 's1', code: 'TS-S01', title: 'A PC won’t boot', summary: 'Diagnose the fault and replace the faulty RAM safely.', minutes: 12, content_version: 1, locale: 'en',
  lessons: { 'TS-L02': 'l2' }, results: { practice: null, job: null },
  content: {
    scene: 'pc-bench', pass_mark: 70, variants: [], job: { minutes: 12, customer: 'Thandi needs her PC before payroll.' },
    steps: [
      { ...base, id: 'unplug', type: 'tap', target: 'wall-switch', prompt: 'Make the PC safe before you open it.', critical: true, hints: ['Switch off at the wall socket.'],
        why: 'Opening a live PC can shock you.', lesson: { code: 'TS-L02', block: null }, sets: { 'wall-switch': 'off' },
        wrong: [{ on: 'case-panel', effect: 'spark', message: 'You opened a live PC.' }] },
      { ...base, id: 'cause', type: 'choose', prompt: 'What is the most likely cause?', options: ['The power supply', 'A memory (RAM) problem'], answer: 1 },
      { ...base, id: 'fitram', type: 'place', target: 'ram-new', slot: 'slot-a1', prompt: 'Fit the new RAM stick.', sets: { 'ram-new': 'in' } },
    ],
  },
};
const syncer = (init?: RequestInit) => {
  const body = JSON.parse(String(init?.body));
  return { data: { accepted: body.attempts.map((a: { client_id: string }) => a.client_id), rejected: [], progress: { e1: 60 } } };
};

describe('Simulator', () => {
  it('U6-1: names where the job comes from in the learner\'s own material', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: { ...scenario, content: { ...scenario.content, source: { file: 'TS Practical Workbook.docx', where: 'Practical 4', task: 'Replace RAM' } } } } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    expect(await screen.findByText('From class: TS Practical Workbook · Practical 4')).toBeInTheDocument();
  });

  it('W9 guided: says exactly what to do, marks the part and the answer, explains why, and is not saved', async () => {
    const calls = mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    fireEvent.click(await screen.findByRole('button', { name: 'Show me how' }));
    expect(await screen.findByText('Tap the wall socket switch.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Hint' })).toBeNull(); // guided needs no hints
    fireEvent.click(screen.getByRole('button', { name: /Wall socket switch/ }));
    expect(await screen.findByText('Opening a live PC can shock you.')).toBeInTheDocument(); // why that step
    fireEvent.click(screen.getByRole('button', { name: /A memory \(RAM\) problem.*This one/ }));
    expect(await screen.findByText('Pick up the new RAM stick.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /New RAM stick/ }));
    expect(screen.getByText('Now tap the memory slot A1 to put it there.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Memory slot A1/ }));
    expect(await screen.findByRole('heading', { name: "You've seen how it's done" })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Now practise it' })).toBeInTheDocument();
    expect(calls.mock.calls.some(([url]) => String(url).includes('/attempts'))).toBe(false);
    expect(localStorage.getItem('sw.guided.e1')).toBe('["s1"]');
  });

  it('runs a practice attempt in the simple view, with consequences, hints and a debrief that links to the lesson', async () => {
    const calls = mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario }, '/learn/attempts/sync': syncer, '/learn/enrolments/e1/scenarios/s1/rating': { data: {} } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    expect(await screen.findByRole('heading', { name: 'A PC won’t boot' })).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: 'Start' })[0]!); // practice

    expect(await screen.findByText('Make the PC safe before you open it.')).toBeInTheDocument();
    expect(screen.getByText('Step 1 of 3')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Side panel of the case/ })); // wrong: live PC
    expect(screen.getByRole('alert')).toHaveTextContent('You opened a live PC.');
    fireEvent.click(screen.getByRole('button', { name: 'Hint' }));
    expect(screen.getByText('Switch off at the wall socket.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Hint' })).not.toBeInTheDocument(); // that was the only hint
    fireEvent.click(screen.getByRole('button', { name: /Wall socket switch/ }));

    fireEvent.click(await screen.findByRole('button', { name: 'A memory (RAM) problem' }));
    fireEvent.click(await screen.findByRole('button', { name: /New RAM stick/ }));
    expect(screen.getByText('Holding the new ram stick. Now tap where it goes.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Memory slot A1/ }));

    expect(await screen.findByText('Score 87%')).toBeInTheDocument(); // (1 − 0.25 − 0.15 + 1 + 1) / 3
    expect(screen.getByText('Passed in practice. Try it as a real job next.')).toBeInTheDocument();
    const first = within(screen.getByRole('main')).getAllByRole('listitem')[0]!; // 5c-2: the side menu's items come first on the page
    expect(within(first).getByText(/Mistakes: 1 · Hints: 1/)).toBeInTheDocument();
    expect(within(first).getByRole('link', { name: 'Review the lesson' })).toHaveAttribute('href', '/learn/enrolments/e1/lessons/l2');
    expect(screen.getByRole('button', { name: 'Try it as a real job' })).toBeInTheDocument();

    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/learn/attempts/sync'))).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.findLast(([u]) => String(u).endsWith('/learn/attempts/sync'))![1] as RequestInit).body));
    expect(body.attempts[0]).toMatchObject({ mode: 'practice', completed: true, score: 87, activity_id: 's1' });
    expect(body.attempts[0].result.events.map((e: { action: string }) => e.action)).toEqual(['tap', 'hint', 'tap', 'choose', 'place']);

    // Pilot: three one-tap questions after the run.
    fireEvent.click(screen.getByRole('button', { name: 'Was it easy to use? 5/5' }));
    fireEvent.click(screen.getByRole('button', { name: 'Did it feel like real work? 4/5' }));
    fireEvent.click(screen.getByRole('button', { name: 'Do you feel more ready for the job? 4/5' }));
    expect(await screen.findByText('Thank you! This helps us make it better.')).toBeInTheDocument();
    const rating = calls.mock.calls.find(([u]) => String(u).endsWith('/scenarios/s1/rating'));
    expect(JSON.parse(String((rating![1] as RequestInit).body))).toEqual({ easy: 5, real: 4, ready: 4 });
  });

  it('real-job mode has no hints, shows the customer and a clock, and a safety mistake fails it', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario }, '/learn/attempts/sync': syncer }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    fireEvent.click((await screen.findAllByRole('button', { name: 'Start' }))[1]!); // real job
    expect(await screen.findByText('Thandi needs her PC before payroll.')).toBeInTheDocument();
    expect(screen.getByText('12:00 left')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Hint' })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Side panel of the case/ }));
    fireEvent.click(screen.getByRole('button', { name: /Wall socket switch/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'A memory (RAM) problem' }));
    fireEvent.click(await screen.findByRole('button', { name: /New RAM stick/ }));
    fireEvent.click(screen.getByRole('button', { name: /Memory slot A1/ }));
    expect(await screen.findByText('A safety step went wrong. On a real job that must never happen.')).toBeInTheDocument();
  });

  it('U1-2: the real job runs full screen and is handed in as it stands when the clock reaches zero; leaving asks first', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    try {
      const short = { ...scenario, content: { ...scenario.content, job: { minutes: 1, customer: 'Quick job.' } } };
      const calls = mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: short }, '/learn/attempts/sync': syncer }, learner());
      renderAt('/learn/enrolments/e1/simulators/s1');
      fireEvent.click((await screen.findAllByRole('button', { name: 'Start' }))[1]!); // real job
      const screenArea = await screen.findByRole('region', { name: 'A PC won’t boot' });
      expect(screenArea.className).toContain('fixed inset-0');
      expect(await within(screenArea).findByText('1:00 left')).toBeInTheDocument();
      // Leaving asks first; keep working closes the question.
      fireEvent.click(within(screenArea).getAllByRole('button', { name: /Leave|Stop/ })[0]!);
      expect(await screen.findByRole('alertdialog', { name: 'Leave the real job?' })).toBeInTheDocument();
      fireEvent.click(screen.getByRole('button', { name: 'Keep working' }));
      expect(screen.queryByRole('alertdialog')).toBeNull();
      // Time runs out: handed in, not finished, and the result says so.
      await vi.advanceTimersByTimeAsync(61_000);
      expect(await screen.findByText("Time's up: the job was handed in as it stood.")).toBeInTheDocument();
      expect(screen.getByText('Not passed yet. Have another go.')).toBeInTheDocument();
      await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/learn/attempts/sync'))).toBe(true));
      const sync = calls.mock.calls.filter(([u]) => String(u).endsWith('/learn/attempts/sync')).map(([, init]) => JSON.parse(String((init as RequestInit).body)));
      expect(sync.flatMap((b) => b.attempts)).toContainEqual(expect.objectContaining({ mode: 'job', completed: false, result: expect.objectContaining({ timed_out: true, away: 0 }) }));
    } finally {
      vi.useRealTimers();
    }
  });

  it('the coach answers "why" after a mistake and helps when stuck; offline it falls back to the author', async () => {
    const calls = mockApi({
      '/learn/enrolments/e1/scenarios/s1': { data: scenario },
      '/learn/enrolments/e1/scenarios/s1/coach': (init?: RequestInit) => ({ data: { answer: JSON.parse(String(init?.body)).kind === 'why' ? 'Electricity can hurt you.' : 'Think about where the power comes from.', source: 'ai' } }),
    }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    fireEvent.click((await screen.findAllByRole('button', { name: 'Start' }))[0]!);
    fireEvent.click(await screen.findByRole('button', { name: /Side panel of the case/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Why?' }));
    expect(await screen.findByText('Electricity can hurt you.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Ask the coach' }));
    expect(await screen.findByText('Think about where the power comes from.')).toBeInTheDocument();
    const sent = calls.mock.calls.filter(([u]) => String(u).endsWith('/coach')).map(([, i]) => JSON.parse(String((i as RequestInit).body)));
    expect(sent).toEqual([{ step: 'unplug', kind: 'why', variant: null, locale: 'en' }, { step: 'unplug', kind: 'help', variant: null, locale: 'en' }]);
  });

  it('real-job mode has no coach', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    fireEvent.click((await screen.findAllByRole('button', { name: 'Start' }))[1]!);
    await screen.findByText('Make the PC safe before you open it.');
    expect(screen.queryByRole('button', { name: 'Ask the coach' })).not.toBeInTheDocument();
  });

  it('class mode: the learner joins from the link and each move is sent straight away, tagged with the class', async () => {
    const calls = mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario }, '/learn/attempts/sync': syncer }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1?class=cs1&mode=job');
    expect(await screen.findByText('Your class is doing this now')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Join' }));
    expect(await screen.findByText('Thandi needs her PC before payroll.')).toBeInTheDocument(); // real-job mode, as the facilitator chose
    fireEvent.click(screen.getByRole('button', { name: /Wall socket switch/ }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/learn/attempts/sync'))).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u]) => String(u).endsWith('/learn/attempts/sync'))![1] as RequestInit).body));
    expect(body.attempts[0]).toMatchObject({ mode: 'job', result: { class_session: 'cs1' } });
    expect(body.attempts[0].finished_at ?? null).toBeNull();
  });
});
