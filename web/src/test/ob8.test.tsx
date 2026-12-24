import { describe, expect, it } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { mockApi, renderAt } from './harness';

/** OB-8 (tester observations, 23 Dec 2026). */
describe('OB-8 tester observations', () => {
  it('a reset request never says whether an email is registered, but says what to do when nothing comes', async () => {
    mockApi({ '/auth/password/forgot': { message: 'ok' } });
    renderAt('/forgot-password');
    expect(await screen.findByRole('link', { name: 'Sign in with my mobile number' })).toHaveAttribute('href', '/sign-in?with=phone');
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'nobody@example.test' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send reset link' }));
    expect(await screen.findByText('If this email has an account, a reset link is on its way.')).toBeInTheDocument();
    expect(screen.getByText(/No email after 5 minutes\? Check your spam folder\..*sign in with your mobile number/)).toBeInTheDocument();
    // OB-12: after sending, the phone sign-in is still a link on an academy.
    expect(screen.getByRole('link', { name: 'Sign in with my mobile number' })).toHaveAttribute('href', '/sign-in?with=phone');
  });

  it('"?with=email" opens sign-in on the email tab', async () => {
    mockApi({});
    renderAt('/sign-in?with=email');
    expect(await screen.findByLabelText('Password')).toBeInTheDocument();
  });
});
