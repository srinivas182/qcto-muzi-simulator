import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { ClassReport, LearnerReport } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const report: LearnerReport = {
  learner: { name: 'Sipho Ndlovu', enrolment_id: 'e1', cohort: 'TS March', programme: 'Technical Support', status: 'active', started_at: null, progress: 42 },
  rewards: { xp: 260, level: { id: 'apprentice', number: 2, xp: 150, next: 400 }, stars: { earned: 4, max: 9 }, streak: { days: 3, today: true }, badges: [{ id: 'first_run', earned: true }] },
  attendance: { rate: 75, at_risk: true },
  simulators: [{ id: 's1', code: 'TS-S01', title: 'A slow PC', stars: 3, best: 95, runs: 4 }, { id: 's2', code: 'TS-S02', title: 'A caller can’t print', stars: 1, best: 60, runs: 2 }],
  strengths: [
    { outcome: 'TS-1.1', ratio: 0.9, status: 'strong', practise: 's1', text: 'Set up a workstation safely' },
    { outcome: 'TS-1.2', ratio: 0.3, status: 'weak', practise: 's2', text: 'Help a customer with a fault' },
    { outcome: 'TS-1.3', ratio: null, status: 'untried', practise: 's2', text: 'Log a ticket' },
  ],
  next: { outcome: 'TS-1.2', text: 'Help a customer with a fault', activity_id: 's2', title: 'A caller can’t print' },
  lessons: { done: 3, of: 8 },
  tasks: [{ id: 't1', code: 'TS-K01', title: 'Knowledge test', component: 'knowledge', kind: 'test', result: 'competent', score: 80, rounds: 1 }],
  workplace: { days: 4, confirmed_days: 3, hours: 30, confirmed_hours: 24, min_days: 20 },
  readiness: { components: { knowledge: { done: true, tasks: 1, competent: 1, date: null }, practical: { done: false, tasks: 2, competent: 0, date: null }, workplace: { done: false, tasks: 1, competent: 0, date: null } },
    blockers: [], sor_ready: false, sor: null, eisa_ready: false, qcto_missing: [] },
};

const cls: ClassReport = {
  cohort: { id: 'c1', name: 'TS March' },
  pipeline: [{ stage: 'enrolled', count: 10 }, { stage: 'started', count: 9 }, { stage: 'practising', count: 7 }, { stage: 'job_ready', count: 3 }, { stage: 'competent', count: 1 }, { stage: 'sor', count: 0 }],
  outcomes: [{ code: 'TS-1.1', text: 'Set up', strong: 6, weak: 1, tried: 8 }, { code: 'TS-1.2', text: 'Help', strong: 2, weak: 4, tried: 7 }],
  learners: [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', progress: 42, level: 2, stars: 4, attendance: 75, cells: ['strong', 'weak'], stage: 'practising', risks: [{ reason: 'attendance', action: 'call', detail: 75 }] }],
  hardest: [{ activity_id: 's2', code: 'TS-S02', title: 'A caller can’t print', step: 'verify', prompt: 'Check who she is first', outcome: 'TS-1.2', reached: 8, wrong: 6, rate: 75, common_wrong: 'Reset her password' }],
  at_risk: [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', risks: [{ reason: 'quiet', action: 'nudge' }, { reason: 'attendance', action: 'call', detail: 75 }] }],
  attendance: { average: 82 },
};

describe('Performance reports', () => {
  it('shows the learner their report as a player profile, with the next quest to play', async () => {
    mockApi({ '/learn/enrolments/e1/report': { data: report } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/report');
    expect(await screen.findByText('Sipho Ndlovu')).toBeInTheDocument();
    expect(screen.getByText('Your next quest')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Play' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/s2');
    expect(screen.getByRole('img', { name: 'Skills radar: further out is stronger' })).toBeInTheDocument();
    expect(screen.getByText('75%')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('href', expect.stringContaining('/enrolments/e1/report.pdf'));
    // Weakest first, with a link to practise it.
    const items = screen.getAllByRole('listitem').map((li) => li.textContent ?? '');
    expect(items.findIndex((x) => x.includes('Help a customer'))).toBeLessThan(items.findIndex((x) => x.includes('Set up a workstation')));
  });

  it('shows the class pipeline, the hardest step and who needs the facilitator, with a nudge', async () => {
    const calls = mockApi({ '/cohorts/c1/report': { data: cls }, '/enrolments/e1/nudge': { data: { sent: true } } },
      session({ permissions: ['reports.view', 'classes.manage', 'live_classroom.run'], navigation: nav('admin') }));
    renderAt('/admin/cohorts/c1/report');
    expect(await screen.findByText('TS March: class report')).toBeInTheDocument();
    expect(screen.getByText('Job-ready')).toBeInTheDocument();
    expect(screen.getByText('75% got it wrong first (6 of 8 runs)')).toBeInTheDocument();
    expect(screen.getByText('Most chosen wrong answer: Reset her password')).toBeInTheDocument();
    expect(screen.getByText('Needs you (1)')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Nudge' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).includes('/enrolments/e1/nudge') && (i as RequestInit).method === 'POST')).toBe(true));
    expect(screen.getByTitle('TS-1.2: Practise this')).toBeInTheDocument();
  });
});

describe('Provider and HQ reports', () => {
  const weeks = Array.from({ length: 8 }, (_, i) => ({ week: `2027-01-${String(4 + 7 * i).padStart(2, '0')}`, active: i, runs: 10 * i, passes: 5 * i, lessons: i, attendance: i ? 80 + i : null, decisions: i, competent: i }));
  it('shows eight weeks of trends, classes with what needs attention, seats and CSV links', async () => {
    mockApi({ '/reports/provider': { data: { trends: weeks, classes: [{ id: 'c1', name: 'TS March', programme: 'Technical Support', learners: 12, progress: 40, attendance: 78, below_80: 3, quiet: 2 }],
      seats: [{ id: 'p1', package: 'TS 12 months', seats: 20, used: 12, ends_on: '2027-12-31', billing: 'term' }], programmes: [{ code: 'technical-support', title: 'Technical Support', job_runs: 30, job_pass_rate: 70, decisions: 10, competent_rate: 80 }] } } },
    session({ permissions: ['reports.view', 'reports.export'], navigation: nav('admin', 'admin.reports') }));
    renderAt('/admin/reports');
    expect(await screen.findByText('TS March')).toBeInTheDocument();
    expect(screen.getByText('3 below 80%')).toBeInTheDocument();
    expect(screen.getByText('12 of 20 used')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: /^Simulator runs: / })).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'CSV' })[0]).toHaveAttribute('href', expect.stringContaining('/reports/provider.csv?table=trends'));
  });

  it('gives HQ provider counts and a programme’s hardest steps', async () => {
    mockApi({ '/platform/reports': { data: { providers: [{ id: 't1', name: 'Ubuntu Skills', status: 'active', seats: 50, used: 32, active_week: 20, last_activity: '2027-03-01T08:00:00Z', quiet: true }],
      programmes: [{ code: 'technical-support', title: 'Technical Support', simulators: 4, runs: 300, providers: 3, pass_rate: 62 }] } },
    '/platform/reports/programmes/technical-support': { data: { programme: { code: 'technical-support', title: 'Technical Support' }, simulators: [{ id: 's1', code: 'TS-S02', title: 'A caller can’t print', runs: 120, providers: 3, pass_rate: 55, average: 68,
      hardest: { activity_id: 's1', code: 'TS-S02', title: 'x', step: 'verify', prompt: 'Check who she is first', outcome: null, reached: 120, wrong: 70, rate: 58, common_wrong: 'Reset her password' } }] } } },
    session({ area: 'platform', permissions: ['providers.view'], navigation: nav('hq', 'hq.reports') }));
    renderAt('/hq/reports');
    expect(await screen.findByText('Ubuntu Skills')).toBeInTheDocument();
    expect(await screen.findByText('Going quiet')).toBeInTheDocument(); // HQ text arrives a moment after the page
    fireEvent.click(screen.getByRole('tab', { name: /Technical Support/ }));
    expect(await screen.findByText('Check who she is first')).toBeInTheDocument();
    expect(screen.getByText('Most chosen wrong answer: Reset her password')).toBeInTheDocument();
  });
});
