import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Plan } from '../pages/admin/PlanSeats';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const account = { blocked: false, open_invoices: 0, owed_cents: 0, overdue_cents: 0, payment_terms: { mode: 'pay_first', days: 0 } };
const plan: Plan = {
  renews_on: '2027-09-01', months_left: 6, trial: false, centre_year_cents: 1200000, bundle_credits: { sms: 640 },
  pending: [],
  centres: [
    { id: 'c1', name: 'Soweto', address: null, plan_until: '2027-09-01', programmes: [{ code: 'technical-support', title: 'Technical Support', seats: 30, used: 22, free: 8, ends_on: '2027-08-31' }] },
    { id: 'c2', name: 'Durban', address: null, plan_until: '2027-09-01', programmes: [] },
  ],
};
const offer = { programmes: [{ code: 'technical-support', title: 'Technical Support', min_seats: 10, prices: [{ from_seats: 10, unit_price_cents: 240000 }] }], bundles: [{ kind: 'sms', size: 1000, cents: 35000 }] };
const post = (calls: ReturnType<typeof mockApi>, end: string) => JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === 'POST')?.[1] as RequestInit).body));

describe('CP-4 Plan & seats', () => {
  it('shows centres and seats, moves unused seats, and orders seats for a centre', async () => {
    const calls = mockApi({
      '/licences': { data: [], past: [], account },
      '/plan': { data: plan },
      '/plan/move': { data: plan },
      '/signup/offer': { data: offer },
      '/plan/quote': { data: { lines: [{ description: 'Technical Support: 15 seats at Durban, 6 months to 1 Sep 2027', amount_cents: 1800000 }], subtotal_cents: 1800000, vat_cents: 270000, total_cents: 2070000, months: 6, renews_on: '2027-09-01' } },
      '/plan/orders': { data: { opened: false, invoice: { id: 'i1', number: 'INV-000009', total_cents: 2070000, due_date: '2027-03-08' } } },
    }, session({ permissions: ['licences.manage'], navigation: nav('admin', 'admin.licences') }));
    renderAt('/admin/licences');

    expect(await screen.findByText('Everything renews on 1 September 2027')).toBeInTheDocument();
    const soweto = screen.getByRole('region', { name: 'Soweto' });
    expect(within(soweto).getByText('30 seats · 22 used · 8 free')).toBeInTheDocument();
    expect(screen.getByText('640 SMS messages left')).toBeInTheDocument();

    fireEvent.click(within(soweto).getByRole('button', { name: 'Move seats' }));
    fireEvent.change(screen.getByLabelText('How many seats'), { target: { value: '5' } });
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Move seats' }));
    await waitFor(() => expect(post(calls, '/plan/move')).toEqual({ programme: 'technical-support', from: 'c1', to: 'c2', seats: 5 }));

    fireEvent.click(within(await screen.findByRole('region', { name: 'Durban' })).getByRole('button', { name: 'Add a programme' }));
    fireEvent.change(await screen.findByLabelText('Seats'), { target: { value: '15' } });
    expect(await screen.findByText('R 20 700,00')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Get invoice' }));
    await waitFor(() => expect(post(calls, '/plan/orders')).toEqual({ cart: [{ type: 'seats', centre: 'c2', programme: 'technical-support', seats: 15 }] }));
    expect(await screen.findByText('Invoice INV-000009 is ready. It opens as soon as it is paid.')).toBeInTheDocument();
  });
});
