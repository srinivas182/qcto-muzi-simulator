import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { AttemptsReport, MarksRow } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';
import { MarksBook } from '../components/reports/MarksBook';
import { TriesReport } from '../components/reports/TriesReport';
import { render } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router';
import { I18nProvider } from '../lib/i18n';

const wrap = (ui: React.ReactNode) => render(<QueryClientProvider client={new QueryClient()}><I18nProvider><MemoryRouter>{ui}</MemoryRouter></I18nProvider></QueryClientProvider>);

/** U3-2: every try and assessment attempt, the consolidated mark and the class marks book. */
describe('U3-2 reports', () => {
  it('shows the consolidated mark, mid and final apart, topics, assessment attempts and every try', async () => {
    const r: AttemptsReport = {
      consolidated: { mark: 70, topics: 2, with_job: 2 },
      topics: [{ unit: 1, title: 'Boot faults', practice: 1, jobs: 2, best_job: 90, passed: true }, { unit: 2, title: 'Printers', practice: 0, jobs: 1, best_job: 50, passed: false }],
      simulators: [{ id: 't1', at: '2027-02-10T09:00:00Z', activity_id: 's1', title: 'A PC won’t boot', family: 'Boot faults', level: 2, unit: 1, mode: 'job', seconds: 610, limit_seconds: 900, timed_out: false, away: 1, score: 90, passed: true, completed: true, criteria: [{ outcome: 'TS-2.2', right: 3, total: 4 }] },
        { id: 't2', at: '2027-02-09T09:00:00Z', activity_id: 's1', title: 'A PC won’t boot', family: 'Boot faults', level: 1, unit: 1, mode: 'practice', seconds: 400, limit_seconds: null, timed_out: false, away: 0, score: 60, passed: false, completed: true, criteria: [] }],
      assessments: [{ id: 'a1', stage: 'mid', attempt: 1, started_at: '2027-02-11T09:00:00Z', deadline_at: '2027-02-11T10:00:00Z', a_submitted: true, finished: true, minutes_taken: 41, score: 58, passed: false, weak_units: [2], next_try_at: null,
        part_a: { score: 50, units: [{ unit: 1, right: 4, asked: 5, percent: 80 }] }, part_b: { score: 65, jobs: [{ id: 's2', unit: 2, title: 'Printer offline', score: 65, passed: false, seconds: 900 }] } }],
      mid: { best: 58, tries: 1, passed: false }, final: { best: null, tries: 0, passed: false },
    };
    mockApi({ '/enrolments/e1/attempts': { data: r } }, session({ permissions: ['reports.view', 'reports.export'], navigation: nav('admin') }));
    renderAt('/admin'); // signs the harness in; the report renders on its own below
    wrap(<TriesReport eid="e1" name="Sipho" />);
    const section = await screen.findByRole('region', { name: 'Tries and marks' });
    expect(within(section).getByText('70%')).toBeInTheDocument();
    expect(within(section).getByText('58% · 1 attempt(s)')).toBeInTheDocument();
    expect(within(section).getByText('Not tried')).toBeInTheDocument();
    expect(within(section).getByText('Every simulator try (2)')).toBeInTheDocument();
    expect(within(section).getByText('TS-2.2 3/4')).toBeInTheDocument();
    expect(within(section).getByText('Left the screen 1×')).toBeInTheDocument();
    within(section).getByRole('radio', { name: 'Practice' }).click();
    expect(await within(section).findByText('6:40')).toBeInTheDocument();
  });

  it('the class marks book lists each learner with the consolidated mark and the assessments', async () => {
    const rows: MarksRow[] = [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', consolidated: 70, topics_passed: 1, topics: 2, practice_tries: 1, job_tries: 3, jobs_passed: 2, mid: { best: 58, tries: 1, passed: false }, final: { best: null, tries: 0, passed: false }, last_active: null }];
    mockApi({ '/cohorts/c1/marks': { data: rows } }, session({ permissions: ['reports.view'], navigation: nav('admin') }));
    renderAt('/admin');
    wrap(<MarksBook cohortId="c1" name="TS Feb" />);
    const book = await screen.findByRole('region', { name: 'Marks book' });
    expect(await within(book).findByRole('link', { name: 'Sipho Ndlovu' })).toHaveAttribute('href', '/reports/learners/e1');
    expect(within(book).getByText('58% (1)')).toBeInTheDocument();
  });
});
