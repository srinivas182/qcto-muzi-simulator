import { screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { HqReport, StaffTodayData } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

describe('Role dashboards (R1–R2, 13 Dec 2026)', () => {
  it('a provider home shows today: numbers, my classes, registers and what waits for assessment', async () => {
    const today: StaffTodayData = {
      numbers: { learners: 42, attendance_week: 86, at_risk: 3, runs_week: 120 },
      registers: [{ id: 'r1', cohort: { id: 'c1', name: 'TS Feb' }, title: null, place: 'centre', starts_at: '2027-02-10T07:00:00Z', ends_at: '2027-02-10T10:00:00Z', grace_minutes: 10, closed: false,
        counts: { present: 10, late: 2, absent: 1, excused: 0, waiting: 5, flagged: 0 } as never }],
      classes: [{ id: 'c1', name: 'TS Feb' }],
      assess: { runs: 2, observe: 1, mark: 0, next: [{ kind: 'run', id: 'a1', enrolment_id: 'e1', learner: 'Sipho Ndlovu', cohort: 'TS Feb', task: { id: 't1', code: 'TS-P01', title: 'Take a service-desk call' }, round: 1, rounds_allowed: 3, score: 82, passed: true, critical: false }] },
    };
    mockApi({
      '/staff/today': { data: today },
      '/teach/classes': { data: { own: true, classes: [{ id: 'c1', name: 'TS Feb', programme: 'Technical Support', centre: 'Durban', starts_on: '2027-02-01', ends_on: null, learners: 18, progress: 34, quiet: 2, units: [] }] } },
    }, session({ permissions: ['staff.manage'], navigation: nav('admin', 'teach', 'assess') }));
    renderAt('/admin');
    const numbers = await screen.findByRole('region', { name: 'At a glance' });
    expect(numbers).toHaveTextContent('42');
    expect(numbers).toHaveTextContent('86%');
    expect(await screen.findByRole('link', { name: 'TS Feb' })).toHaveAttribute('href', '/admin/cohorts/c1');
    expect(screen.getByText('2 quiet for 7+ days')).toBeInTheDocument();
    expect(screen.getByText('2 runs · 1 observations · 0 tests to mark')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Sipho Ndlovu/ })).toHaveAttribute('href', '/assess/runs/a1');
    expect(screen.getByRole('link', { name: /TS Feb.*12 of 18 in/ })).toHaveAttribute('href', '/teach/attendance/r1');
  });

  it('U3-1: needs you today with a one-click reminder, who is learning now, and the seats', async () => {
    const today: StaffTodayData = {
      needs: [{ id: 'quiet', count: 3, to: '/admin/reports', action: 'nudge' }, { id: 'judge', count: 2, to: '/assess', action: null }],
      live: { count: 1, people: [{ name: 'Thandi', activity: 'A PC won’t boot', mode: 'job', minutes: 4 }] },
      seats: { used: 18, total: 25, ending_soon: 0 },
    };
    const calls = mockApi({ '/staff/today': { data: today }, '/staff/today/nudge-quiet': { data: { sent: 2, skipped: 1 } } },
      session({ permissions: ['staff.manage', 'learners.manage'], navigation: nav('admin') }));
    renderAt('/admin');
    const needs = await screen.findByRole('region', { name: 'Needs you today' });
    expect(within(needs).getByText('3 learner(s) quiet for a week')).toBeInTheDocument();
    expect(within(needs).getByText('2 result(s) waiting for your judgement')).toBeInTheDocument();
    within(needs).getByRole('button', { name: 'Remind them' }).click();
    expect(await screen.findByText('Reminders sent: 2. Skipped (reminded this week or turned off): 1.')).toBeInTheDocument();
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/staff/today/nudge-quiet') && (i as RequestInit).method === 'POST')).toBe(true);
    const live = screen.getByRole('region', { name: 'Learning now' });
    expect(live).toHaveTextContent('Thandi · A PC won’t boot');
    expect(screen.getByRole('link', { name: /Seats in use/ })).toHaveTextContent('18 / 25');
  });

  it('HQ home shows the platform at a glance, programmes and quiet providers', async () => {
    const report: HqReport = {
      providers: [{ id: 'p1', name: 'Muzhi Academy', status: 'active', seats: 50, used: 20, active_week: 12, last_activity: null, quiet: false },
        { id: 'p2', name: 'Quiet College', status: 'active', seats: 10, used: 4, active_week: 0, last_activity: null, quiet: true }],
      programmes: [{ code: 'technical-support', title: 'Technical Support', simulators: 33, runs: 340, providers: 2, pass_rate: 71 }],
    };
    mockApi({ '/platform/reports': { data: report }, '/platform/review-queue': { data: [{ id: 'x' }, { id: 'y' }] } },
      session({ area: 'platform', tenant: null, permissions: ['providers.view', 'content.review'], navigation: nav('hq', 'hq.reports', 'hq.review') }));
    renderAt('/hq');
    const numbers = await screen.findByRole('region', { name: 'At a glance' });
    expect(numbers).toHaveTextContent('24 / 60');
    expect(within(numbers).getByRole('link', { name: /Waiting for expert review/ })).toHaveTextContent('2');
    expect(await screen.findByRole('link', { name: 'Technical Support' })).toHaveAttribute('href', '/hq/programmes/technical-support');
    expect(screen.getByRole('link', { name: /Quiet College/ })).toHaveAttribute('href', '/hq/providers/p2');
  });
});
