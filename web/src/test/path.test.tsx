import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { PracticeQuestion } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
const q = (key: string, prompt: string, answer: number): PracticeQuestion => ({ key, prompt, options: ['Open the case', 'Switch off and unplug', 'Call the user'], answer, explain: 'Power first.', hint: 'Think about electricity.', lesson: 'Safety' });
const path = { data: { progress: 60, credits: { earned: 0, total: 5 }, units_done: 0, units: 1, next: null, stops: [{ type: 'unit', number: 1, title: 'US 14913: Safety', credits: 5, outcomes: 2, lessons: [], simulators: [], check: { questions: 2, best: null, done: false }, minutes: 10, done: false, started: true, percent: 60 }] } };

describe('J1 learning path', () => {
  it('practice test: instant feedback, a hint before answering, a score from the server, and a unit-done celebration to share', async () => {
    const open = vi.spyOn(window, 'open').mockImplementation(() => null);
    const fetch = mockApi({
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/practice/practice/1': (init?: RequestInit) => init?.method === 'POST'
        ? { data: { score: 50, passed: false, correct: 1, total: 2, results: [], unit_done: true } }
        : { data: { questions: [q('a:b1', 'What do you do first?', 1), q('a:b2', 'Who logs the call?', 2)] } },
    }, learner());
    renderAt('/learn/enrolments/e1/practice/practice/1');
    expect(await screen.findByText('What do you do first?')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'US 14913: Safety' })).toBeInTheDocument();
    // U1-1: the topic quiz is a step of its topic.
    expect(await screen.findByRole('navigation', { name: 'Steps in this topic' })).toHaveTextContent('Topic 1 · step 1 of 1');
    fireEvent.click(screen.getByRole('button', { name: /Hint/i }));
    expect(screen.getByText('Think about electricity.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Switch off and unplug/ }));
    expect(screen.getByText('Correct!')).toBeInTheDocument();
    expect(screen.getByText('Power first.')).toBeInTheDocument();
    // An answer can't be changed once given.
    expect(screen.getByRole('button', { name: /Open the case/ })).toBeDisabled();
    fireEvent.click(screen.getByRole('button', { name: 'Next question' }));
    fireEvent.click(await screen.findByRole('button', { name: /Open the case/ }));
    expect(screen.getByText('Not quite.')).toBeInTheDocument();
    expect(screen.getByText('The answer: Call the user')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'See my score' }));
    expect(await screen.findByText('Unit complete!')).toBeInTheDocument();
    const post = fetch.mock.calls.find(([, init]) => init?.method === 'POST')!;
    expect(JSON.parse(post[1]!.body as string)).toEqual({ answers: [{ key: 'a:b1', choice: 1 }, { key: 'a:b2', choice: 0 }] });
    fireEvent.click(screen.getByRole('button', { name: 'Share on WhatsApp' }));
    await waitFor(() => expect(open).toHaveBeenCalledWith(expect.stringContaining('https://wa.me/?text=I%20just%20completed'), '_blank', 'noopener'));
    open.mockRestore();
  });

  it('a score below the pass mark asks to try again', async () => {
    mockApi({
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/practice/recap/1': (init?: RequestInit) => init?.method === 'POST'
        ? { data: { score: 40, passed: false, correct: 0, total: 1, results: [], unit_done: false } }
        : { data: { questions: [q('a:b1', 'What do you do first?', 1)] } },
    }, learner());
    renderAt('/learn/enrolments/e1/practice/recap/1');
    expect(await screen.findByRole('heading', { name: 'Recap checkpoint 1' })).toBeInTheDocument();
    fireEvent.click(await screen.findByRole('button', { name: /Open the case/ }));
    fireEvent.click(screen.getByRole('button', { name: 'See my score' }));
    expect(await screen.findByText('40%')).toBeInTheDocument();
    expect(screen.getByText(/You need 60% to complete it/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });

  it('P3-3: the mock summative is timed, gives no hints, and needs 70%', async () => {
    mockApi({
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/practice/mock/1': (init?: RequestInit) => init?.method === 'POST'
        ? { data: { score: 60, passed: false, correct: 0, total: 1, results: [], unit_done: false } }
        : { data: { questions: [q('a:b1', 'What do you do first?', 1)] } },
    }, learner());
    renderAt('/learn/enrolments/e1/practice/mock/1');
    expect(await screen.findByRole('heading', { name: 'Mock summative' })).toBeInTheDocument();
    expect(await screen.findByRole('timer', { name: 'Time left' })).toHaveTextContent('45:00');
    expect(screen.queryByRole('button', { name: /Hint/i })).toBeNull();
    expect(screen.getByText('Exam conditions: no hints, the clock runs')).toBeInTheDocument();
    fireEvent.click(await screen.findByRole('button', { name: /Open the case/ }));
    fireEvent.click(screen.getByRole('button', { name: 'See my score' }));
    expect(await screen.findByText(/You need 70% to complete it/)).toBeInTheDocument();
  });

  it('P5-1: my mastery shows every outcome, proven or not, and its quiz needs 80% with no hints', async () => {
    const mastery = { data: { ready: false, summary: { outcomes: 2, met: 1, percent: 50 }, outcomes: [
      { code: 'TS-1.1', unit: 1, area: 'Service desk', title: 'Greet the user', met: true, quiz: { questions: 12, ready: true, best: 90, met: true }, jobs: null },
      { code: 'TS-PM01-PA0101', unit: 1, area: 'Service desk', title: 'Log a call', met: false, quiz: null, jobs: { passes: 1, needed: 2, simulators: [{ id: 's1', title: 'A call comes in' }], met: false } },
    ] } };
    mockApi({
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/mastery': mastery,
      '/learn/enrolments/e1/mastery/TS-1.1': (init?: RequestInit) => init?.method === 'POST'
        ? { data: { score: 70, passed: false, correct: 0, total: 1, results: [], unit_done: false } }
        : { data: { questions: [q('a:b1', 'What do you do first?', 1)] } },
    }, learner());
    renderAt('/learn/enrolments/e1/mastery');
    expect(await screen.findByText('1 of 2 outcomes proven')).toBeInTheDocument();
    expect(screen.getByRole('meter', { name: 'My mastery' })).toHaveAttribute('aria-valuenow', '50');
    expect(screen.getByRole('link', { name: /Clean passes 1\/2/ })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/s1?run=job');
    fireEvent.click(screen.getByRole('link', { name: /Quiz 90%/ }));
    expect(await screen.findByRole('heading', { name: 'Mastery quiz: TS-1.1' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Hint/i })).toBeNull();
    fireEvent.click(await screen.findByRole('button', { name: /Open the case/ }));
    fireEvent.click(screen.getByRole('button', { name: 'See my score' }));
    expect(await screen.findByText(/You need 80% to complete it/)).toBeInTheDocument();
  });

  it('P5-2: the confidence meter flags "sure but not proven", and the Ready badge shows once every outcome is proven', async () => {
    const row = { code: 'TS-PM01-PA0101', unit: 1, area: 'Service desk', title: 'Log a call', met: false, quiz: null, jobs: { passes: 0, needed: 2, simulators: [], met: false }, confidence: null, flag: null };
    const view = (r: object, badge: object | null = null) => ({ data: { badge, ready: badge !== null, summary: { outcomes: 1, met: 0, percent: 0, flags: 0 }, outcomes: [{ ...row, ...r }] } });
    const fetch = mockApi({
      '/learn/enrolments/e1/mastery': view({}),
      '/learn/enrolments/e1/mastery/TS-PM01-PA0101/confidence': () => view({ confidence: 3, flag: 'confident_not_able' }),
    }, learner());
    renderAt('/learn/enrolments/e1/mastery');
    fireEvent.click(await screen.findByRole('button', { name: 'Sure' }));
    expect(await screen.findByText(/not proven yet/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Sure' })).toHaveAttribute('aria-pressed', 'true');
    const put = fetch.mock.calls.find(([u]) => String(u).endsWith('/confidence'))!;
    expect([put[1]!.method, JSON.parse(put[1]!.body as string)]).toEqual(['PUT', { level: 3 }]);
    expect(screen.queryByText('Ready badge earned')).toBeNull();
  });

  it('P5-2: the Ready badge card', async () => {
    mockApi({ '/learn/enrolments/e1/mastery': { data: { badge: { id: 'b9', title: 'Ready: Systems Support', url: 'https://ubuntu.example/badge/x', shared: true }, ready: true,
      summary: { outcomes: 0, met: 0, percent: 100, flags: 0 }, outcomes: [] } } }, learner());
    renderAt('/learn/enrolments/e1/mastery');
    expect(await screen.findByText('Ready badge earned')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Copy link' })).toBeInTheDocument();
  });

  it('the coach answers about the unit and shows the questions left today', async () => {
    const fetch = mockApi({
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/practice/practice/1': { data: { questions: [q('a:b1', 'What do you do first?', 1)] } },
      '/learn/enrolments/e1/ask': { data: { answer: 'Always switch off and unplug first.', left: 29 } },
    }, learner());
    renderAt('/learn/enrolments/e1/practice/practice/1');
    fireEvent.click(await screen.findByRole('button', { name: 'Ask the coach' }));
    fireEvent.change(await screen.findByLabelText('Type your question…'), { target: { value: 'Why unplug first?' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ask' }));
    expect(await screen.findByText('Always switch off and unplug first.')).toBeInTheDocument();
    expect(screen.getByText('29 questions left today')).toBeInTheDocument();
    const post = fetch.mock.calls.find(([u]) => String(u).endsWith('/ask'))!;
    expect(JSON.parse(post[1]!.body as string)).toMatchObject({ question: 'Why unplug first?', unit: 1, lesson_id: null });
  });

  it('J2: a unit badge shares its link, and the public page shows first name and initial with a plain note', async () => {
    const open = vi.spyOn(window, 'open').mockImplementation(() => null);
    mockApi({
      '/learn/enrolments/e1/path': path, '/learn/enrolments/e1/activities': { data: { progress: 60, activities: [] } },
      '/learn/enrolments/e1/badges': { data: [{ id: 'b1', unit: 1, title: 'US 14913: Safety', credits: 5, issued_on: '2027-03-01', shared: true, url: 'https://ubuntu.example/badge/tok' }] },
    }, learner());
    renderAt('/learn/enrolments/e1');
    expect(await screen.findByRole('region', { name: 'My badges' })).toHaveTextContent('US 14913: Safety');
    fireEvent.click(screen.getByRole('button', { name: 'Share: US 14913: Safety' }));
    await waitFor(() => expect(open).toHaveBeenCalledWith(expect.stringContaining(encodeURIComponent('https://ubuntu.example/badge/tok')), '_blank', 'noopener'));
    open.mockRestore();
  });

  it('J2: the public badge page', async () => {
    mockApi({ '/badges/tok': { data: { learner: 'Sipho N.', academy: 'Muzhi Academy', programme: 'Technical Support', unit: 1, title: 'US 14913: Safety', credits: 5, issued_on: '2027-03-01' } } });
    renderAt('/badge/tok');
    expect(await screen.findByRole('heading', { name: 'US 14913: Safety' })).toBeInTheDocument();
    expect(screen.getByText('Sipho N. completed')).toBeInTheDocument();
    expect(screen.getByText(/It is not a QCTO assessment result/)).toBeInTheDocument();
  });
});
