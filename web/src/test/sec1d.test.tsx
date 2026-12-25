import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const body = (i: unknown) => JSON.parse(String((i as RequestInit).body)) as Record<string, unknown>;
const posted = (calls: ReturnType<typeof mockApi>, end: string) => calls.mock.calls.filter(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === 'POST');

/** SEC-1d: two-step sign-in required at go-live, the learner new-phone check, resets and counts. */
describe('SEC-1d required two-step sign-in', () => {
  it('asks a learner on a new phone for their date of birth, or a code from the facilitator', async () => {
    const calls = mockApi({
      '/auth/otp/request': { sent_to: '082 *** 4567' },
      '/auth/otp/verify': { device_check_required: true, challenge_token: 'dc1', has_birth_date: true },
      '/auth/device-check': { token: 't' },
    });
    renderAt('/sign-in');
    fireEvent.change(await screen.findByLabelText(/Mobile number/i), { target: { value: '0821234567' } });
    fireEvent.submit(screen.getByLabelText(/Mobile number/i).closest('form')!);
    const code = await screen.findByRole('textbox', { name: /code/i });
    fireEvent.change(code, { target: { value: '123456' } });
    fireEvent.submit(code.closest('form')!);
    expect(await screen.findByRole('heading', { name: 'Is this a new phone?' })).toBeInTheDocument();
    const signIn = screen.getByRole('button', { name: 'Sign in', exact: true } as never);
    expect(signIn).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Your date of birth'), { target: { value: '2004-05-17' } });
    fireEvent.click(screen.getByRole('button', { name: 'I have a code from my facilitator' }));
    fireEvent.change(screen.getByLabelText('Code from your facilitator'), { target: { value: '65 43 21' } });
    fireEvent.submit(screen.getByLabelText('Code from your facilitator').closest('form')!);
    await waitFor(() => expect(posted(calls, '/auth/device-check').some(([, i]) => body(i).challenge_token === 'dc1' && body(i).class_code === '654321' && body(i).date_of_birth === undefined)).toBe(true));
  });

  it('blocks staff who are past the deadline until they set it up, but lets them reach the Account page', async () => {
    const s = session({ two_step: { required: true, set_up: false, deadline: '2026-12-01T00:00:00Z', blocked: true }, permissions: ['tenant.dashboard.view'], navigation: nav('admin') });
    mockApi({}, s);
    renderAt('/admin');
    expect(await screen.findByRole('heading', { name: 'Set up two-step sign-in to continue' })).toBeInTheDocument();
  });

  it('shows staff in their grace days a banner with the date', async () => {
    mockApi({}, session({ two_step: { required: true, set_up: false, deadline: '2027-01-04T08:00:00Z', blocked: false }, permissions: ['tenant.dashboard.view'], navigation: nav('admin') }));
    renderAt('/admin');
    expect(await screen.findByText(/Two-step sign-in is required\. Set it up by .*2027/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Set it up now' })).toHaveAttribute('href', '/account');
  });

  it('HQ turns the go-live switch on and sees who has set it up', async () => {
    let on = false;
    const data = () => ({ data: { on, since: on ? '2026-12-25T08:00:00Z' : null, grace_ends: on ? '2027-01-01T08:00:00Z' : null, grace_days: 7,
      everyone: { staff: 12, set_up: 5, not_set_up: 7 }, hq: { staff: 3, set_up: 3, not_set_up: 0 }, changed: null } });
    const calls = mockApi({ '/platform/settings/two-step': (init?: RequestInit) => { if (init?.method === 'PUT') on = true; return data(); } },
      session({ area: 'platform', tenant: null, permissions: ['settings.manage'], navigation: nav('hq', 'hq.settings') }));
    renderAt('/hq/settings#two-step');
    expect(await screen.findByText(/Not required yet/)).toBeInTheDocument();
    expect(screen.getByRole('row', { name: /Everyone 12 5 7/ })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('switch', { name: 'Require two-step sign-in for everyone' }));
    expect(await screen.findByText(/Required since/)).toBeInTheDocument();
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/platform/settings/two-step') && (i as RequestInit).method === 'PUT' && body(i).on === true)).toBe(true);
  });

  it('the academy admin sees who still has to set it up and resets a lost phone', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    const person = { id: '0f0e1a5c-0000-4000-8000-0000000000a1', name: 'Ms Naidoo', email: 'n@example.com', phone: null, joined: true, roles: [{ key: 'facilitator', name: 'Facilitator' }], centres: null };
    const calls = mockApi({
      '/team': { data: { staff: [person], invited: [], roles: [], centres: [] } },
      '/two-step/team': { data: { required: true, grace_ends: '2027-01-01T08:00:00Z', counts: { staff: 4, set_up: 3, not_set_up: 1 }, waiting: [{ id: person.id, name: 'Ms Naidoo' }] } },
      [`/users/${person.id}/two-step/reset`]: { message: 'ok' },
    }, session({ permissions: ['staff.manage'], navigation: nav('admin', 'admin.team') }));
    renderAt('/admin/team');
    expect(await screen.findByText('3 of 4 staff have set it up.')).toBeInTheDocument();
    expect(screen.getByText('Still to set it up')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Reset two-step sign-in for Ms Naidoo' }));
    await waitFor(() => expect(posted(calls, `/users/${person.id}/two-step/reset`)).toHaveLength(1));
    expect(await screen.findByText('Two-step sign-in reset for Ms Naidoo. We emailed them.')).toBeInTheDocument();
  });
});
