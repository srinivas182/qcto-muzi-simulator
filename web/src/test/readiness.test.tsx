import { fireEvent, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

/** U4-1: readiness per programme and topic, and Generate missing with the cost and the budget shown first. */
describe('U4-1 readiness', () => {
  it('shows each programme\'s topics, and the cost against the budget before generating', async () => {
    const month = { spent: 120.5, budget: 500, left: 379.5, calls: 40 };
    const calls = mockApi({
      '/platform/readiness': { data: { month, programmes: [{ code: 'technical-support', title: 'Technical Support', version: 3, ready: 1, partly: 1, missing: 1, percent: 33,
        topics: [{ number: 1, title: 'Boot faults', lessons: 2, simulators: 3, questions: 8, status: 'ready' }, { number: 2, title: 'Printers', lessons: 1, simulators: 0, questions: 2, status: 'partly' }, { number: 3, title: 'Security', lessons: 0, simulators: 0, questions: 0, status: 'missing' }] }] } },
      '/platform/programmes/technical-support/build/estimate': { data: { counts: { lesson: 1, simulator: 2, assessment: 2 }, estimate: { items: 5, zar: 12.4 }, month, ai: true } },
      '/platform/programmes/technical-support/build': { data: { status: 'running' } },
    }, session({ area: 'platform', tenant: null, permissions: ['content.author', 'settings.manage'], navigation: nav('hq', 'hq.readiness') }));
    renderAt('/hq/readiness');
    expect(await screen.findByRole('heading', { name: 'Readiness' })).toBeInTheDocument();
    expect(await screen.findByText((_, el) => el?.tagName === 'P' && (el.textContent ?? '').startsWith('R120.50 / R500.00'))).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Topic 2, Printers: Partly ready (1 lessons, 0 simulators, 2 questions)' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Generate missing' }));
    const dialog = await screen.findByRole('dialog');
    expect(await within(dialog).findByText('5 items, about R12.40.')).toBeInTheDocument();
    expect(within(dialog).getByText('Spent this month: R120.50 of R500.00; R379.50 left.')).toBeInTheDocument();
    fireEvent.click(within(dialog).getByRole('button', { name: 'Generate 5 items' }));
    expect(await screen.findByText(/Started: each item goes live/)).toBeInTheDocument();
    const body = JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith('/build') && (i as RequestInit)?.method === 'POST')![1] as RequestInit).body));
    expect(body).toEqual({ kinds: ['lesson', 'simulator', 'assessment'], videos: false });
  });
});
