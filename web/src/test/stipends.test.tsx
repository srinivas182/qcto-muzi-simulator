import { screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';
import { project } from './fixtures-project';

/** U7-4b: monthly stipend proof on the project page, for finance only. */
describe('U7-4b stipend proof', () => {
  it('shows each month with what is in or missing, and finance can open a statement', async () => {
    mockApi({
      '/projects/p1': { data: project },
      '/projects/p1/stipends': { data: [
        { month: '2027-02', payers: [{ company_id: 'c1', name: 'Vodacom', register: true, statement: false, learners_paid: null, id: 's2' }] },
        { month: '2027-01', payers: [{ company_id: 'c1', name: 'Vodacom', register: true, statement: true, learners_paid: 1, id: 's1' }] },
      ] },
    }, session({ permissions: ['projects.view', 'stipends.manage'], navigation: nav('admin.projects') }));
    renderAt('/admin/projects/p1');
    expect(await screen.findByText('2027-02')).toBeInTheDocument();
    expect(screen.getByText('Statement missing')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: 'Open statement' })).toHaveLength(1);
    expect(screen.getByRole('button', { name: 'Upload' })).toBeDisabled();
    expect(screen.getByRole('form', { name: 'Upload' })).toBeInTheDocument();
  });

  it('is hidden without stipends.manage', async () => {
    mockApi({ '/projects/p1': { data: project } }, session({ permissions: ['projects.view'], navigation: nav('admin.projects') }));
    renderAt('/admin/projects/p1');
    await screen.findByRole('listitem', { name: 'Tranche 1' });
    expect(screen.queryByRole('form', { name: 'Upload' })).toBeNull();
  });
});
