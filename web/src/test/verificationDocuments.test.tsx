import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const reg = { registration_number: null, scope: null, expires_on: null, sla_signed_on: null, letter: false, sla: false, state: 'missing', days_left: null, problems: ['missing', 'no_letter', 'no_sla'] };
const data = {
  accreditation: { state: 'expiring', days_left: 30, number: 'MICT/ACC/0042', expires_at: '2027-01-19', scope: null, letter: false },
  people: [{ user_id: 'u1', name: 'Lindiwe Dube', email: 'lindiwe@example.test', roles: { assessor: reg } }], problems: 2,
};

describe('SF-4a-1 Verification documents', () => {
  it('shows what needs attention and saves an assessor registration and uploads the letter', async () => {
    const calls = mockApi({ '/verification/documents': { data }, '/verification/registrations/u1/assessor': { data }, '/verification/registrations/u1/assessor/letter': { data } },
      session({ permissions: ['academy.manage'], navigation: nav('admin', 'qa.verification') }));
    renderAt('/qa/verification');
    expect(await screen.findByText('2 items need attention before a verification visit.')).toBeInTheDocument();
    const acc = within(screen.getByRole('region', { name: 'Accreditation' }));
    expect(acc.getByText('Expires in 30 days')).toBeInTheDocument();
    expect(acc.getByText(/Accreditation number MICT\/ACC\/0042, valid until/)).toBeInTheDocument();
    const form = within(screen.getByRole('region', { name: 'Assessor: Lindiwe Dube' }));
    expect(form.getByText('No registration number')).toBeInTheDocument();
    expect(form.getByText('Signed SLA missing')).toBeInTheDocument();
    fireEvent.change(form.getByLabelText('MICT registration number'), { target: { value: 'MICT-ASS-1234' } });
    fireEvent.change(form.getByLabelText('Registration expires'), { target: { value: '2028-03-31' } });
    fireEvent.click(form.getByRole('button', { name: 'Save' }));
    await waitFor(() => {
      const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/verification/registrations/u1/assessor') && (i as RequestInit | undefined)?.method === 'PUT');
      expect(JSON.parse(String((put?.[1] as RequestInit).body))).toEqual({ registration_number: 'MICT-ASS-1234', expires_on: '2028-03-31', scope: null, sla_signed_on: null });
    });
    fireEvent.change(form.getByLabelText('Registration letter: Upload (PDF or photo)'), { target: { files: [new File(['%PDF'], 'letter.pdf', { type: 'application/pdf' })] } });
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/verification/registrations/u1/assessor/letter') && (i as RequestInit | undefined)?.method === 'POST')).toBe(true));
  });
});
