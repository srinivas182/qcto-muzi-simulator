import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { AssessQueue, LearnAssessmentItem, PracticalTask, RunReplay } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const assessor = () => session({ permissions: ['classes.view', 'assessments.review', 'assessments.signoff'], navigation: nav('assess') });
const task: PracticalTask = {
  id: 't1', code: 'TS-P01', title: 'Fix the slow PC', kind: 'simulator', items: [], rounds_allowed: 3, rounds_used: 0, competent: false, history: [],
  link_options: { steps: [{ id: 'unplug', prompt: 'Make it safe.' }], lessons: [{ code: 'TS-L1', title: 'Working safely' }] },
};
const run: RunReplay = {
  id: 'a1', enrolment_id: 'e1', learner: 'Sipho Ndlovu', simulator: { id: 's1', code: 'TS-S1', title: 'Slow PC', version_now: 1 }, version_played: 1, mode: 'job', device: 'mobile',
  started_at: '2027-02-10T08:52:00Z', finished_at: '2027-02-10T09:00:00Z', duration_seconds: 480, score: 63, pass_mark: 70, passed: false, critical: true, variant: null, hash: 'ab'.repeat(32),
  steps: [{ id: 'unplug', prompt: 'Make it safe.', critical: true, outcome: null, lesson: 'TS-L1', done: true, mistakes: 1, hints: 0,
    moves: [{ action: 'tap', value: 'case-lid', t: 4000, right: false }, { action: 'tap', value: 'wall-switch', t: 9000, right: true }] }],
  task, decision: null,
};

describe('Assessor workspace', () => {
  it('lists runs to judge, replays the run step by step and signs off a not-yet-competent decision with linked feedback', async () => {
    const queue: AssessQueue = { mark: [], observe: [], done: [], runs: [{ kind: 'run', id: 'a1', enrolment_id: 'e1', learner: 'Sipho Ndlovu', cohort: 'TS Feb', task: { id: 't1', code: 'TS-P01', title: 'Fix the slow PC' }, at: '2027-02-10T09:00:00Z', round: 1, rounds_allowed: 3, score: 63, passed: false, critical: true }] };
    const calls = mockApi({
      '/cohorts': { data: [] }, '/assess/queue': { data: queue }, '/assess/attempts/a1': { data: run },
      '/assess/enrolments/e1/tasks/t1/decisions': { data: { id: 'd1', round: 1, result: 'not_yet', feedback: 'Switch off first.', links: [], observation: null, attempt_id: 'a1', assessor: 'Lindiwe', at: '', hash: null } },
    }, assessor());
    renderAt('/assess');
    fireEvent.click(await screen.findByRole('link', { name: /Sipho Ndlovu/ }));
    expect(await screen.findByText('Critical safety step missed')).toBeInTheDocument();
    expect(screen.getByLabelText('Wrong')).toBeInTheDocument();
    expect(screen.getByText('case-lid')).toBeInTheDocument();

    const sign = screen.getByRole('button', { name: 'Sign off decision' });
    fireEvent.click(screen.getByRole('radio', { name: 'Not yet competent' }));
    expect(sign).toBeDisabled(); // feedback and the declaration are needed
    fireEvent.change(screen.getByLabelText('What must the learner do to be competent next time?'), { target: { value: 'Switch off first.' } });
    fireEvent.click(screen.getByRole('button', { name: /Step 1: Make it safe/ }));
    fireEvent.click(screen.getByRole('button', { name: /Lesson: Working safely/ }));
    fireEvent.click(screen.getByLabelText(/I declare that this evidence/));
    fireEvent.click(sign);
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/decisions') && (i as RequestInit).method === 'POST')).toBe(true));
    const post = calls.mock.calls.find(([u]) => String(u).endsWith('/decisions'))!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toMatchObject({ result: 'not_yet', attempt_id: 'a1', declaration: true, links: [{ type: 'step', ref: 'unplug' }, { type: 'lesson', ref: 'TS-L1' }] });
  });

  it('an observation needs every item ticked and keeps the draft on this device', async () => {
    const obs: PracticalTask & { learner: string; enrolment_id: string } = { ...task, id: 't2', kind: 'observation', title: 'Observed repair', items: ['Works safely', 'Explains the fix'], link_options: { steps: [], lessons: [] }, learner: 'Sipho Ndlovu', enrolment_id: 'e1' };
    mockApi({ '/assess/enrolments/e1/tasks/t2': { data: obs } }, assessor());
    renderAt('/assess/observe/e1/t2');
    const first = await screen.findByRole('radiogroup', { name: 'Works safely' });
    fireEvent.click(within(first).getByRole('radio', { name: 'Met' }));
    fireEvent.click(within(screen.getByRole('radiogroup', { name: 'Explains the fix' })).getByRole('radio', { name: 'Not met' }));
    fireEvent.click(screen.getByRole('radio', { name: 'Competent' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Competent needs every item met.');
    expect(JSON.parse(localStorage.getItem('sw.decision.e1.t2.obs')!).rows).toEqual([{ met: true, note: '' }, { met: false, note: '' }]);
  });

  it('the learner sees the feedback with links to practise the step and redo the lesson', async () => {
    const item: LearnAssessmentItem = { id: 't1', code: 'TS-P01', title: 'Fix the slow PC', component: 'practical', kind: 'simulator', outcomes: [], minutes: null, questions: null, pass_mark: null,
      attempts_allowed: 3, attempts_used: 1, open_sitting: null, waiting_for_marking: false, result: 'not_yet', best_score: null, simulator_id: 's1',
      feedback: { text: 'Switch off at the wall first.', at: '', links: [{ type: 'step', ref: 'unplug', label: 'Make it safe.', activity_id: 's1' }, { type: 'lesson', ref: 'TS-L1', label: 'Working safely', activity_id: 'l1' }] } };
    mockApi({ '/learn/enrolments/e1/assessments': { data: [item] } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/assessments');
    expect(await screen.findByText('Switch off at the wall first.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Practise this step: Make it safe.' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/s1');
    expect(screen.getByRole('link', { name: 'Redo the lesson: Working safely' })).toHaveAttribute('href', '/learn/enrolments/e1/lessons/l1');
    expect(screen.getByText('2 more opportunities on this task.')).toBeInTheDocument();
  });

  it('an observation signed off with no signal waits on the device and is sent once from the queue when back online', async () => {
    const obs: PracticalTask & { learner: string; enrolment_id: string } = { ...task, id: 't2', kind: 'observation', title: 'Observed repair', items: ['Works safely'], link_options: { steps: [], lessons: [] }, learner: 'Sipho Ndlovu', enrolment_id: 'e1' };
    let online = false;
    const calls = mockApi({
      '/assess/enrolments/e1/tasks/t2': { data: obs }, '/cohorts': { data: [] }, '/assess/queue': { data: { mark: [], runs: [], observe: [], done: [] } },
      '/assess/enrolments/e1/tasks/t2/decisions': () => { if (!online) throw new TypeError('Failed to fetch'); return { data: { id: 'd1' } }; },
    }, assessor());
    renderAt('/assess/observe/e1/t2');
    fireEvent.click(within(await screen.findByRole('radiogroup', { name: 'Works safely' })).getByRole('radio', { name: 'Met' }));
    fireEvent.click(screen.getByRole('radio', { name: 'Competent' }));
    fireEvent.click(screen.getByLabelText(/I declare that this evidence/));
    expect(screen.getByRole('button', { name: 'Sign off decision' })).toBeDisabled(); // U7-4c: competent needs feedback for the file
    fireEvent.change(screen.getByLabelText('What did the learner do well? (needed for the file)'), { target: { value: 'Worked safely throughout.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign off decision' }));
    expect(await screen.findByText(/No signal. The decision is saved on this device/)).toBeInTheDocument();
    const queued = JSON.parse(localStorage.getItem('sw.decision.outbox')!) as { body: { client_id: string } }[];
    expect(queued).toHaveLength(1);

    online = true;
    renderAt('/assess');
    await waitFor(() => expect(localStorage.getItem('sw.decision.outbox')).toBe('[]'));
    const sent = calls.mock.calls.filter(([u]) => String(u).endsWith('/decisions')).map(([, i]) => JSON.parse(String((i as RequestInit).body)).client_id);
    expect(new Set(sent)).toEqual(new Set([queued[0]!.body.client_id])); // the same id every time: recorded once
  });

  it('a learner with read-aloud can hear each question', async () => {
    const speakSpy = vi.fn();
    vi.stubGlobal('speechSynthesis', { speak: speakSpy, cancel: vi.fn() });
    vi.stubGlobal('SpeechSynthesisUtterance', class { text: string; lang = ''; rate = 1; constructor(t: string) { this.text = t; } });
    const paper = { id: 's1', task: { id: 'tt', code: 'TS-A01', title: 'Knowledge test', pass_mark: 70 }, attempt: 1, locale: 'zu', status: 'open', started_at: '', deadline_at: '', seconds_left: 1800, answers: {}, read_aloud: true, extra_time: 50,
      questions: [{ id: 'q1', type: 'single', prompt: 'What do you do first?', marks: 1, options: ['Call the user', 'Switch off'] }] };
    mockApi({ '/learn/enrolments/e1/assessments': { data: [] }, '/learn/enrolments/e1/tests/tt/start': { data: paper } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/tests/tt');
    fireEvent.click(await screen.findByRole('button', { name: 'Start the test' }));
    expect(await screen.findByText('You have 50% extra time on this test.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Read question 1 aloud' }));
    expect(speakSpy.mock.calls[0]![0]).toMatchObject({ text: '1. What do you do first?', lang: 'zu-ZA' }); // then each choice in turn (W2.4)
    vi.unstubAllGlobals();
  });
});

/** U7-4c: send-backs and the redacted AI desk beside the decision. */
describe('U7-4c assessor desk', () => {
  it('sends back to the learner and the mentor, and shows the AI answer as help only', async () => {
    const obs = { ...task, id: 't2', kind: 'observation' as const, title: 'Observed repair', items: ['Works safely'], link_options: { steps: [], lessons: [] }, learner: 'Sipho Ndlovu', enrolment_id: 'e1' };
    const calls = mockApi({
      '/assess/enrolments/e1/tasks/t2': { data: obs },
      '/assess/enrolments/e1/send-back': (init?: RequestInit) => (init?.method === 'POST' ? { data: { to: 'mentor', days: 1 } } : { data: [{ id: 'd1', day: '2027-03-01', hours: 8, note: 'Replaced a PSU', status: 'confirmed', confirmed_name: 'Lerato' }] }),
      '/assess/enrolments/e1/ask': { data: { answer: '[LEARNER] logged 16 hours over two days.', points: ['2027-03-01'], replaced: 6 } },
    }, assessor());
    renderAt('/assess/observe/e1/t2');
    fireEvent.click(await screen.findByRole('button', { name: 'Ask the learner for more evidence' }));
    fireEvent.change(screen.getByLabelText('What evidence must the learner add?'), { target: { value: 'Add a photo of the new PSU.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send back' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/send-back') && (i as RequestInit | undefined)?.method === 'POST' && JSON.parse(String((i as RequestInit).body)).to === 'learner')).toBe(true));

    fireEvent.click(screen.getByRole('button', { name: 'Ask the mentor to check days' }));
    fireEvent.click(await screen.findByRole('checkbox', { name: /2027-03-01/ }));
    fireEvent.change(screen.getByLabelText('What must the mentor check?'), { target: { value: 'Hours look high.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send back' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/send-back') && (i as RequestInit | undefined)?.method === 'POST' && JSON.parse(String((i as RequestInit).body)).entry_ids?.[0] === 'd1')).toBe(true));

    fireEvent.click(screen.getByRole('button', { name: 'Ask the AI about this evidence' }));
    fireEvent.change(screen.getByLabelText('Your question'), { target: { value: 'Do the hours add up?' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ask' }));
    expect(await screen.findByText('[LEARNER] logged 16 hours over two days.')).toBeInTheDocument();
    expect(screen.getByText('Help only. The judgement is yours.')).toBeInTheDocument();
  });
});
