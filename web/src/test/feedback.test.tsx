import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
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

describe('U2-3b tester feedback', () => {
  it('a tester marks a step "Needs a change" with a comment, from the step bar', async () => {
    const fetch = mockApi({
      '/learn/enrolments/e1/lessons/a1': { data: lesson },
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/feedback': { data: { id: 'f1' } },
    }, learner());
    renderAt('/learn/enrolments/e1/lessons/a1');
    const bar = await screen.findByRole('navigation', { name: 'Steps in this topic' });
    fireEvent.click(within(bar).getByRole('button', { name: /Give feedback/ }));
    const dialog = await screen.findByRole('dialog', { name: 'Feedback on this step' });
    const send = within(dialog).getByRole('button', { name: 'Send to HQ' });
    expect(send).toBeDisabled();
    fireEvent.click(within(dialog).getByRole('radio', { name: 'Needs a change' }));
    expect(send).toBeDisabled(); // a change needs a comment
    fireEvent.change(within(dialog).getByRole('textbox', { name: /What should change/ }), { target: { value: 'Wait 30 seconds, not 10.' } });
    fireEvent.click(send);
    expect(await screen.findByText('Thanks: sent to HQ.')).toBeInTheDocument();
    const post = fetch.mock.calls.find(([u, init]) => String(u).endsWith('/feedback') && (init as RequestInit | undefined)?.method === 'POST')!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ step: 'lesson:a1', verdict: 'change', activity_id: 'a1', body: 'Wait 30 seconds, not 10.', quote: null });
  });

  it('U5-4c (preview R1): in review mode a banner and the panel beside the step: feedback, earlier notes, and sign-off', async () => {
    localStorage.setItem('sw.review', '1');
    let mine = { signed_off: [] as number[], items: [{ id: 'f0', step: 'job:s1', verdict: 'change', body: 'Real job time too short', quote: null, fixed: false, at: '2026-12-15T10:00:00Z' }] };
    const fetch = mockApi({
      '/learn/enrolments/e1/lessons/a1': { data: lesson },
      '/learn/enrolments/e1/path': path,
      '/learn/enrolments/e1/feedback': (init?: RequestInit) => {
        if (init?.method === 'POST') { const b = JSON.parse(String(init.body)); if (String(b.step).startsWith('topic:')) mine = { ...mine, signed_off: [1] }; return { data: { id: 'f9' } }; }
        return { data: mine };
      },
    }, learner());
    renderAt('/learn/enrolments/e1/lessons/a1');
    expect(await screen.findByText(/Review mode: you see exactly what learners see/)).toBeInTheDocument();
    expect(await screen.findByText('0 of 1 topics reviewed')).toBeInTheDocument();
    fireEvent.click(await screen.findByRole('button', { name: 'Give feedback on this step' })); // opens beside the step on wide screens
    const panel = await screen.findByRole('complementary', { name: 'Give feedback on this step' });
    expect(within(panel).getByText('Real job time too short')).toBeInTheDocument();
    expect(within(panel).getByText('With HQ')).toBeInTheDocument();
    fireEvent.click(within(panel).getByRole('radio', { name: 'Looks right' }));
    fireEvent.click(within(panel).getByRole('button', { name: 'Send to HQ' }));
    await waitFor(() => expect(fetch.mock.calls.some(([u, i]) => String(u).endsWith('/feedback') && (i as RequestInit | undefined)?.method === 'POST')).toBe(true));
    fireEvent.click(within(panel).getByRole('button', { name: "I've reviewed this topic" }));
    expect(await within(panel).findByText('You signed off this topic')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Give feedback/ })).not.toBeInTheDocument();
  });

  it('HQ sees wrong first, opens the studio to fix it, and marks it done', async () => {
    const item = (id: string, verdict: string, body: string | null) => ({ id, step: verdict === 'wrong' ? 'job:s1' : 'lesson:a1', verdict, body, quote: verdict === 'wrong' ? 'opened while plugged in' : null, created_at: '2026-12-15T10:00:00Z',
      resolved_at: null, resolved_by: null, academy: 'Muzhi Academy', programme: 'Technical Support', programme_code: 'technical-support',
      activity: verdict === 'wrong' ? { id: 's1', title: 'A PC won’t boot', kind: 'scenario' } : { id: 'a1', title: 'Working safely inside a PC', kind: 'lesson' }, author: 'Lindiwe' });
    const fetch = mockApi({
      '/platform/feedback': { data: { counts: { open: 2, right: 0, change: 1, wrong: 1 }, items: [item('f2', 'wrong', 'The real job lets you open the case while plugged in.'), item('f1', 'change', 'Wait 30 seconds.')] } },
      '/platform/feedback/f2': { data: { counts: { open: 1, right: 0, change: 1, wrong: 0 }, items: [] } },
    }, session({ area: 'platform', permissions: ['content.review'], navigation: nav('hq.feedback'), tenant: null }));
    renderAt('/hq/feedback');
    expect(await screen.findByRole('heading', { name: 'Tester feedback' })).toBeInTheDocument();
    expect(await screen.findByText('1 wrong')).toBeInTheDocument();
    const rows = [screen.getByText('A PC won’t boot').closest('li'), screen.getByText('Working safely inside a PC').closest('li')] as HTMLElement[];
    expect(rows[0]).toHaveTextContent('Wrong or unsafe');
    expect(rows[0]).toHaveTextContent('Technical Support · Real job · Muzhi Academy · Lindiwe');
    expect(rows[0]).toHaveTextContent('“opened while plugged in”');
    expect(within(rows[0]!).getByRole('link', { name: 'Open to fix' })).toHaveAttribute('href', '/hq/programmes/technical-support/scenarios/s1');
    expect(within(rows[1]!).getByRole('link', { name: 'Open to fix' })).toHaveAttribute('href', '/hq/programmes/technical-support/lessons/a1');
    fireEvent.click(within(rows[0]!).getByRole('button', { name: 'Mark done' }));
    await waitFor(() => expect(fetch.mock.calls.some(([u, init]) => String(u).endsWith('/platform/feedback/f2') && (init as RequestInit | undefined)?.method === 'PATCH')).toBe(true));
  });
});
