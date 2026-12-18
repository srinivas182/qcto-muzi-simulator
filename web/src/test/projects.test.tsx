import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const ev = (key: string, counted: boolean, done: boolean, count?: number, of?: number) => ({ key, counted, done, count, of });
const project = {
  id: 'p1', name: 'MICT Technical Support 2027', funding_seta: 'MICT SETA', contract_number: 'MICT-LP-041', type: 'learnership', status: 'active', programme_ids: ['x'],
  programmes: [{ id: 'x', title: 'Technical Support', code: 'technical-support' }], starts_on: '2027-02-01', ends_on: '2028-01-31', intake_target: 25, enrolled: 9, allowance: 4500, mentor_ratio: 5,
  centres: [{ id: 'c1', name: 'Soweto', classes: 1, enrolled: 7 }, { id: 'c2', name: 'Durban', classes: 1, enrolled: 2 }], classes: [],
  sla: [{ key: 'registration', label: 'Learner registration with the SETA', due_on: '2027-03-03', done_on: null }],
  next_sla: { key: 'registration', label: 'Learner registration with the SETA', due_on: '2027-03-03', done_on: null },
  tranches: [{ id: 't1', position: 0, name: 'Tranche 1', percent: null, amount: null, due_on: '2027-03-01', status: 'open', claimed_on: null, paid_on: null,
    evidence: [ev('agreements', true, false, 3, 9), ev('registers', false, false)], ready: false }],
  next_tranche: null, flags: [{ key: 'mentor_ratio', label: 'Lerato Dube', count: 7 }, { key: 'intake_short', count: 16 }],
  available_classes: [{ id: 'k1', name: 'TS March', centre: 'Soweto', in_project: false }],
};

/** U7-2a: the SETA projects board and one project's dates, tranches and classes. */
describe('U7-2a SETA projects', () => {
  it('the board shows intake, centres and what needs attention', async () => {
    mockApi({ '/projects': { data: { projects: [project], can_manage: true, options: { types: ['learnership'], evidence: [], counted: [], programmes: [], centres: [] } } } },
      session({ permissions: ['projects.view', 'projects.manage'], navigation: nav('admin.projects') }));
    renderAt('/admin/projects');
    const card = await screen.findByLabelText('MICT Technical Support 2027');
    expect(card).toHaveTextContent('9 of 25 learners');
    expect(card).toHaveTextContent('Soweto: 7 · Durban: 2');
    expect(card).toHaveTextContent('Lerato Dube mentors 7 learners (over the limit)');
    expect(card).toHaveTextContent('Intake short by 16 learners');
    expect(card).toHaveTextContent('2 need attention');
  });

  it('a project page counts evidence, ticks the rest by hand and adds a class', async () => {
    const calls = mockApi({ '/projects/p1': { data: project }, '/projects/p1/tranches': { data: project }, '/cohorts/k1/project': { data: {} } },
      session({ permissions: ['projects.view', 'projects.manage'], navigation: nav('admin.projects') }));
    renderAt('/admin/projects/p1');
    const tranche = await screen.findByRole('listitem', { name: 'Tranche 1' });
    expect(tranche).toHaveTextContent('3/9');
    fireEvent.click(within(tranche).getByLabelText('ready'));
    fireEvent.click(screen.getByRole('button', { name: 'Save tranches' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/tranches'))).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u]) => String(u).endsWith('/tranches'))![1] as RequestInit).body));
    expect(body.tranches[0]).toMatchObject({ id: 't1', evidence: ['agreements', 'registers'], evidence_done: ['registers'] });
    fireEvent.click(within(screen.getByLabelText('Classes in this project')).getByRole('button', { name: 'Add to project' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/cohorts/k1/project'))).toBe(true));
  });
});
