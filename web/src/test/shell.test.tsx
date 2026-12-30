import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

describe('app shell', () => {
  it('sends signed-out people to sign in, remembering where they were going', async () => {
    mockApi({});
    renderAt('/admin/roles');
    expect(await screen.findByRole('heading', { name: 'Welcome back' })).toBeInTheDocument();
  });

  it('shows only the menu the role allows', async () => {
    mockApi({}, session({ navigation: nav('teach', 'teach.attendance') }));
    renderAt('/teach');
    expect(await screen.findAllByRole('link', { name: 'Attendance' })).not.toHaveLength(0);
    expect(screen.queryByRole('link', { name: 'Billing' })).not.toBeInTheDocument();
  });

  it('P1: menu groups fold and stay folded; the group with the current page stays open', async () => {
    localStorage.removeItem('sw.menu.folded');
    const items = [
      { id: 'admin', section: 'Overview', label: 'Dashboard', icon: 'house', path: '/admin' },
      { id: 'admin.billing', section: 'Business', label: 'Billing', icon: 'house', path: '/admin/billing' },
    ];
    mockApi({}, session({ navigation: items }));
    renderAt('/admin');
    const group = (await screen.findAllByRole('button', { name: /business/i }))[0]!;
    expect(screen.getAllByRole('link', { name: 'Billing' })).not.toHaveLength(0);
    fireEvent.click(group);
    expect(group).toHaveAttribute('aria-expanded', 'false');
    expect(localStorage.getItem('sw.menu.folded')).toBe('["Tools","Business"]'); // HQ's Tools group starts folded
    expect((await screen.findAllByRole('button', { name: /overview/i }))[0]).toBeDisabled();
    fireEvent.click(group);
    expect(group).toHaveAttribute('aria-expanded', 'true');
  });

  it('blocks pages outside the menu', async () => {
    mockApi({}, session({ navigation: nav('teach') }));
    renderAt('/admin/billing');
    expect(await screen.findByText("You don't have access to this page")).toBeInTheDocument();
  });

  it('shows menu items that are not built yet as "on the way"', async () => {
    mockApi({}, session({ navigation: nav('admin', 'admin.later') }));
    renderAt('/admin/later');
    expect(await screen.findByText('On the way')).toBeInTheDocument();
  });

  it('opens quick search with Ctrl+K and finds pages', async () => {
    mockApi({}, session());
    renderAt('/admin');
    await screen.findByText(/Good (morning|afternoon|evening), Nomsa/);
    fireEvent.keyDown(document, { key: 'k', ctrlKey: true });
    // The quick search is loaded on first use: allow it time on a busy CI runner.
    const box = await screen.findByRole('combobox', {}, { timeout: 5000 });
    fireEvent.change(box, { target: { value: 'audit' } });
    expect(await screen.findByRole('option', { name: /Audit log/ })).toBeInTheDocument();
  });

  it('shows the HQ support banner to the provider', async () => {
    mockApi({}, session({ support: { id: 's1', staff_name: 'Thabo', reason: 'Checking the register export', expires_at: new Date(Date.now() + 1800e3).toISOString() } }));
    renderAt('/admin');
    expect(await screen.findByText('HQ support view by Thabo · read-only')).toBeInTheDocument();
  });

  it('asks for POPIA consent before anything else', async () => {
    const calls = mockApi({ '/auth/consents': { data: {} } }, session({ user: { ...session().user, consent_required: ['terms', 'popia_processing'] } }));
    renderAt('/admin');
    const dialog = await screen.findByRole('dialog', { name: 'Before you continue' });
    const button = screen.getByRole('button', { name: 'Agree and continue' });
    expect(button).toBeDisabled();
    screen.getAllByRole('checkbox').forEach((c) => fireEvent.click(c));
    fireEvent.click(button);
    await waitFor(() => expect(calls.mock.calls.filter(([u]) => String(u).endsWith('/auth/consents'))).toHaveLength(2));
    expect(dialog).toBeInTheDocument();
  });

  it('gives learners a bottom tab bar on phones and the side menu (5c-2) like everyone else', async () => {
    mockApi({}, session({ navigation: nav('learn', 'learn.simulate', 'learn.courses', 'learn.progress') }));
    renderAt('/learn');
    await screen.findByRole('heading', { level: 1 });
    await waitFor(() => expect(document.documentElement.dataset.tabbar).toBe(''));
    expect(screen.getByRole('button', { name: 'Open menu' })).toBeInTheDocument();
  });

  it('signs in with email and password', async () => {
    let signedIn = false;
    const s = session();
    const fetchMock = vi.fn(async (input: string, init?: RequestInit) => {
      const path = String(input).replace(/^.*\/api\/v1/, '');
      if (path === '/tenant') return new Response(JSON.stringify({ data: { branding: s.tenant!.branding } }), { status: 200 });
      if (path === '/session') return signedIn ? new Response(JSON.stringify({ data: s })) : new Response('{}', { status: 401 });
      if (path === '/auth/login') {
        expect(JSON.parse(String(init?.body))).toEqual({ email: 'nomsa@ubuntuskills.co.za', password: 'correct-horse', device_id: expect.any(String) });
        expect(((init?.headers ?? {}) as Record<string, string>)['X-Requested-With']).toBe('XMLHttpRequest');
        signedIn = true;
        return new Response(JSON.stringify({ token_type: 'cookie', user: s.user }));
      }
      return new Response('{}', { status: 404 });
    });
    vi.stubGlobal('fetch', fetchMock);
    renderAt('/sign-in');
    fireEvent.click(await screen.findByRole('tab', { name: 'Email' }));
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'nomsa@ubuntuskills.co.za' } });
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'correct-horse' } });
    // The eye button shows and hides the password.
    expect(screen.getByLabelText('Password')).toHaveAttribute('type', 'password');
    fireEvent.click(screen.getByRole('button', { name: 'Show password' }));
    expect(screen.getByLabelText('Password')).toHaveAttribute('type', 'text');
    fireEvent.click(screen.getByRole('button', { name: 'Hide password' }));
    expect(screen.getByLabelText('Password')).toHaveAttribute('type', 'password');
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText(/Good (morning|afternoon|evening), Nomsa/)).toBeInTheDocument();
  });

  it('U5 (16 Dec): the left menu starts with the everyday pages (Home, Classes, Learners, Reports, Seats), then the groups', async () => {
    mockApi({}, session({ navigation: nav('admin', 'admin.reports', 'admin.learners', 'admin.cohorts', 'admin.staff', 'admin.licences', 'admin.billing', 'admin.audit') }));
    renderAt('/admin');
    const everyday = (await screen.findAllByRole('list', { name: 'Everyday' }))[0]!;
    expect(within(everyday).getAllByRole('link').map((a) => a.textContent)).toEqual(['Home', 'Classes', 'Learners', 'Reports', 'Seats']);
    expect(screen.getAllByRole('link', { name: 'Audit log' }).length).toBeGreaterThan(0);
  });
});
