import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const role = (key: string, name: string, scope: 'platform' | 'tenant') => ({ id: key, key, name, description: `${name} does things.`, scope, is_system: true, permissions: [], permission_labels: [], people: 1 });

describe('HQ team and invitations (V1b)', () => {
  it('an HQ admin sees the team and invites an expert reviewer by email', { timeout: 15000 }, async () => {
    let team = [{ id: 'u1', name: 'Srini', email: 'srini@mayuraconsultancy.com', roles: [{ key: 'super_admin', name: 'Super Admin' }], status: 'active', joined: true }];
    const sent: unknown[] = [];
    const roles = { data: [role('super_admin', 'Super Admin', 'platform'), role('sme_reviewer', 'Subject Matter Expert Reviewer', 'platform'), role('tp_admin', 'TP Administrator', 'tenant')] };
    mockApi({
      '/platform/roles': roles, '/roles': roles, // the test host is not admin.*, so the page asks without the HQ prefix
      '/platform/team': (init?: RequestInit) => {
        if (init?.method === 'POST') {
          const b = JSON.parse(String(init.body));
          sent.push(b);
          team = [...team, { id: 'u2', name: b.name, email: b.email, roles: [{ key: b.role, name: 'Subject Matter Expert Reviewer' }], status: 'active', joined: false }];
        }
        return { data: team };
      },
    }, session({ area: 'platform', tenant: null, permissions: ['roles.manage_platform'], navigation: nav('hq.roles') }));
    renderAt('/hq/roles');

    expect(await screen.findByText('srini@mayuraconsultancy.com', {}, { timeout: 5000 })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Invite a person' }));
    const picker = screen.getByLabelText('HQ role');
    expect(within(picker).queryByText('TP Administrator')).toBeNull(); // provider roles are never given here
    expect(picker).toHaveValue('sme_reviewer');
    fireEvent.change(screen.getByLabelText('Full name'), { target: { value: 'Nomsa Dube' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'nomsa@muzhi.test' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send invitation' }));
    await waitFor(() => expect(sent).toEqual([{ name: 'Nomsa Dube', email: 'nomsa@muzhi.test', role: 'sme_reviewer' }]));
    expect(await screen.findByText('nomsa@muzhi.test')).toBeInTheDocument();
    expect(screen.getByText('Invited')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Send again' })).toBeInTheDocument();
  });
});
