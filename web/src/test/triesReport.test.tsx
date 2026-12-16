import { fireEvent, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { AttemptsReport, MarksRow } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';
import { MarksBook } from '../components/reports/MarksBook';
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
    const learner = { learner: { name: 'Sipho Ndlovu', enrolment_id: 'e1', cohort: 'TS Feb', programme: 'Technical Support', status: 'active', started_at: null, progress: 40 } };
    const paper = { ...r.assessments[0]!, paper: 'MID-7F2A', answers_kept: true, unit_titles: { 1: 'Boot faults' },
      items: [{ n: 1, unit: 1, outcome: 'TS-1.1', prompt: 'First check when a PC shows no lights?', answer: 'Power at wall', right_answer: 'Power at wall', right: true },
        { n: 2, unit: 1, outcome: 'TS-1.2', prompt: 'Three beeps on this BIOS means…', answer: 'CPU fault', right_answer: 'RAM', right: false }] };
    mockApi({ '/enrolments/e1/attempts': { data: { ...r, weak: [{ outcome: 'TS-2.2', right: 3, total: 4, percent: 75 }] } }, '/enrolments/e1/report': { data: learner }, '/enrolments/e1/course-assessments/a1': { data: paper } },
      session({ permissions: ['reports.view', 'reports.export'], navigation: nav('admin', 'admin.reports', 'assess') }));
    // U5-4a (preview T2): totals, every try with marks by outcome and replay, by topic, weak criteria.
    renderAt('/reports/learners/e1');
    expect(await screen.findByRole('heading', { name: 'Sipho Ndlovu · simulator attempts' })).toBeInTheDocument();
    const totals = await screen.findByRole('region', { name: 'Totals' });
    expect(totals).toHaveTextContent('Attempts2');
    expect(totals).toHaveTextContent('Real jobs passed1 / 1');
    expect(totals).toHaveTextContent('70%');
    expect(screen.getByText('TS-2.2 3/4')).toBeInTheDocument();
    expect(screen.getByText('Left the screen 1×')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Replay A PC won’t boot' })[0]).toHaveAttribute('href', '/assess/runs/t1');
    expect(within(screen.getByRole('region', { name: 'Weak criteria across all attempts' })).getByText('75%')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Mode'), { target: { value: 'practice' } });
    expect(await screen.findByText('6:40')).toBeInTheDocument();
    expect(screen.queryByText('10:10 / 15:00')).not.toBeInTheDocument();
    // U5-4a (preview T3): every assessment try; open one: each question, the answer, right or not.
    fireEvent.click(screen.getByRole('tab', { name: 'Assessments' }));
    const mid = await screen.findByRole('region', { name: 'Mid-course assessment' });
    expect(within(mid).getByRole('row', { name: /MID-7F2A|1/ })).toBeInTheDocument();
    expect(await screen.findByText('First check when a PC shows no lights?')).toBeInTheDocument();
    expect(screen.getByText('Right answer: RAM')).toBeInTheDocument();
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
