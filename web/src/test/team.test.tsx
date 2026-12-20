import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { TeamData } from '../pages/admin/Team';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const data: TeamData = {
  staff: [{ id: 'u1', name: 'Lerato Dube', email: 'lerato@ubuntu.test', phone: null, joined: true, roles: [{ key: 'facilitator', name: 'Facilitator' }], centres: [{ id: 'c1', name: 'Soweto' }] }],
  invited: [{ id: 'i1', name: 'Sipho Khumalo', email: 'sipho@ubuntu.test', role: 'assessor', centres: null, expires_at: '2027-01-30T00:00:00Z' }],
  roles: [{ key: 'assessor', name: 'Assessor' }, { key: 'centre_manager', name: 'Centre manager' }, { key: 'facilitator', name: 'Facilitator' }],
  centres: [{ id: 'c1', name: 'Soweto' }, { id: 'c2', name: 'Durban' }],
};
const body = (calls: ReturnType<typeof mockApi>, method: string, end: string) => JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === method)?.[1] as RequestInit).body));

describe('CS-1 academy staff', () => {
  it('shows staff with their centres, invites someone for one centre and moves a facilitator to every centre', async () => {
    const calls = mockApi({ '/team': { data }, '/team/u1': { data } }, session({ permissions: ['staff.manage'], navigation: nav('admin', 'admin.team') }));
    renderAt('/admin/team');

    const staff = await screen.findByRole('region', { name: 'Staff' });
    expect(within(staff).getByText('Soweto')).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Invited, not joined yet' })).getByText(/Assessor · All centres/)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Invite staff' }));
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Thandi Mokoena' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'thandi@ubuntu.test' } });
    fireEvent.change(screen.getByLabelText('Role'), { target: { value: 'centre_manager' } });
    fireEvent.click(screen.getByLabelText('Only these centres'));
    expect(screen.getByRole('button', { name: 'Send invitation' })).toBeDisabled();
    fireEvent.click(screen.getByLabelText('Durban'));
    fireEvent.click(screen.getByRole('button', { name: 'Send invitation' }));
    await waitFor(() => expect(body(calls, 'POST', '/team')).toEqual({ name: 'Thandi Mokoena', email: 'thandi@ubuntu.test', role: 'centre_manager', centres: ['c2'] }));

    fireEvent.click(await screen.findByRole('button', { name: 'Change Lerato Dube' }));
    fireEvent.click(screen.getByLabelText('All centres'));
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(body(calls, 'PUT', '/team/u1')).toEqual({ role: 'facilitator', centres: null }));
  });
  it('says when an invitation email could not be sent and sends it again', async () => {
    const failed: TeamData = { ...data, invited: [{ ...data.invited[0]!, mail: { sent_at: null, failed_at: '2026-12-20T12:00:00Z', error: 'sender is not valid', message_id: null } }] };
    const calls = mockApi({ '/team': { data: failed }, '/team/invitations/i1/resend': { data } }, session({ permissions: ['staff.manage'], navigation: nav('admin', 'admin.team') }));
    renderAt('/admin/team');
    const row = await screen.findByRole('listitem', { name: 'Sipho Khumalo' });
    expect(row).toHaveTextContent('Invitation email not sent: sender is not valid');
    fireEvent.click(within(row).getByRole('button', { name: 'Send again' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/team/invitations/i1/resend'))).toBe(true));
  });
});
