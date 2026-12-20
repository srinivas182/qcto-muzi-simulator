import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.details', 'learn.documents', 'learn.account') });
const E = '01a293f2-f9f0-7f4b-9b71-fbe7bb481818';

/** 5c-3: induction first, the name-correction request, and a clear line instead of a chip per step. */
describe('5c-3 learning start', () => {
  it('a programme opens only after its induction is signed', async () => {
    mockApi({ '/learn/inductions': { data: [{ enrolment_id: E, programme: 'Technical Support', class: 'TS Feb' }] }, '/learn/me/qcto': { data: { missing: [] } } }, learner());
    renderAt(`/learn/enrolments/${E}`);
    const gate = await screen.findByRole('dialog', { name: 'Sign your induction first' });
    expect(within(gate).getByRole('link', { name: 'Read and sign my induction' })).toHaveAttribute('href', `/learn/enrolments/${E}/induction`);
  });

  it('the learner asks the academy to correct their name', async () => {
    const calls = mockApi({ '/learn/me/name': (init?: RequestInit) => ({ data: init?.method === 'POST' ? { id: 'n1', first_names: 'Srini', surname: 'Kumar', reason: 'typed Student', status: 'pending', note: null } : null }),
      '/learn/me/qcto': { data: { title: 'Mr', middle_name: null, alt_id_type: null, nationality_code: 'SA', citizen_status: 'SA', immigrant_status: '03', socioeconomic_code: '01', home_address: null, postal_address: null,
        province_code: '7', stats_area_code: null, flc_code: '03', flc_sor_number: null, popi_agreed_at: null, equity: null, disability_status: null, disability_rating: null, missing: [] } } }, learner());
    renderAt('/learn/details');
    const card = await screen.findByRole('region', { name: 'Your name' });
    fireEvent.click(within(card).getByRole('button', { name: 'My name is wrong' }));
    fireEvent.change(within(card).getByLabelText('First names (as on your ID)'), { target: { value: 'Srini' } });
    fireEvent.change(within(card).getByLabelText('Surname (as on your ID)'), { target: { value: 'Kumar' } });
    fireEvent.change(within(card).getByLabelText('What is wrong?'), { target: { value: 'typed Student' } });
    fireEvent.click(within(card).getByRole('button', { name: 'Ask my academy' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/learn/me/name') && (i as RequestInit)?.method === 'POST')).toBe(true));
    expect(await within(card).findByText('Asked: Srini Kumar. Waiting for your academy.')).toBeInTheDocument();
  });
});
