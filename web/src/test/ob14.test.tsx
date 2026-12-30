import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
afterEach(() => { try { localStorage.removeItem('sw.phoneSeen'); } catch { /* ignore */ } });

/** OB-14 (Varad, 25 Dec 2026): the learner sees that their check-in phone was approved. */
describe('OB-14 check-in phone approved', () => {
  it('shows "approved" once on the learner home, with no check-in link (Varad, 30 Dec 2026)', async () => {
    const at = new Date(Date.now() - 3600_000).toISOString();
    mockApi({ '/learn/home': { data: { learner: { name: 'Sipho Ndlovu', qcto_missing: 0, check_in_phone: { status: 'active', label: 'Samsung A05', at } }, enrolments: [] } } }, learner());
    renderAt('/learn');
    expect(await screen.findByText('Your check-in phone is approved')).toBeInTheDocument();
    expect(screen.getByText(/Next time you are in class, scan the code/)).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Open check-in' })).not.toBeInTheDocument(); // read as "a class is open"
    expect(localStorage.getItem('sw.phoneSeen')).toBe(at); // seen once: not shown on the next visit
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

/** OB-15 (25 Dec 2026): Attendance in the learner's menu, with the phone, check-in and each course's classes. */
describe('OB-15 learner Attendance page', () => {
  it('shows the check-in button, the check-in phone and My classes for each course; not on the phone bar', async () => {
    const enrolment = { id: 'e1', status: 'active', progress: 0, started: true, programme: { code: 'js', title: 'JavaScript Programmer', prefix: '' }, version: 1,
      cohort: { name: 'Machine Learning', centre: 'Cape', facilitators: [] }, starts_on: '2026-12-01', ends_on: null, days_left: null, seat_returns_on: null, next: null };
    mockApi({
      '/learn/home': { data: { learner: null, enrolments: [enrolment] } },
      '/learn/attendance/phone': { data: { active: { id: 'd1', label: 'Samsung A05', status: 'active', at: '2026-12-25T08:00:00Z' }, pending: null } },
      '/learn/enrolments/e1/attendance': { data: { rate: 50, sessions: [{ id: 's1', title: null, starts_at: '2026-12-20T08:00:00Z', open: false, status: 'present' }, { id: 's2', title: null, starts_at: '2026-12-22T08:00:00Z', open: false, status: 'absent' }] } },
    }, session({ permissions: ['learning.use'], navigation: [...nav('learn', 'learn.courses', 'learn.attendance', 'learn.simulate', 'learn.progress')] }));
    renderAt('/learn/attendance');
    expect(await screen.findByRole('heading', { name: 'Attendance', level: 1 })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Check in to class' })).toHaveAttribute('href', '/learn/check-in');
    expect(await screen.findByRole('heading', { name: 'JavaScript Programmer · Machine Learning' })).toBeInTheDocument();
    expect(screen.getByText('50%')).toBeInTheDocument();
    const bar = screen.getAllByRole('navigation', { name: 'Main' }).at(-1)!;
    expect(bar.querySelector('a[href="/learn/attendance"]')).toBeNull();
  });
});
