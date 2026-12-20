import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ProviderDetails } from '@simuwork/core';
import type { LetterheadData } from '../components/documents/LetterheadCard';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const data: LetterheadData = {
  settings: { signatory_name: null, signatory_title: null, seta: null, footer_note: null, logo: false, signature: false, acceptance_auto: true },
  academy: { name: 'Ubuntu Skills Academy (Pty) Ltd', registration: '2019/123456/07', accreditation: null, sdp: null, has_address: false, phone: null, email: null },
  centres: [{ id: 'c1', name: 'Soweto', address: null, phone: null, email: null }],
  induction_items: ['Welcome', 'Code of conduct', 'Appeals'], induction_default: false,
  issued: [{ id: 'd1', number: 'DOC-2027-000001', title: 'Statement of Work Experience', issued_at: '2027-02-01T09:00:00Z', withdrawn_at: null, withdrawn_reason: null, check_url: 'https://ubuntu.example/verify/abc' }],
};
const details: ProviderDetails = {
  id: 'p-1', name: 'Ubuntu Skills Academy', slug: 'ubuntu', status: 'trial', programme_additions: false,
  accreditation: { state: 'ok', days_left: 300 }, created_at: '2026-11-01T08:00:00Z',
  legal_name: 'Ubuntu Skills (Pty) Ltd', registration_number: '2019/123456/07', vat_number: null,
  qcto_sdp_code: null, accreditation_number: null, accreditation_expires_at: null,
  contact_email: null, contact_phone: null, billing_email: null, address: {},
  payment_terms: { mode: 'pay_first', days: 0 }, status_reason: null, status_changed_at: null,
};
const body = (calls: ReturnType<typeof mockApi>, method: string, end: string) => JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === method)?.[1] as RequestInit).body));

describe('SF-3a letterhead', () => {
  it('sets the signatory, a centre address, and withdraws an issued document', async () => {
    const calls = mockApi({ '/academy': { data: details }, '/letterhead': { data }, '/letterhead/centres/c1': { data }, '/documents/issued/d1/withdraw': { data } }, session({ permissions: ['academy.manage'], navigation: nav('admin', 'admin.academy') }));
    renderAt('/admin/academy');
    const card = await screen.findByRole('region', { name: 'Letterhead' });
    expect(await within(card).findByRole('status')).toHaveTextContent('QCTO accreditation number, address');

    fireEvent.change(within(card).getByLabelText('Signatory name'), { target: { value: 'Muzi Ndlovu' } });
    fireEvent.change(within(card).getByLabelText('SETA line'), { target: { value: 'Services SETA accredited' } });
    fireEvent.click(within(card).getByRole('button', { name: 'Save letterhead' }));
    await waitFor(() => expect(body(calls, 'PUT', '/letterhead')).toMatchObject({ signatory_name: 'Muzi Ndlovu', seta: 'Services SETA accredited' }));

    fireEvent.click(within(card).getByRole('switch', { name: 'Send acceptance letters automatically' }));
    await waitFor(() => expect(body(calls, 'PUT', '/letterhead')).toBeDefined());
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/letterhead') && String((i as RequestInit | undefined)?.body).includes('"acceptance_auto":false'))).toBe(true);

    const soweto = within(card).getByRole('form', { name: 'Soweto' });
    fireEvent.change(within(soweto).getByLabelText('Address'), { target: { value: '12 Vilakazi St' } });
    fireEvent.click(within(soweto).getByRole('button', { name: 'Save Soweto' }));
    await waitFor(() => expect(body(calls, 'PUT', '/letterhead/centres/c1')).toEqual({ address: '12 Vilakazi St', phone: null, email: null }));

    fireEvent.click(within(card).getByRole('button', { name: 'Withdraw' }));
    fireEvent.change(await screen.findByLabelText('Reason'), { target: { value: 'Wrong learner' } });
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Withdraw' }));
    await waitFor(() => expect(body(calls, 'POST', '/documents/issued/d1/withdraw')).toEqual({ reason: 'Wrong learner' }));
  });

  it('shows anyone whether a document is genuine, without learner details', async () => {
    mockApi({ '/verify/abcdefghijklmnopqrstuvwx': { data: { number: 'DOC-2027-000001', title: 'Letter of acceptance', academy: 'Ubuntu Skills Academy', issued_on: '2027-02-01', status: 'valid', withdrawn_on: null } } }, null);
    renderAt('/verify/abcdefghijklmnopqrstuvwx');
    const result = await screen.findByRole('region', { name: 'Check result' });
    expect(await within(result).findByText('Genuine document')).toBeInTheDocument();
    expect(within(result).getByText('DOC-2027-000001')).toBeInTheDocument();
  });

  it('5c-S: lists each signature with its time; staff see the signing record and a map link', async () => {
    mockApi({ '/verify/abcdefghijklmnopqrstuvwx': { data: { number: 'DOC-2027-000002', title: 'Induction checklist', academy: 'Ubuntu Skills Academy', issued_on: '2027-02-01', status: 'valid', withdrawn_on: null, full: true,
      signatures: [{ role: 'Learner', at: '1 Feb 2027, 11:00:52 SAST', line: 'Signed electronically 1 Feb 2027, 11:00:52 SAST · IP 102.xx.xx.10 · Location -26.23850, 27.90810 (±32 m)', map: 'https://www.openstreetmap.org/?mlat=-26.23850&mlon=27.90810#map=17/-26.23850/27.90810' }] } } }, null);
    renderAt('/verify/abcdefghijklmnopqrstuvwx');
    const sigs = await screen.findByRole('region', { name: 'Signatures' });
    expect(within(sigs).getByText('Learner: signed 1 Feb 2027, 11:00:52 SAST')).toBeInTheDocument();
    expect(within(sigs).getByText(/IP 102\.xx\.xx\.10/)).toBeInTheDocument();
    expect(within(sigs).getByRole('link', { name: 'View on map' })).toHaveAttribute('href', expect.stringContaining('openstreetmap.org'));
    expect(screen.getByRole('region', { name: 'Check a copy' })).toBeInTheDocument();
  });
});
