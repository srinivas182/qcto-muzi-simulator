import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const slot = { id: 's1', starts_at: '2027-03-10T10:00:00+02:00', minutes: 30, place: 'Vodacom World, Midrand' };

/** U7-3b: an applicant's invite-only interview page and the interviewer's board. */
describe('U7-3b interviews', () => {
  it('shows nothing until the code from the applicant\'s phone is entered, then books a time after the screening questions', async () => {
    const booked = { status: 'booked', outcome: null, with: 'Vodacom', booked: slot, slots: [], screening: [] };
    const calls = mockApi({
      '/interview/tok': { data: { provider: 'Julocode', programme: 'Technical Support', first_name: 'Sipho', phone_hint: '••• 101' } },
      '/interview/tok/code': { data: { sent: true } },
      '/interview/tok/verify': { data: { session: 'sess' } },
      '/interview/tok/view': { data: { status: 'invited', outcome: null, with: 'Vodacom', booked: null, slots: [slot], screening: [{ question: 'Which port does HTTPS use?', options: ['21', '443'] }] } },
      '/interview/tok/book': { data: booked },
    }, null);
    renderAt('/interview/tok');
    expect(await screen.findByText('Hello Sipho, choose your interview time')).toBeInTheDocument();
    expect(screen.queryByText('Choose a time')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Send my code' }));
    fireEvent.change(await screen.findByLabelText('Code from the SMS or WhatsApp'), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Open' }));
    fireEvent.click(await screen.findByLabelText('443'));
    const book = screen.getByRole('button', { name: 'Book this time' });
    expect(book).toBeDisabled();
    fireEvent.click(screen.getByRole('radio', { name: /Vodacom World, Midrand/ }));
    fireEvent.click(book);
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/book'))).toBe(true));
    const init = calls.mock.calls.find(([u]) => String(u).endsWith('/book'))![1] as RequestInit;
    expect(JSON.parse(String(init.body))).toEqual({ slot_id: 's1', answers: [1] });
    expect((init.headers as Record<string, string>)['X-Interview-Session']).toBe('sess');
    expect(await screen.findByText('Your interview is booked')).toBeInTheDocument();
  });

  it('the company records an outcome in one tap', async () => {
    const calls = mockApi({
      '/company': { data: [{ project_id: 'p1', project: 'MICT TS 2027', company: 'Vodacom', ends_on: '2027-12-31', learners: 0 }] },
      '/company/projects/p1': { data: { access: { ends_on: '2027-12-31', days_left: 300 }, company: { name: 'Vodacom' }, project: { id: 'p1', name: 'MICT TS 2027', funding_seta: 'MICT SETA', mentor_ratio: 5 }, learners: [] } },
      '/company/projects/p1/interviews': { data: { interviews: [{ id: 'i1', name: 'Sipho Ndlovu', status: 'booked', outcome: null, company: 'Vodacom', slot: { starts_at: slot.starts_at, place: slot.place }, screening: { score: 1, of: 2 }, opened: true }], slots: [] } },
      '/company/projects/p1/interviews/i1/outcome': { data: {} },
    }, session({ permissions: ['company.portal'], navigation: nav('company') }));
    renderAt('/company');
    const row = await screen.findByRole('listitem', { name: 'Sipho Ndlovu' });
    expect(row).toHaveTextContent('screening 1/2');
    fireEvent.click(screen.getByRole('button', { name: 'Appoint' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/i1/outcome'))).toBe(true));
  });
});
