import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

/** OB-5c: a learner who signs in with a phone code adds an email and chooses a password. */
describe('OB-5c sign-in and security', () => {
  it('sets a first password without the current one, and confirms a new email with a code', async () => {
    const calls = mockApi({
      '/auth/sign-in-methods': { data: { email: null, phone: '+27821234567', has_password: false } },
      '/auth/password': { data: { has_password: true } },
      '/auth/email/code': { data: { sent_to: 'me@example.com' } },
      '/auth/email': { data: { email: 'me@example.com' } },
    }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/account');
    expect(await screen.findByText('+27821234567')).toBeInTheDocument();
    expect(screen.getByText('No password yet')).toBeInTheDocument();
    expect(screen.queryByLabelText('Current password')).not.toBeInTheDocument();
    const save = screen.getByRole('button', { name: 'Save password' });
    fireEvent.change(screen.getByLabelText('New password', { exact: false }), { target: { value: 'short' } });
    expect(save).toBeDisabled();
    fireEvent.change(screen.getByLabelText('New password', { exact: false }), { target: { value: 'a-long-passphrase' } });
    fireEvent.click(save);
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/password') && JSON.parse(String((i as RequestInit).body)).password === 'a-long-passphrase')).toBe(true));

    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'me@example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send code' }));
    fireEvent.change(await screen.findByLabelText('Code from the email'), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm email' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/email') && (i as RequestInit).method === 'PUT')).toBe(true));
  });
});
