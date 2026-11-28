import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { CohortReadiness, Readiness } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const base: Readiness = {
  enrolment_id: 'e1', learner: 'Sipho Ndlovu', qcto_missing: [], open_moderation: 0, blockers: [], sor_ready: true, sor: null, eisa_ready: false,
  tasks: [{ id: 't1', code: 'TS-K01', title: 'Knowledge test', component: 'knowledge', kind: 'test', required: true, status: 'competent', date: '2027-03-01', detail: null }],
  components: { knowledge: { done: true, tasks: 1, competent: 1, date: '2027-03-01' }, practical: { done: true, tasks: 1, competent: 1, date: '2027-03-02' }, workplace: { done: true, tasks: 1, competent: 1, date: '2027-03-09' } },
};

describe('EISA readiness and the Statement of Results', () => {
  it('shows each learner’s components and issues the statement when ready', async () => {
    vi.stubGlobal('confirm', () => true);
    const waiting: Readiness = { ...base, enrolment_id: 'e2', learner: 'Ayanda Zulu', sor_ready: false, open_moderation: 1, qcto_missing: ['home_language'],
      components: { ...base.components, practical: { done: false, tasks: 1, competent: 1, date: null } },
      tasks: [...base.tasks, { id: 't2', code: 'TS-P01', title: 'Observed repair', component: 'practical', kind: 'observation', required: true, status: 'moderation', date: '2027-03-02', detail: null }] };
    const data: CohortReadiness = { cohort: { id: 'c1', name: 'TS Feb', qualification_id: '101869' }, learners: [waiting, base], summary: { total: 2, sor_ready: 1, sor_issued: 0, eisa_ready: 0 } };
    const calls = mockApi({ '/cohorts': { data: [{ id: 'c1', name: 'TS Feb' }] }, '/cohorts/c1/readiness': { data }, '/enrolments/e1/statement-of-results': { data: { ...base, sor: { number: 'UBUNTU-SOR-2027-00001', issued_on: '2027-03-10' } } } },
      session({ permissions: ['classes.view', 'eisa.manage'], navigation: nav('qa.eisa') }));
    renderAt('/qa/eisa');
    expect(await screen.findByText('1 waiting for moderation')).toBeInTheDocument();
    expect(screen.getByLabelText('Waiting for moderation')).toBeInTheDocument();
    expect(screen.getByText('1 missing')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Portfolio of Evidence for Sipho Ndlovu (ZIP)' }).getAttribute('href')).toMatch(/\/enrolments\/e1\/portfolio$/);
    expect(screen.getByRole('link', { name: 'Export PoE (ZIP)' }).getAttribute('href')).toMatch(/\/cohorts\/c1\/portfolio$/);
    fireEvent.click(screen.getByRole('button', { name: 'Issue' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/enrolments/e1/statement-of-results') && (i as RequestInit).method === 'POST')).toBe(true));
  });

  it('the learner sees their way to the statement and downloads it once issued', async () => {
    mockApi({ '/learn/enrolments/e1/readiness': { data: { ...base, sor: { number: 'UBUNTU-SOR-2027-00001', issued_on: '2027-03-10' } } }, '/learn/enrolments/e1/assessments': { data: [] } },
      session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/assessments');
    expect(await screen.findByText('Your Statement of Results is ready')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Download it (UBUNTU-SOR-2027-00001)' }).getAttribute('href')).toMatch(/\/enrolments\/e1\/statement-of-results$/);
  });
});
