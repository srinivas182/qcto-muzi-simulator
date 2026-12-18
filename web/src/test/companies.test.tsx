import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

/** U7-2b: a contracting company's back office: its learners on the project and placing them with a mentor. */
describe('U7-2b company back office', () => {
  it('shows the access end date and places a learner, with the mentor ratio warning', async () => {
    const contact = session({ permissions: ['company.portal'], navigation: nav('company') });
    const calls = mockApi({
      '/company': { data: [{ project_id: 'p1', project: 'MICT TS 2027', company: 'Vodacom', ends_on: '2027-05-31', learners: 2 }] },
      '/company/projects/p1': { data: { access: { ends_on: '2027-05-31', days_left: 91 }, company: { name: 'Vodacom' }, project: { id: 'p1', name: 'MICT TS 2027', funding_seta: 'MICT SETA', mentor_ratio: 5 },
        learners: [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', class: 'TS March', centre: 'Soweto', status: 'active', placement: null }] } },
      '/company/projects/p1/learners/e1/placement': { data: { warning: 'Lerato Dube now mentors 6 learners on this project; the limit is 5. Add another mentor if you can.' } },
    }, contact);
    renderAt('/company');
    const card = await screen.findByLabelText('MICT TS 2027');
    expect(card).toHaveTextContent('Access until 2027-05-31 (91 days)');
    const row = within(card).getByRole('listitem', { name: 'Sipho Ndlovu' });
    expect(row).toHaveTextContent('Not placed yet');
    fireEvent.click(within(row).getByRole('button', { name: 'Place learner' }));
    fireEvent.change(within(row).getByLabelText("Mentor's name"), { target: { value: 'Lerato Dube' } });
    fireEvent.change(within(row).getByLabelText("Mentor's cell number"), { target: { value: '0820000000' } });
    fireEvent.click(within(row).getByRole('button', { name: 'Save placement' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/placement'))).toBe(true));
    expect(await screen.findByText(/now mentors 6 learners/)).toBeInTheDocument();
  });

  it('tells the contact when their access has ended', async () => {
    mockApi({ '/company': () => { throw Object.assign(new Error('x'), {}); } }, session({ permissions: ['company.portal'], navigation: nav('company') }));
    renderAt('/company');
    expect(await screen.findByRole('alert')).toBeInTheDocument();
  });
});
