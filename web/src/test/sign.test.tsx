import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

/** U7-3c: signing with code, typed name and mandatory location; the provider's contracts card. */
describe('U7-3c signing', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('cannot sign until the location is shared, and sends name, location and bank account', async () => {
    const geo = { getCurrentPosition: vi.fn((ok: (p: { coords: { latitude: number; longitude: number; accuracy: number } }) => void) => ok({ coords: { latitude: -26.25, longitude: 27.86, accuracy: 18 } })) };
    vi.stubGlobal('navigator', { ...navigator, geolocation: geo });
    const calls = mockApi({
      '/sign/tok': { data: { provider: 'Julocode', name: 'Sipho Ndlovu', role: 'learner', status: 'pending', phone_hint: '••• 101', learner: 'Sipho Ndlovu' } },
      '/sign/tok/code': { data: { sent: true } }, '/sign/tok/verify': { data: { session: 'sess' } },
      '/sign/tok/view': { data: { status: 'pending', documents: [{ id: 'd1', number: 'D27ABC', title: 'Learnership agreement' }], bank_needed: true } },
      '/sign/tok/sign': { data: { status: 'signed', flag: null } },
    }, null);
    renderAt('/sign/tok');
    fireEvent.click(await screen.findByRole('button', { name: 'Send my code' }));
    fireEvent.change(await screen.findByLabelText('Code from the SMS or WhatsApp'), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Open' }));
    expect(await screen.findByRole('button', { name: /Learnership agreement/ })).toBeInTheDocument();
    const bank = screen.getByLabelText('Where your allowance is paid');
    for (const [label, value] of [['Account holder', 'S Ndlovu'], ['Bank', 'Capitec'], ['Account number', '1234567890'], ['Branch code', '470010']]) {
      fireEvent.change(within(bank).getByLabelText(label!), { target: { value } });
    }
    fireEvent.change(screen.getByLabelText('Type your full name: Sipho Ndlovu'), { target: { value: 'Sipho Ndlovu' } });
    const sign = screen.getByRole('button', { name: 'Sign the documents' });
    expect(sign).toBeDisabled(); // no location yet
    expect(screen.getByRole('button', { name: 'Share my location' })).toBeDisabled(); // consent first
    fireEvent.click(screen.getByRole('checkbox', { name: /share my location with this signature/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Share my location' }));
    expect(await screen.findByText('Location shared (within 18 m)')).toBeInTheDocument();
    fireEvent.click(sign);
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/sign/tok/sign'))).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u]) => String(u).endsWith('/sign/tok/sign'))![1] as RequestInit).body));
    expect(body).toMatchObject({ name: 'Sipho Ndlovu', consent: true, latitude: -26.25, longitude: 27.86, accuracy: 18, bank: { holder: 'S Ndlovu', account: '1234567890', type: 'savings' } });
    expect(await screen.findByLabelText(/^Signed\. Thank you/)).toBeInTheDocument();
  });

  it('the provider sees who signed, far-away flags, and can resend or sign in person', async () => {
    const signers = [
      { id: 'r1', role: 'learner', name: 'Sipho Ndlovu', status: 'signed', signed_at: '2027-03-01T10:00:00Z', flag: null, distance_km: 2, location: '-26.250, 27.860', link: null },
      { id: 'r2', role: 'employer', name: 'Thabo Nkosi', status: 'signed', signed_at: '2027-03-01T11:00:00Z', flag: 'far', distance_km: 1262, location: '-33.920, 18.420', link: null },
      { id: 'r3', role: 'provider', name: 'Muzi Ndlovu', status: 'pending', signed_at: null, flag: null, distance_km: null, location: null, link: 'https://x/sign/abc' },
    ];
    const p = { id: 'p1', name: 'MICT TS', funding_seta: 'MICT SETA', contract_number: null, type: 'learnership', status: 'active', programme_ids: [], programmes: [], starts_on: '2027-03-01', ends_on: '2028-02-28', intake_target: 25, enrolled: 1, allowance: 4500, mentor_ratio: 5, centres: [], classes: [], sla: [], next_sla: null, tranches: [], next_tranche: null, flags: [], available_classes: [] };
    const calls = mockApi({
      '/projects/p1': { data: p }, '/projects/p1/companies': { data: { companies: [], learners: [] } }, '/companies': { data: [] }, '/projects/p1/interviews': { data: { interviews: [], slots: [] } },
      '/projects/p1/contracts': { data: { replacement_until: '2027-06-15', learners: [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', class: 'TS March', contract_status: 'pending', contract: { id: 'c1', status: 'signing', signers } }] } },
      '/signature-requests/r3/resend': { data: {} },
    }, session({ permissions: ['projects.view', 'projects.manage', 'learners.manage'], navigation: nav('admin.projects') }));
    renderAt('/admin/projects/p1');
    const row = await screen.findByRole('listitem', { name: 'Sipho Ndlovu' });
    expect(row).toHaveTextContent('Signed 1262 km away');
    expect(screen.getByLabelText('Contracts')).toHaveTextContent('Learners can be replaced until 2027-06-15.');
    fireEvent.click(within(row).getByRole('button', { name: 'Send again' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/r3/resend'))).toBe(true));
    fireEvent.click(within(row).getByRole('button', { name: 'Sign in person' }));
    expect(screen.getByLabelText('Muzi Ndlovu signs in person')).toBeInTheDocument();
  });
});
