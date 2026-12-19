import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { PriceListData } from '../pages/hq/PriceList';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const data: PriceListData = {
  centre_year_cents: 1200000, centre_month_cents: null, public_signup: false, vat_rate: 15, trial_days: 30, trial_programmes: 2, signup_approval: false, includes: ['Attendance with selfie and location check-in'],
  bundles: [{ kind: 'sms', label: 'SMS messages', size: 1000, cents: 35000 }, { kind: 'whatsapp', label: 'WhatsApp messages', size: 0, cents: 0 }, { kind: 'home_affairs', label: 'Home Affairs ID checks', size: 0, cents: 0 }],
  programmes: [
    { code: 'technical-support', title: 'Technical Support', prefix: 'TS', min_seats: 10, prices: [{ from_seats: 10, unit_price_cents: 250000 }, { from_seats: 50, unit_price_cents: 210000 }] },
    { code: 'data-analytics', title: 'Data Analytics', prefix: 'DA', min_seats: null, prices: [] },
  ],
};

describe('CP-2 HQ price list', () => {
  it('saves the centre plan, bundles and sign-up, and publishes a new seat price', async () => {
    const calls = mockApi({
      '/platform/price-list': { data },
      '/platform/price-list/programmes/data-analytics': { data },
    }, session({ area: 'platform', tenant: null, permissions: ['packages.manage'], navigation: nav('hq', 'hq.prices') }));
    renderAt('/hq/prices');

    expect(await screen.findByText('No seat price yet: providers cannot buy this programme.')).toBeInTheDocument();
    expect(screen.getByLabelText('Per centre per year (R)')).toHaveValue('12000.00');
    fireEvent.change(screen.getByLabelText('Per centre per month, optional (R)'), { target: { value: '1100' } });
    fireEvent.click(screen.getByLabelText('Let academies sign up from the website'));
    fireEvent.click(screen.getByRole('button', { name: 'Save price list' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/platform/price-list') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true));
    const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/platform/price-list') && (i as RequestInit | undefined)?.method === 'PUT');
    expect(JSON.parse(String((put?.[1] as RequestInit).body))).toMatchObject({ centre_year_cents: 1200000, centre_month_cents: 110000, public_signup: true, bundles: [{ kind: 'sms', size: 1000, cents: 35000 }, { kind: 'whatsapp', size: 0, cents: 0 }, { kind: 'home_affairs', size: 0, cents: 0 }] });

    fireEvent.click(screen.getAllByRole('button', { name: 'Change price' })[1]!);
    fireEvent.change(screen.getByLabelText('Price (R)', { selector: 'input[inputmode="decimal"]:not([placeholder])' }), { target: { value: '1999' } });
    fireEvent.click(screen.getByRole('button', { name: 'Publish new price' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/programmes/data-analytics'))).toBe(true));
    const seats = calls.mock.calls.find(([u]) => String(u).endsWith('/programmes/data-analytics'));
    expect(JSON.parse(String((seats?.[1] as RequestInit).body))).toEqual({ min_seats: 10, prices: [{ from_seats: 10, unit_price_cents: 199900 }] });
  });
});
