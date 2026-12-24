import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, renderAt, session } from './harness';

const body = (calls: ReturnType<typeof mockApi>, end: string) => {
  const c = calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === 'POST');
  return c ? JSON.parse(String((c[1] as RequestInit).body)) : undefined;
};

/** Accepting an invitation (/join/<token>), and the test-mode code shown wherever a code is asked for. */
describe('Join (accept an invitation)', () => {
  it('invited by phone: sends a code, shows the test code in test mode, needs both consents, then signs in', async () => {
    const calls = mockApi({
      '/tenant': { otp_test_code: '123456' },
      '/invitations/tok1': { data: { name: 'Sipho Ndlovu', provider: 'Muzhi Academy', method: 'phone', sent_to: '+27 •• ••• 4567', expires_at: '2027-01-01T00:00:00Z' } },
      '/invitations/tok1/code': { message: 'Code sent.' },
      '/invitations/tok1/accept': { token_type: 'cookie' },
    });
    renderAt('/join/tok1');
    expect(await screen.findByText('Welcome, Sipho Ndlovu')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Send a code to +27 •• ••• 4567' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Use it' }));
    expect(screen.getByText('Test mode: the code is 123456')).toBeInTheDocument();
    const go = screen.getByRole('button', { name: 'Accept and continue' });
    expect(go).toBeDisabled();
    fireEvent.click(screen.getByLabelText('I accept the Terms of Use'));
    expect(screen.getByRole('link', { name: 'Terms of Use' })).toHaveAttribute('href', '/terms'); // OB-5b
    expect(screen.getByRole('link', { name: 'POPIA notice' })).toHaveAttribute('href', '/privacy');
    fireEvent.click(screen.getByLabelText(/I agree that my training records/));
    fireEvent.click(go);
    await waitFor(() => expect(body(calls, '/invitations/tok1/accept')).toEqual({ code: '123456', password: null, consents: { terms: true, popia_processing: true }, client: 'web', device_id: expect.any(String) }));
  });

  it('invited by email: chooses a password; no test-code note without test mode', async () => {
    const calls = mockApi({ '/invitations/tok2': { data: { name: 'Thabo', provider: 'Muzhi Academy', method: 'email', sent_to: 'thabo@x.test', expires_at: '2027-01-01T00:00:00Z' } }, '/invitations/tok2/accept': { token_type: 'cookie' } }, null);
    renderAt('/join/tok2');
    fireEvent.change(await screen.findByLabelText('Choose a password'), { target: { value: 'a-long-password' } });
    fireEvent.click(screen.getByLabelText('I accept the Terms of Use'));
    fireEvent.click(screen.getByLabelText(/I agree that my training records/));
    fireEvent.click(screen.getByRole('button', { name: 'Accept and continue' }));
    await waitFor(() => expect(body(calls, '/invitations/tok2/accept')).toMatchObject({ code: null, password: 'a-long-password' }));
    expect(screen.queryByText(/Test mode/)).toBeNull();
  });

  it('an expired invitation says so', async () => {
    mockApi({});
    renderAt('/join/gone');
    expect(await screen.findByText("This invitation can't be used")).toBeInTheDocument();
  });

  it('staff see the test-mode banner', async () => {
    mockApi({}, session({ otp_test_mode: true }));
    renderAt('/admin');
    expect(await screen.findByText(/Test mode: one-time codes are fixed and not sent/)).toBeInTheDocument();
  });
});
