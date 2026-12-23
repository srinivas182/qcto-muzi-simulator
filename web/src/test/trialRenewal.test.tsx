import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Plan } from '../pages/admin/PlanSeats';
import { mockApi, nav, renderAt, session } from './harness';
import { fillAcademyStep } from './onboardingSteps';

afterEach(() => vi.unstubAllGlobals());

const post = (calls: ReturnType<typeof mockApi>, end: string) => JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === 'POST')?.[1] as RequestInit).body));
const offer = {
  open: true, centre_year_cents: 1200000, vat_rate: 15, includes: [], renews_on: '2028-04-01', platform_domain: 'julocodesimulators.com', trial_days: 30, trial_programmes: 2,
  bundles: [], link: null,
  programmes: ['Technical Support', 'Systems Support', 'Data Analytics'].map((title) => ({ code: title.toLowerCase().replace(' ', '-'), title, min_seats: 10, prices: [{ from_seats: 10, unit_price_cents: 240000 }] })),
};

describe('CP-5 free trial and renewal', () => {
  it('starts a free trial by default and limits it to the trial programmes', async () => {
    const calls = mockApi({
      '/signup/offer': { data: offer },
      '/signup/quote': { data: { lines: [], subtotal_cents: 0, vat_cents: 0, total_cents: 0, vat_rate: 15, months: 12, renews_on: '2028-04-01' } },
      '/signup': { data: { status: 'approved', academy_url: 'https://kasi.julocodesimulators.com', email: 'owner@kasi.test', trial: true, trial_ends_on: '2027-05-01' } },
    });
    renderAt('/start');
    fireEvent.change(await screen.findByLabelText('Academy name'), { target: { value: 'Kasi' } });
    fireEvent.change(await screen.findByLabelText('Your name (academy admin)'), { target: { value: 'Thandi Mokoena' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'owner@kasi.test' } });
    await fillAcademyStep();
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    fireEvent.change(screen.getByLabelText('Centre 1'), { target: { value: 'Soweto' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    // OB-1: the trial is chosen on the seats step; at most 2 programmes, and the minimum seats show at once.
    expect(screen.getByLabelText(/Free 30-day trial/)).toBeChecked();
    const boxes = within(screen.getByRole('region', { name: 'Soweto' })).getAllByLabelText('Seats');
    fireEvent.change(boxes[0]!, { target: { value: '2' } });
    expect(screen.getByText('At least 10 seats for this programme.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Next' })).toBeDisabled();
    fireEvent.change(boxes[0]!, { target: { value: '10' } });
    fireEvent.change(boxes[1]!, { target: { value: '10' } });
    expect(screen.getByText('Free trial: 2 of 2 programmes chosen.')).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Soweto' })).getAllByLabelText('Seats')[2]).toBeDisabled();
    expect(screen.getByText('Available after the trial')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    fireEvent.click(screen.getByRole('button', { name: 'Next' })); // WT-2: keep the recommended website design
    fireEvent.click(await screen.findByLabelText('I accept the terms of service.'));
    fireEvent.click(screen.getByLabelText(/I agree that my academy/));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Start my free trial' })).toBeEnabled());
    fireEvent.click(screen.getByRole('button', { name: 'Start my free trial' }));

    expect(await screen.findByText('Free trial until 1 May 2027.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sign in to your academy' })).toHaveAttribute('href', 'https://kasi.julocodesimulators.com/sign-in');
    const sent = post(calls, '/signup');
    expect(sent.payment).toBe('trial');
    expect(sent.cart).toHaveLength(2);
    expect(sent.website.layout).toBeTruthy();
  });

  it('OB-8: a wrong or expired mobile code says which code, and goes back to the step with that field', async () => {
    const message = 'The code sent to your mobile number is not valid or has expired. Check the SMS, or tap Send codes again for a new one.';
    mockApi({
      '/signup/offer': { data: offer },
      '/signup/quote': { data: { lines: [], subtotal_cents: 0, vat_cents: 0, total_cents: 0, vat_rate: 15, months: 12, renews_on: '2028-04-01' } },
      '/signup': () => new Response(JSON.stringify({ message, errors: { phone_code: [message] } }), { status: 422, headers: { 'Content-Type': 'application/json' } }),
    });
    renderAt('/start');
    fireEvent.change(await screen.findByLabelText('Academy name'), { target: { value: 'Kasi' } });
    fireEvent.change(await screen.findByLabelText('Your name (academy admin)'), { target: { value: 'Thandi Mokoena' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'owner@kasi.test' } });
    await fillAcademyStep();
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    fireEvent.change(screen.getByLabelText('Centre 1'), { target: { value: 'Soweto' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    const boxes = within(screen.getByRole('region', { name: 'Soweto' })).getAllByLabelText('Seats');
    fireEvent.change(boxes[0]!, { target: { value: '10' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    fireEvent.click(await screen.findByLabelText('I accept the terms of service.'));
    fireEvent.click(screen.getByLabelText(/I agree that my academy/));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Start my free trial' })).toBeEnabled());
    fireEvent.click(screen.getByRole('button', { name: 'Start my free trial' }));
    // Back on the first step, with the message under the mobile code (and in the toast).
    expect(await screen.findByLabelText('Academy name')).toBeInTheDocument();
    await waitFor(() => expect(screen.getAllByText(message).length).toBeGreaterThanOrEqual(2));
  });

  it('turns a trial into the paid plan from Plan & seats with changed seats', async () => {
    const plan: Plan = {
      renews_on: '2027-05-01', months_left: 1, trial: true, centre_year_cents: 1200000, bundle_credits: {}, pending: [],
      centres: [{ id: 'c1', name: 'Soweto', address: null, plan_until: '2027-05-01', programmes: [{ code: 'technical-support', title: 'Technical Support', seats: 20, used: 12, free: 8, ends_on: '2027-04-30' }] }],
    };
    const calls = mockApi({
      '/licences': { data: [], past: [], account: { blocked: false, open_invoices: 0, owed_cents: 0, overdue_cents: 0, payment_terms: { mode: 'pay_first', days: 0 } } },
      '/plan': { data: plan },
      '/plan/renewal/quote': { data: { items: [{ centre: 'c1', programme: 'technical-support', seats: 20 }], quote: { lines: [{ description: 'Centre plan: Soweto, 12 months to 20 Apr 2028', amount_cents: 1200000 }], subtotal_cents: 1200000, vat_cents: 180000, total_cents: 1380000, months: 12, renews_on: '2028-04-20', starts_on: '2027-04-20' } } },
      '/plan/renewal': { data: { opened: false, invoice: { id: 'i9', number: 'INV-000020', total_cents: 1380000, due_date: '2027-04-27' } } },
    }, session({ permissions: ['licences.manage'], navigation: nav('admin', 'admin.licences') }));
    renderAt('/admin/licences');

    expect(await screen.findByText('Free trial until 1 May 2027')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Add a centre' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Start my paid plan' }));
    expect(await screen.findByText('12 months, 20 April 2027 to 20 April 2028')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Seats'), { target: { value: '25' } });
    await waitFor(() => expect(calls.mock.calls.some(([, i]) => String((i as RequestInit | undefined)?.body ?? '').includes('"c1|technical-support":25'))).toBe(true));
    fireEvent.click(screen.getByRole('button', { name: 'Get invoice' }));
    await waitFor(() => expect(post(calls, '/plan/renewal')).toEqual({ seats: { 'c1|technical-support': 25 } }));
    expect(await screen.findByText(/Renewal invoice INV-000020 is ready/)).toBeInTheDocument();
  });
});
