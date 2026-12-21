import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { SignupRow } from '../pages/hq/Signups';
import { mockApi, nav, renderAt, session } from './harness';
import { fillAcademyStep } from './onboardingSteps';

afterEach(() => vi.unstubAllGlobals());

const TOKEN = 'a'.repeat(48);
const offer = {
  open: true, centre_year_cents: 1200000, vat_rate: 15, includes: ['Attendance with selfie and location check-in'], renews_on: '2028-02-01', platform_domain: 'julocodesimulators.com',
  bundles: [{ kind: 'sms', size: 1000, cents: 35000 }, { kind: 'whatsapp', size: 0, cents: 0 }],
  programmes: [{ code: 'technical-support', title: 'Technical Support', min_seats: 10, prices: [{ from_seats: 10, unit_price_cents: 250000 }] }],
  link: { email: 'owner@kasi.test', name: 'Thandi Mokoena', academy: 'Kasi Skills Academy' },
};
const quote = { lines: [{ type: 'centre', description: 'Centre plan: Soweto, 12 months to 1 Feb 2028', amount_cents: 1200000, centre: 'c1' }], subtotal_cents: 1200000, vat_cents: 180000, total_cents: 1380000, vat_rate: 15, months: 12, renews_on: '2028-02-01' };
const body = (calls: ReturnType<typeof mockApi>, end: string) => JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === 'POST')?.[1] as RequestInit).body));

describe('CP-3 set up an academy', () => {
  it('walks an HQ link through centres, seats and the price, then creates the academy', async () => {
    const calls = mockApi({
      [`/signup/link/${TOKEN}`]: (init?: RequestInit) => (init?.method === 'POST' ? { data: { status: 'approved', academy_url: 'https://kasi-skills-academy.julocodesimulators.com', email: 'owner@kasi.test' } } : { data: offer }),
      '/signup/quote': { data: quote },
    });
    renderAt(`/start/${TOKEN}`);

    expect(await screen.findByDisplayValue('Kasi Skills Academy')).toBeInTheDocument();
    expect(await screen.findByLabelText('Email')).toHaveValue('owner@kasi.test');
    expect(screen.getByText('kasi-skills-academy.julocodesimulators.com')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Next' })).toBeDisabled(); // OB-1: address, mobile, code and password first
    await fillAcademyStep({ link: true });
    fireEvent.change(screen.getByLabelText('Company registration number'), { target: { value: '12345' } });
    expect(screen.getByText('Use the CIPC format, e.g. 2015/123456/07.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Company registration number'), { target: { value: '2015/123456/07' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    fireEvent.change(screen.getByLabelText('Centre 1'), { target: { value: 'Soweto' } });
    expect(screen.getByText('1 × R 12 000,00 a year')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByRole('button', { name: 'Next' })).toBeDisabled(); // no seats yet
    fireEvent.change(within(screen.getByRole('region', { name: 'Soweto' })).getByLabelText('Seats'), { target: { value: '30' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    // WT-2: the website design, with the one that suits the programmes chosen already selected.
    expect(screen.getByRole('heading', { name: 'Your website' })).toBeInTheDocument();
    const jac = screen.getByRole('button', { name: /Jacaranda/ });
    expect(jac).toHaveAttribute('aria-pressed', 'true');
    expect(within(jac).getByText('Recommended for you')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Corporate/ }));
    fireEvent.click(screen.getByRole('radio', { name: '#0B5D4B' }));
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(await screen.findByText('R 13 800,00')).toBeInTheDocument();
    fireEvent.click(screen.getByLabelText(/SMS messages/));
    const create = screen.getByRole('button', { name: 'Create my academy' });
    expect(create).toBeDisabled();
    fireEvent.click(screen.getByLabelText('I accept the terms of service.'));
    fireEvent.click(screen.getByLabelText(/I agree that my academy/));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Create my academy' })).toBeEnabled());
    fireEvent.click(screen.getByRole('button', { name: 'Create my academy' }));

    expect(await screen.findByText('Your academy is ready')).toBeInTheDocument();
    const sent = body(calls, `/signup/link/${TOKEN}`);
    expect(sent).toMatchObject({ academy: { name: 'Kasi Skills Academy', slug: 'kasi-skills-academy', registration_number: '2015/123456/07', vat_number: null,
      address: { line1: '12 Vilakazi Street', city: 'Soweto', province: 'Gauteng', postal_code: '1804', line2: null } },
    name: 'Thandi Mokoena', email: null, phone: '+27821234567', phone_code: '123456', email_code: null, password: 'a-strong-pass-1', consents: { terms: true, popia_processing: true },
    website: { layout: 'corporate', primary: '#0B5D4B', accent: '#F2B33D' } });
    expect(sent.cart).toEqual([{ type: 'seats', centre: sent.centres[0].ref, programme: 'technical-support', seats: 30 }, { type: 'bundle', kind: 'sms' }]);
  });

  it('says sign-up is by invitation when HQ has it off', async () => {
    mockApi({ '/signup/offer': { data: { ...offer, open: false, link: null } } });
    renderAt('/start');
    expect(await screen.findByText('Sign-up is by invitation. Contact HQ to get a link.')).toBeInTheDocument();
  });

  it('lets HQ send a link and approve a waiting sign-up on account', async () => {
    const row: SignupRow = {
      id: 's1', source: 'public', status: 'pending', email: 'owner@kasi.test', name: 'Thandi Mokoena', on_account: false, reason: null,
      academy: { name: 'Kasi Skills Academy', slug: 'kasi-skills-academy' }, centres: [{ ref: 'c1', name: 'Soweto', town: 'Johannesburg' }],
      quote: { lines: [{ description: 'Centre plan: Soweto', amount_cents: 1200000 }], total_cents: 1380000, renews_on: '2028-02-01' }, tenant: null, submitted_at: null, created_at: null,
    };
    const calls = mockApi({
      '/platform/signups': (init?: RequestInit) => (init?.method === 'POST' ? { data: { ...row, status: 'invited' }, url: `https://admin.julocodesimulators.com/start/${TOKEN}` } : { data: [row], public_signup: true }),
      '/platform/signups/s1/approve': { data: { ...row, status: 'approved' } },
    }, session({ area: 'platform', tenant: null, permissions: ['providers.manage'], navigation: nav('hq', 'hq.signups') }));
    renderAt('/hq/signups');

    fireEvent.click(await screen.findByRole('button', { name: /Kasi Skills Academy/ }));
    expect(await screen.findByText('Soweto (Johannesburg)')).toBeInTheDocument();
    fireEvent.click(await screen.findByLabelText(/On account/));
    fireEvent.click(screen.getByRole('button', { name: 'Approve and create' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/s1/approve'))).toBe(true));
    expect(body(calls, '/s1/approve')).toEqual({ on_account: true });

    fireEvent.click(screen.getByRole('button', { name: 'Send a set-up link' }));
    fireEvent.change(screen.getByLabelText('Email of the academy admin'), { target: { value: 'new@academy.test' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send link' }));
    expect(await screen.findByDisplayValue(`https://admin.julocodesimulators.com/start/${TOKEN}`)).toBeInTheDocument();
    expect(body(calls, '/platform/signups')).toEqual({ email: 'new@academy.test', name: null, academy: null, on_account: false });
  });
});
