import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const data = { all_centre_staff: 1, centres: [
  { id: 'c1', name: 'Soweto campus', code: null, address: 'Soweto', phone: null, email: null, geofence_radius_m: 150, plan_until: '2027-12-19', staff: 2, classes: 1, learners: 14, seats: 15 },
] };

describe('Centres page', () => {
  it('lists each centre with what runs there and edits its contact details', async () => {
    const calls = mockApi({ '/centres/directory': { data }, '/centres/c1': { data } }, session({ permissions: ['centres.manage'], navigation: nav('admin', 'admin.centres') }));
    renderAt('/admin/centres');
    const card = within(await screen.findByRole('region', { name: 'Soweto campus' }));
    expect(card.getByText('14')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Add a centre' })).toHaveAttribute('href', '/admin/licences');
    fireEvent.click(card.getByRole('button', { name: 'Edit Soweto campus' }));
    fireEvent.change(await screen.findByLabelText('Phone'), { target: { value: '011 555 0101' } });
    fireEvent.change(screen.getByLabelText('Check-in radius (metres)'), { target: { value: '200' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save centre' }));
    await waitFor(() => {
      const patch = calls.mock.calls.find(([u, i]) => String(u).endsWith('/centres/c1') && (i as RequestInit | undefined)?.method === 'PATCH');
      expect(JSON.parse(String((patch?.[1] as RequestInit).body))).toMatchObject({ name: 'Soweto campus', phone: '011 555 0101', geofence_radius_m: 200 });
    });
  });
});
