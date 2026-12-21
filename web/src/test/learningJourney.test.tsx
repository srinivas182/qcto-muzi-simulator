import { fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import type { LearnScenario } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
const sim = { id: 's1', kind: 'scenario', code: 'TS-S01', title: 'A PC won’t boot', summary: null, minutes: 12, required: true, content_version: 1, outcomes: [], status: 'new', best_score: null, attempts: 0 };
const lessonAct = { ...sim, id: 'a1', kind: 'lesson', code: 'TS-L01', title: 'Working safely inside a PC', minutes: 4, status: 'done' };
const path = { data: { progress: 25, credits: { earned: 0, total: 5 }, units_done: 0, units: 1, next: null, stops: [
  { type: 'unit', number: 1, title: 'US 114636: Safety', credits: 5, outcomes: 1, lessons: [lessonAct], simulators: [sim], check: { questions: 10, best: null, done: false }, minutes: 26, done: false, started: true, percent: 30 },
] } };
const lesson = { id: 'a1', code: 'TS-L01', title: 'Working safely inside a PC', minutes: 4, content_version: 1, locale: 'en', assets: {}, scenarios: {},
  blocks: [{ id: 'b1', type: 'text', body: 'Unplug the PC and wait 10 seconds before opening the case.' }] };
const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const scenario: LearnScenario = {
  id: 's1', code: 'TS-S01', title: 'A PC won’t boot', summary: 'Find the fault and replace the RAM safely.', minutes: 12, content_version: 1, locale: 'en',
  lessons: {}, results: { practice: null, job: null },
  content: { scene: 'pc-bench', pass_mark: 70, variants: [], job: { minutes: 12, customer: 'Thandi needs her PC.' },
    steps: [{ ...base, id: 'cause', type: 'choose', prompt: 'What is the most likely cause?', options: ['The power supply', 'A memory (RAM) problem'], answer: 1 }] },
};

describe('OB-6 the learning journey', () => {
  it('from any step, the position opens the whole course with "you are here"', async () => {
    mockApi({ '/learn/enrolments/e1/lessons/a1': { data: lesson }, '/learn/enrolments/e1/path': path }, learner());
    renderAt('/learn/enrolments/e1/lessons/a1');
    const bar = await screen.findByRole('navigation', { name: 'Steps in this topic' });
    fireEvent.click(within(bar).getByRole('button', { name: /Topic 1/ }));
    const drawer = await screen.findByRole('dialog', { name: 'Course contents' });
    expect(within(drawer).getByText(/US 114636: Safety/)).toBeInTheDocument();
    expect(within(drawer).getByRole('link', { current: 'step' })).toHaveTextContent('Working safely inside a PC');
    expect(within(drawer).getByText(/you are here/)).toBeInTheDocument();
  });

  it('a simulator opened from a list says what each mode means, in order, and marks what to do next', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario }, '/learn/enrolments/e1/path': path, '/learn/enrolments/e1/rewards': { data: null } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    expect(await screen.findByText('Do these in order: watch how it\'s done, try it with hints, then do the real job.')).toBeInTheDocument();
    expect(screen.getByText(/Watch how: the simulator does the job/)).toBeInTheDocument();
    expect(screen.getByText(/Try it yourself: hints are on/)).toBeInTheDocument();
    expect(screen.getByText(/The real job: on your own, no hints, timed/)).toBeInTheDocument();
    expect(screen.getByText('Do this next')).toBeInTheDocument();
    // Opened from a list, it still finds its place in the course.
    expect(await screen.findByRole('navigation', { name: 'Steps in this topic' })).toBeInTheDocument();
  });

  it('from inside a running simulator, the course contents open to go to another topic', async () => {
    mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario }, '/learn/enrolments/e1/path': path, '/learn/enrolments/e1/rewards': { data: null } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    fireEvent.click((await screen.findAllByRole('button', { name: 'Start' }))[0]!);
    fireEvent.click(await screen.findByRole('button', { name: 'Course contents' }));
    const drawer = await screen.findByRole('dialog', { name: 'Course contents' });
    expect(within(drawer).getByRole('link', { name: /Working safely inside a PC/ })).toBeInTheDocument();
  });

  it('SC-1: a learner reports a problem with the step they are on, and it reaches HQ with the step and the simulator', async () => {
    const fetch = mockApi({ '/learn/enrolments/e1/scenarios/s1': { data: scenario }, '/learn/enrolments/e1/path': path, '/learn/enrolments/e1/rewards': { data: null },
      '/learn/enrolments/e1/feedback': { data: { id: 'f1' } } }, learner());
    renderAt('/learn/enrolments/e1/simulators/s1');
    fireEvent.click((await screen.findAllByRole('button', { name: 'Start' }))[0]!);
    fireEvent.click(await screen.findByRole('button', { name: 'Report a problem with this step' }));
    const send = screen.getByRole('button', { name: 'Send report' });
    expect(send).toBeDisabled();
    fireEvent.change(screen.getByRole('textbox', { name: 'What went wrong on this step?' }), { target: { value: 'The option I need is missing.' } });
    fireEvent.click(send);
    expect(await screen.findByText('Thanks. HQ has your report and will fix it.')).toBeInTheDocument();
    const post = fetch.mock.calls.find(([u, i]) => String(u).endsWith('/feedback') && (i as RequestInit | undefined)?.method === 'POST')!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ step: 'cause', verdict: 'wrong', activity_id: 's1', body: 'Learner report: The option I need is missing.' });
  });
});
