import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';
import { project } from './fixtures-project';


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
