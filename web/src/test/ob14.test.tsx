import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
afterEach(() => { try { localStorage.removeItem('sw.phoneSeen'); } catch { /* ignore */ } });

/** OB-14 (Varad, 25 Dec 2026): the learner sees that their check-in phone was approved. */
describe('OB-14 check-in phone approved', () => {
  it('shows "approved" on the learner home for a week, until closed', async () => {
    const at = new Date(Date.now() - 3600_000).toISOString();
    mockApi({ '/learn/home': { data: { learner: { name: 'Sipho Ndlovu', qcto_missing: 0, check_in_phone: { status: 'active', label: 'Samsung A05', at } }, enrolments: [] } } }, learner());
    renderAt('/learn');
    expect(await screen.findByText('Your check-in phone is approved')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Open check-in' })).toHaveAttribute('href', '/learn/check-in');
    fireEvent.click(screen.getByRole('button', { name: 'Close' }));
    await waitFor(() => expect(screen.queryByText('Your check-in phone is approved')).not.toBeInTheDocument());
    expect(localStorage.getItem('sw.phoneSeen')).toBe(at);
  });

  it('does not show it for an old approval or a phone still waiting', async () => {
    mockApi({ '/learn/home': { data: { learner: { name: 'Sipho Ndlovu', qcto_missing: 0, check_in_phone: { status: 'active', label: null, at: '2026-01-01T08:00:00Z' } }, enrolments: [] } } }, learner());
    renderAt('/learn');
    await screen.findByRole('heading', { level: 1 });
    expect(screen.queryByText('Your check-in phone is approved')).not.toBeInTheDocument();
  });

  it('My account shows where the check-in phone stands', async () => {
    mockApi({
      '/auth/sign-in-methods': { data: { email: null, phone: '+27825550101', has_password: false } },
      '/learn/attendance/phone': { data: { active: { id: 'd1', label: 'Samsung A05', status: 'active', at: '2026-12-25T08:00:00Z' }, pending: null } },
    }, learner());
    renderAt('/account');
    const card = await screen.findByRole('region', { name: 'Your check-in phone' });
    expect(card).toHaveTextContent('Approved');
    expect(card).toHaveTextContent(/Samsung A05 was approved on .*2026/);
  });
});
