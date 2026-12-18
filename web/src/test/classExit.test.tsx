import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { CohortDetail } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const detail = {
  id: 'c1', name: 'TS February 2027', centre: { id: 'ce1', name: 'Main campus' }, programme: { id: 'p1', code: 'technical-support', title: 'Technical Support' },
  version: 1, starts_on: '2027-02-03', ends_on: null, qcto_type: 'qualification', qcto_submitted_at: null, qcto_due_on: null, qcto_days_left: null, qcto_qualification_id: null, readiness_type: null,
  join_open: true, archived: false, learners: 2, counts: { enrolled: 2 }, facilitators: [], join_code: 'ABCD2345', free_seats: 0, enrolments: [],
} as unknown as CohortDetail;
const steps = (done: string[]) => ['sor', 'sowe', 'eisa_registration', 'eisa_result', 'certificate'].map((key) => ({ key, done: done.includes(key), done_on: done.includes(key) ? '2027-06-01' : null, reference: null }));
const exit = {
  class: 'TS February 2027', route: 'qcto', ready: 1, blocked: 1, exited: 0, left: 0,
  learners: [
    { enrolment_id: 'e1', learner: 'Sipho Ndlovu', state: 'ready', missing: [], steps: steps(['sor']), termination_report: null },
    { enrolment_id: 'e2', learner: 'Lindiwe Ndlovu', state: 'blocked', missing: ['results', 'queries'], steps: steps([]), termination_report: null },
  ],
};

/** U7-5b: "Ready for exit" on the class page. */
describe('U7-5b ready for exit', () => {
  it('shows what blocks each learner, records the next step and logs a SETA query', async () => {
    const calls = mockApi({
      '/cohorts/c1': { data: detail }, '/cohorts/c1/exit': { data: exit }, '/seta-queries': { data: [] },
      '/enrolments/e1/exit-steps/sowe': { data: {} }, '/seta-queries/new': { data: {} },
    }, session({ permissions: ['classes.view', 'learners.view', 'learners.manage'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts/c1');
    const box = within(await screen.findByLabelText('Ready for exit'));
    expect(box.getByText('1 ready · 1 with gaps · 0 exited')).toBeInTheDocument();
    expect(box.getByText('Still needed: results, open SETA query')).toBeInTheDocument();

    const sipho = within(box.getByRole('listitem', { name: 'Sipho Ndlovu' }));
    fireEvent.click(sipho.getByRole('button', { name: 'Record: Statement of Work Experience' }));
    fireEvent.change(sipho.getByLabelText('Reference'), { target: { value: 'SOWE-1' } });
    fireEvent.click(sipho.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/enrolments/e1/exit-steps/sowe') && (i as RequestInit).method === 'PUT')).toBe(true));

    fireEvent.change(box.getByLabelText('What the SETA asked'), { target: { value: 'ID copy is not certified.' } });
    fireEvent.click(box.getByRole('button', { name: 'Log query' }));
    await waitFor(() => {
      const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/seta-queries') && (i as RequestInit | undefined)?.method === 'POST');
      expect(JSON.parse(String((post![1] as RequestInit).body))).toMatchObject({ cohort_id: 'c1', summary: 'ID copy is not certified.' });
    });
  });
});
