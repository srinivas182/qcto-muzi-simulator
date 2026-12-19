import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const topic = (number: number, title: string, over: Record<string, unknown> = {}) => ({ number, title, lessons: 1, simulators: 8, questions: 8, videos: 1, guided: true, practice: 8, job: 6, bank: 30, validated: 8, comments: 0, status: 'ready', ...over });

/** U5-3 (preview H1): the Programmes page is the readiness table, the topic grid and Generate missing with the cost first. */
describe('U5-3 HQ programmes', () => {
  it('shows what each programme needs, the topic grid, and the cost against the budget before generating', async () => {
    const month = { spent: 120.5, budget: 500, left: 379.5, calls: 40 };
    const ts = { code: 'technical-support', title: 'Technical Support', version: 3, status: 'building', ready: 1, partly: 1, missing: 1, percent: 33,
      topics: [topic(1, 'Diagnose no-start'), topic(4, 'Replace a faulty PSU', { videos: 0, practice: 3, job: 2, comments: 2, status: 'partly' }), topic(9, 'Network basics', { lessons: 0, simulators: 0, practice: 0, job: 0, guided: false, questions: 0, status: 'missing' })],
      totals: { lessons: 2, videos: 1, simulators: 2, pools: 1, quizzes: 2, bank: 60, bank_target: 90, reviews: 2 } };
    const calls = mockApi({
      '/platform/programmes': { data: [{ code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', summary: 'Support', version: 3, published_at: '2026-11-27T10:00:00Z', counts: null, draft: null, status: 'active' },
        { code: 'cyber-security-analyst', prefix: 'CSA', title: 'Cyber Security Analyst', family: 'x', summary: '', version: null, published_at: null, counts: null, draft: null, status: 'active' }] },
      '/platform/readiness': { data: { month, programmes: [ts, { code: 'cyber-security-analyst', title: 'Cyber Security Analyst', version: null, status: 'needs_curriculum', topics: [], ready: 0, partly: 0, missing: 0, percent: 0, totals: null }] } },
      '/platform/programmes/technical-support/build/estimate': { data: { counts: { lesson: 1, simulator: 2, assessment: 2, repair: 3 }, make: { lessons: 1, jobs: 4, questions: 28, repairs: 3 }, estimate: { items: 8, zar: 12.4 }, month, ai: true } },
      '/platform/programmes/technical-support/build': { data: { status: 'running' } },
    }, session({ area: 'platform', tenant: null, permissions: ['content.author', 'settings.manage', 'programmes.view', 'programmes.manage'], navigation: nav('hq.programmes') }));
    renderAt('/hq/programmes');
    expect(await screen.findByText('2 programmes · 0 live · 0 in review · 2 being built')).toBeInTheDocument();
    const row = await screen.findByRole('row', { name: /Technical Support/ });
    expect(row).toHaveTextContent('1 / 3');
    expect(row).toHaveTextContent('60 Q · need 90');
    expect(row).toHaveTextContent('60 Q · need 90'); // pools column: 1/3
    expect(screen.getByRole('row', { name: /Cyber Security Analyst/ })).toHaveTextContent('Needs curriculum');
    const grid = screen.getByRole('region', { name: 'Technical Support · readiness by topic' });
    expect(within(grid).getByRole('img', { name: 'Video: missing' })).toBeInTheDocument();
    expect(within(grid).getByRole('img', { name: 'Reviewed: 2 comments' }).closest('a')).toHaveAttribute('href', '/hq/programmes/technical-support?tab=topics&topic=4');
    const gen = screen.getByRole('region', { name: 'Generate missing · Technical Support' });
    // 19 Dec 2026: the same plan, in the same words, as Build a programme.
    expect(await within(gen).findByText('The build makes 1 lessons, about 4 simulator jobs and about 28 questions; the mid and final assessments are drawn from them.')).toBeInTheDocument();
    expect(within(gen).getByText(/It also repairs 3 tests that can't go live yet/)).toBeInTheDocument();
    expect(within(gen).getByText('Spent this month: R120.50 of R500.00; R379.50 left.')).toBeInTheDocument();
    fireEvent.click(within(gen).getByRole('button', { name: 'Build all · ≈ R12.40' }));
    expect(await screen.findByText(/Started: each item goes live/)).toBeInTheDocument();
    const body = JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith('/build') && (i as RequestInit)?.method === 'POST')![1] as RequestInit).body));
    expect(body).toEqual({ kinds: ['lesson', 'simulator', 'assessment'], videos: false });
  });

  it('adds a programme by name and short code, then goes to import its curriculum', async () => {
    const calls = mockApi({ '/platform/programmes': (init?: RequestInit) => (init?.method === 'POST' ? { data: { code: 'cyber-security-analyst' } } : { data: [] }), '/platform/readiness': { data: { month: { spent: 0, budget: null, left: null, calls: 0 }, programmes: [] } } },
      session({ area: 'platform', tenant: null, permissions: ['content.author', 'programmes.view', 'programmes.manage'], navigation: nav('hq.programmes', 'hq.build') }));
    renderAt('/hq/programmes');
    fireEvent.click(await screen.findByRole('button', { name: 'New programme' }));
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Cyber Security Analyst' } });
    fireEvent.change(screen.getByLabelText(/Short code/), { target: { value: 'csa' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add programme' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/platform/programmes') && (i as RequestInit)?.method === 'POST' && JSON.parse(String((i as RequestInit).body)).prefix === 'CSA')).toBe(true));
  });

  it('U6-0: shows a build with its spend and last problem, and pauses, resumes and stops it', async () => {
    const month = { spent: 40, budget: 3500, left: 3460, calls: 12 };
    const ts = { code: 'technical-support', title: 'Technical Support', version: 4, status: 'building', ready: 0, partly: 1, missing: 0, percent: 0, topics: [topic(1, 'Diagnose no-start', { status: 'partly' })],
      totals: { lessons: 1, videos: 0, simulators: 1, pools: 0, quizzes: 0, bank: 0, bank_target: 30, reviews: 0 } };
    let status = 'running';
    const items = [{ outcome: 'TS-1.1', kind: 'lesson', status: 'done', code: 'TS-L01', attempts: 1, reason: null }, { outcome: 'TS-1.2', kind: 'simulator', status: 'queued', code: null, attempts: 1, reason: 'The AI service was busy.' }, { outcome: 'TS-1.3', kind: 'lesson', status: 'queued', code: null, attempts: 0, reason: null }];
    const progress = () => ({ status, total: 3, done: 1, failed: 0, items, at: '2026-12-18T10:00:00Z', by: 'Srini', spent: 2.1, estimate: 6.3, reason: status === 'paused' ? 'Paused by Srini.' : null });
    const calls = mockApi({
      '/platform/programmes': { data: [{ code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', summary: '', version: 4, published_at: '2026-12-16T10:00:00Z', counts: null, draft: null, status: 'active' }] },
      '/platform/readiness': { data: { month, programmes: [ts] } },
      '/platform/programmes/technical-support/build/estimate': { data: { counts: { lesson: 1, simulator: 1, assessment: 1 }, make: { lessons: 1, jobs: 2, questions: 18, repairs: 0 }, estimate: { items: 3, zar: 6.3 }, month, ai: true } },
      '/platform/programmes/technical-support/build': { get data() { return { progress: progress() }; } },
      '/platform/programmes/technical-support/build/pause': () => { status = 'paused'; return { data: progress() }; },
      '/platform/programmes/technical-support/build/resume': () => { status = 'running'; return { data: progress() }; },
      '/platform/programmes/technical-support/build/stop': () => { status = 'stopped'; return { data: progress() }; },
    }, session({ area: 'platform', tenant: null, permissions: ['content.author', 'settings.manage', 'programmes.view', 'programmes.manage'], navigation: nav('hq.programmes') }));
    renderAt('/hq/programmes');
    const gen = await screen.findByRole('region', { name: 'Generate missing · Technical Support' });
    expect(await within(gen).findByText('1 of 3 · R2.10 spent of about R6.30')).toBeInTheDocument();
    expect(within(gen).getByText(/Last problem: The AI service was busy\./)).toHaveTextContent('1 will be tried once more at the end.');
    fireEvent.click(within(gen).getByRole('button', { name: 'Pause' }));
    expect(await within(gen).findByRole('button', { name: 'Resume' })).toBeInTheDocument();
    expect(within(gen).getByText('Paused.')).toBeInTheDocument();
    fireEvent.click(within(gen).getByRole('button', { name: 'Resume' }));
    expect(await within(gen).findByRole('button', { name: 'Pause' })).toBeInTheDocument();
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    fireEvent.click(within(gen).getByRole('button', { name: 'Stop' }));
    expect(await within(gen).findByText('Stopped. Everything made so far is kept.')).toBeInTheDocument();
    expect(within(gen).queryByRole('button', { name: 'Resume' })).not.toBeInTheDocument();
    expect(calls.mock.calls.filter(([u, i]) => /build\/(pause|resume|stop)$/.test(String(u)) && (i as RequestInit)?.method === 'POST')).toHaveLength(3);
  });
});
