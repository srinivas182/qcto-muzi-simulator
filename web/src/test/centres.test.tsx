import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const data = { all_centre_staff: 1, centres: [
  { id: 'c1', name: 'Soweto campus', code: null, address: 'Soweto', phone: null, email: null, geofence_radius_m: 150, plan_until: '2027-12-19', staff: 2, classes: 1, learners: 14, seats: 15 },
] };

describe('Centres page', () => {
  it('lists each centre with what runs there and edits its contact details', async () => {
    const calls = mockApi({ '/centres/directory': { data }, '/centres/c1': { data },
      '/signup/address': { data: [{ label: '12 Vilakazi Street, Orlando West, Soweto, Gauteng, 1804', line1: '12 Vilakazi Street', line2: 'Orlando West', city: 'Soweto', province: 'Gauteng', postal_code: '1804', lat: -26.238, lng: 27.908 }] } }, session({ permissions: ['centres.manage'], navigation: nav('admin', 'admin.centres') }));
    renderAt('/admin/centres');
    const card = within(await screen.findByRole('region', { name: 'Soweto campus' }));
    expect(card.getByText('14')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Add a centre' })).toHaveAttribute('href', '/admin/licences');
    fireEvent.click(card.getByRole('button', { name: 'Edit Soweto campus' }));
    // 20 Dec 2026: the address is found while typing and puts the centre on the map for the check-in radius.
    fireEvent.change(await screen.findByLabelText('Address'), { target: { value: '12 Vilakazi' } });
    fireEvent.mouseDown(await screen.findByRole('option', { name: /12 Vilakazi Street, Orlando West/ }));
    expect(await screen.findByText(/Pin at -26.23800, 27.90800/)).toBeInTheDocument();
    fireEvent.change(await screen.findByLabelText('Phone'), { target: { value: '011 555 0101' } });
    fireEvent.change(screen.getByLabelText('Check-in radius (metres)'), { target: { value: '200' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save centre' }));
    await waitFor(() => {
      const patch = calls.mock.calls.find(([u, i]) => String(u).endsWith('/centres/c1') && (i as RequestInit | undefined)?.method === 'PATCH');
      expect(JSON.parse(String((patch?.[1] as RequestInit).body))).toMatchObject({ name: 'Soweto campus', phone: '011 555 0101', geofence_radius_m: 200,
        address: '12 Vilakazi Street, Orlando West, Soweto, Gauteng, 1804', latitude: -26.238, longitude: 27.908 });
    });
  });
});
