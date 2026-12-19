import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';
import type { TeamData } from '../pages/admin/Team';

afterEach(() => {
  vi.unstubAllGlobals();
  window.localStorage.clear();
});

const team: TeamData = { staff: [], invited: [], roles: [], centres: [] };
const centres = [{ id: '0f0e1a5c-0000-4000-8000-000000000001', name: 'Soweto' }, { id: '0f0e1a5c-0000-4000-8000-000000000002', name: 'Durban' }];

describe('CS-2 centre picker', () => {
  it('lets staff of two centres narrow the app to one centre and sends it with every request', async () => {
    const calls = mockApi({ '/team': { data: team } }, { ...session({ permissions: ['staff.manage'], navigation: nav('admin', 'admin.team') }), centres });
    renderAt('/admin/team');
    const picker = await screen.findByLabelText('Centre');
    expect(picker).toHaveValue('');
    expect(screen.getByRole('option', { name: 'All centres' })).toBeInTheDocument();

    fireEvent.change(picker, { target: { value: centres[1]!.id } });
    await waitFor(() => {
      const last = calls.mock.calls.filter(([u]) => String(u).endsWith('/team')).at(-1);
      expect((last?.[1] as RequestInit).headers).toMatchObject({ 'X-Centre': centres[1]!.id });
    });
    expect(window.localStorage.getItem('sw.centre')).toBe(centres[1]!.id);
  });

  it('is not shown to staff of one centre', async () => {
    mockApi({ '/team': { data: team } }, { ...session({ permissions: ['staff.manage'], navigation: nav('admin', 'admin.team') }), centres: centres.slice(0, 1) });
    renderAt('/admin/team');
    await screen.findByRole('heading', { name: 'Staff' });
    expect(screen.queryByLabelText('Centre')).not.toBeInTheDocument();
  });
});
