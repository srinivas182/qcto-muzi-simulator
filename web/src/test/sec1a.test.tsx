import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const body = (i: unknown) => JSON.parse(String((i as RequestInit).body)) as Record<string, unknown>;

/** SEC-1a: new-device alerts, "This wasn't me", signed-in devices and the missing reset page. */
describe('SEC-1a sign-in protection', () => {
  it('sends this browser\'s own id with a sign-in', async () => {
    const calls = mockApi({ '/auth/login': { token: 't' } });
    renderAt('/sign-in?with=email');
    fireEvent.change(await screen.findByLabelText('Email'), { target: { value: 'nomsa@example.com' } });
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'correct-horse-battery' } });
    fireEvent.submit(screen.getByLabelText('Password').closest('form')!);
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/login') && typeof body(i).device_id === 'string' && String(body(i).device_id).length === 32)).toBe(true));
  });

  it('secures the account only when the button is pressed', async () => {
    const calls = mockApi({ '/auth/secure-account': { data: { secured: true, has_password: true } } });
    renderAt('/secure-account?token=abc123');
    expect(await screen.findByRole('heading', { name: 'Secure your account' })).toBeInTheDocument();
    expect(calls.mock.calls.some(([u]) => String(u).includes('/auth/secure-account'))).toBe(false);
    fireEvent.click(screen.getByRole('button', { name: 'Secure my account' }));
    expect(await screen.findByRole('heading', { name: 'Your account is secured' })).toBeInTheDocument();
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/secure-account') && body(i).token === 'abc123')).toBe(true);
    expect(screen.getByRole('link', { name: 'Choose a new password' })).toHaveAttribute('href', '/forgot-password');
  });

  it('has a page to choose a new password from the reset link', async () => {
    const calls = mockApi({ '/auth/password/reset': { message: 'ok' } });
    renderAt('/reset-password?token=tok-1');
    fireEvent.change(await screen.findByLabelText(/^New password/), { target: { value: 'kettle-mountain-river' } });
    fireEvent.change(screen.getByLabelText('Type the new password again'), { target: { value: 'kettle-mountain-rivers' } });
    expect(screen.getByText('The two passwords are not the same.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Save new password' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Type the new password again'), { target: { value: 'kettle-mountain-river' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save new password' }));
    expect(await screen.findByText(/Your password is changed/)).toBeInTheDocument();
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/password/reset') && body(i).token === 'tok-1' && body(i).password_confirmation === 'kettle-mountain-river')).toBe(true);
  });

  it('lists signed-in devices and signs out everywhere else', async () => {
    const calls = mockApi({
      '/auth/sign-in-methods': { data: { email: 'nomsa@example.com', phone: null, has_password: true } },
      '/auth/sessions': { data: [
        { id: 1, device: 'Chrome on Windows', last_used_at: '2026-12-24T08:00:00Z', created_at: null, current: true },
        { id: 2, device: 'Safari on iPhone', last_used_at: '2026-12-20T08:00:00Z', created_at: null, current: false },
      ] },
      '/auth/sessions/sign-out-others': { data: { signed_out: 1 } },
    }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/account');
    expect(await screen.findByText('Safari on iPhone')).toBeInTheDocument();
    expect(screen.getByText('This device')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Sign out everywhere else' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/sessions/sign-out-others') && (i as RequestInit).method === 'POST')).toBe(true));
  });

  it('SEC-1b: trusts this device after two-step sign-in and keeps the trust for this person', async () => {
    localStorage.removeItem('sw.trust');
    let n = 0;
    const calls = mockApi({
      '/auth/login': () => (n++ === 0 ? { two_factor_required: true, challenge_token: 'ch1' } : { two_factor_required: true, challenge_token: 'ch2' }),
      '/auth/two-factor/challenge': { token: 't', trust_token: 'trust-abc' },
    });
    renderAt('/sign-in?with=email');
    fireEvent.change(await screen.findByLabelText('Email'), { target: { value: 'Nomsa@Example.com' } });
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'correct-horse-battery' } });
    fireEvent.submit(screen.getByLabelText('Password').closest('form')!);
    const box = await screen.findByRole('checkbox', { name: /Trust this device for 30 days/ });
    expect(box).not.toBeChecked();
    fireEvent.click(box);
    fireEvent.change(screen.getByRole('textbox', { name: /code/i }), { target: { value: '123456' } });
    fireEvent.submit(box.closest('form')!);
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/two-factor/challenge') && body(i).remember === true)).toBe(true));
    await waitFor(() => expect(JSON.parse(localStorage.getItem('sw.trust') ?? '{}')['nomsa@example.com']).toBe('trust-abc'));
  });

  it('SEC-1c: signs in with a passkey, no password or code', async () => {
    const buf = (n: number) => new Uint8Array([n, n + 1, n + 2]).buffer;
    vi.stubGlobal('PublicKeyCredential', function PublicKeyCredential() {});
    Object.defineProperty(navigator, 'credentials', { configurable: true, value: { get: vi.fn(async () => ({ rawId: buf(1), response: { clientDataJSON: buf(2), authenticatorData: buf(3), signature: buf(4) } })), create: vi.fn() } });
    const calls = mockApi({
      '/auth/passkey/options': { data: { challenge_id: 'c1', options: { publicKey: { challenge: 'AQID', rpId: 'localhost', userVerification: 'required' } } } },
      '/auth/passkey': { token: 't' },
    });
    renderAt('/sign-in');
    fireEvent.click(await screen.findByRole('button', { name: 'Sign in with a passkey' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/passkey') && body(i).challenge_id === 'c1' && body(i).id === 'AQID' && body(i).signature === 'BAUG')).toBe(true));
  });

  it('SEC-1c: adds a passkey on My account', async () => {
    const buf = (n: number) => new Uint8Array([n, n, n]).buffer;
    vi.stubGlobal('PublicKeyCredential', function PublicKeyCredential() {});
    Object.defineProperty(navigator, 'credentials', { configurable: true, value: { get: vi.fn(), create: vi.fn(async () => ({ rawId: buf(1), response: { clientDataJSON: buf(2), attestationObject: buf(3) } })) } });
    const calls = mockApi({
      '/auth/sign-in-methods': { data: { email: 'nomsa@example.com', phone: null, has_password: true } },
      '/auth/sessions': { data: [] },
      '/auth/passkeys': (init?: RequestInit) => (init?.method === 'POST' ? { data: { id: 'p1', name: 'Laptop' } } : { data: [] }),
      '/auth/passkeys/options': { data: { publicKey: { challenge: 'AQID', rp: { id: 'localhost', name: 'SimuWork' }, user: { id: 'dQ', name: 'n', displayName: 'N' }, pubKeyCredParams: [{ type: 'public-key', alg: -7 }] } } },
    }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/account');
    fireEvent.change(await screen.findByLabelText('Name for this passkey'), { target: { value: 'Laptop' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add a passkey' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/auth/passkeys') && (i as RequestInit).method === 'POST' && body(i).name === 'Laptop' && body(i).attestation_object === 'AwMD')).toBe(true));
  });
});
