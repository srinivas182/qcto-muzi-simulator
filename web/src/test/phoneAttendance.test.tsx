import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { attendanceLink, parseAttendanceQr, type AttendanceRegister, type CohortDetail } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

// 5c-4: the phone's key lives in IndexedDB; here a stand-in phone that "signs" with a fixed answer.
const phone = vi.hoisted(() => ({ saved: null as null | { deviceId: string; keys: object } }));
vi.mock('../lib/phoneKey', () => ({
  savedPhone: async () => phone.saved, phoneKeysSupported: () => true, browserId: () => '11111111-2222-4333-8444-555555555555',
  newKey: async () => ({ keys: {}, publicKey: 'PUB' }), savePhone: async (r: { deviceId: string; keys: object }) => { phone.saved = r; },
  attendMessage: (s: string, n: string, a: string, c = '') => `simuwork-attend|${s}|${n}|${a}|${c}`, signWith: async () => 'SIG',
}));
vi.mock('../lib/signingLocation', () => ({ signingLocation: async () => ({ latitude: -26.2485, longitude: 27.854, accuracy: 12, location: 'shared' }) }));

const S = '0f8fad5b-d9cb-469f-a165-70867728950e';
const challenge = { nonce: 'n'.repeat(32), checked_in: false, checked_out: false, ping: null, answered: false, closed: false };

beforeEach(() => { localStorage.clear(); phone.saved = null; });

describe('5c-4 the door (no sign-in)', () => {
  it('the class screen QR now opens the door page, and older links still read', () => {
    expect(attendanceLink('https://a.example', S, '123456')).toBe(`https://a.example/attend?s=${S}&c=123456`);
    expect(parseAttendanceQr(`https://a.example/learn/check-in?s=${S}&c=123456`)).toEqual({ session_id: S, code: '123456' });
  });

  it('a phone that is not registered is told how to register, or to sign in just today', async () => {
    mockApi({});
    renderAt(`/attend?s=${S}&c=482913`);
    expect(await screen.findByText("This phone isn't registered for check-in yet")).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sign in and register this phone' })).toHaveAttribute('href', `/learn/check-in?s=${S}&c=482913&register=1`);
    expect(screen.getByRole('link', { name: 'Just check in today by signing in' })).toHaveAttribute('href', `/learn/check-in?s=${S}&c=482913`);
  });

  it('a registered phone checks in by itself with the signed code and its location', async () => {
    phone.saved = { deviceId: 'd1', keys: {} };
    const sent: Record<string, unknown>[] = [];
    mockApi({
      [`/attend/${S}/challenge`]: { data: challenge },
      [`/attend/${S}`]: (init?: RequestInit) => { sent.push(JSON.parse(String(init?.body))); return { data: { status: 'present', first_name: 'Sipho', checked_out: false, late: false } }; },
    });
    renderAt(`/attend?s=${S}&c=482913`);
    expect(await screen.findByText('You\'re in, Sipho!')).toBeInTheDocument();
    expect(sent[0]).toMatchObject({ device_id: 'd1', action: 'in', code: '482913', signature: 'SIG', latitude: -26.2485, accuracy: 12, browser_id: '11111111-2222-4333-8444-555555555555' });
    expect(screen.getByRole('button', { name: 'Check out' })).toBeInTheDocument();
  });

  it('too far from the centre says how far, with a way to try again', async () => {
    phone.saved = { deviceId: 'd1', keys: {} };
    mockApi({
      [`/attend/${S}/challenge`]: { data: challenge },
      [`/attend/${S}`]: () => { throw new Error('unused'); },
    });
    const real = globalThis.fetch;
    vi.stubGlobal('fetch', vi.fn(async (input: string, init?: RequestInit) => (String(input).endsWith(`/attend/${S}`)
      ? new Response(JSON.stringify({ message: 'x', errors: { location: ['too_far:840'] } }), { status: 422, headers: { 'Content-Type': 'application/json' } })
      : (real as typeof fetch)(input, init))));
    renderAt(`/attend?s=${S}&c=482913`);
    expect(await screen.findByText("You're about 840 m from the centre. Check in when you're there (within 100 m).")).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });
});

describe('5c-4 learner registers the phone', () => {
  it('registers this phone and then waits for the facilitator', async () => {
    let asked = false;
    mockApi({
      '/learn/attendance/phone': (init?: RequestInit) => {
        const d9 = { id: 'd9', label: 'Chrome on Android', status: 'pending', at: '2027-03-10T07:00:00Z' };
        if (init?.method === 'POST') { asked = true; return { data: d9 }; }
        return { data: { active: null, pending: asked ? d9 : null } };
      },
    }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/check-in?register=1');
    fireEvent.click(await screen.findByRole('button', { name: 'Register this phone' }));
    expect(await screen.findByText('Waiting for approval')).toBeInTheDocument();
    expect(phone.saved).toEqual({ deviceId: 'd9', keys: {} });
  });
});

describe('5c-4 facilitator', () => {
  const facilitator = () => session({ permissions: ['attendance.mark', 'classes.view', 'learners.manage'], navigation: nav('admin') });
  const reg: AttendanceRegister = {
    id: S, cohort: { id: 'c1', name: 'TS March' }, title: null, place: 'centre', starts_at: '2027-03-10T07:00:00Z', ends_at: '2027-03-10T10:00:00Z', grace_minutes: 15, closed: false,
    counts: { present: 2, late: 0, absent: 0, waiting: 0, flagged: 1 }, headcount: 1, over_headcount: true, ping: null, pings: 1, phones: 1, opener_located: true, opener_distance_m: 12, phone_requests: 1,
    rows: [
      { enrolment_id: 'e1', name: 'Sipho Ndlovu', status: 'present', flags: [], source: 'learner', checked_in_at: '2027-03-10T07:02:00Z', distance_m: 20, reason: null, mark_id: 'm1', selfie: false, method: 'phone', missed: 0, phone: 'active', phone_request: null },
      { enrolment_id: 'e2', name: 'Thandi Mokoena', status: 'present', flags: ['not_registered', 'missed_check'], source: 'learner', checked_in_at: '2027-03-10T07:05:00Z', distance_m: 30, reason: null, mark_id: 'm2', selfie: false, method: 'code', missed: 1, phone: 'pending', phone_request: { id: 'd2', label: 'Safari on iPhone', at: '2027-03-10T07:00:00Z', replaces: false } },
    ],
    now: { code: '482913', qr: '', seconds_left: 12 },
  };

  it('sees the headcount warning, the flags, asks "still here?" and approves a phone', async () => {
    const calls = mockApi({ [`/attendance-sessions/${S}`]: { data: reg }, [`/attendance-sessions/${S}/ping`]: { data: reg }, '/attendance-devices/d2/decide': { data: { id: 'd2', status: 'active' } } }, facilitator());
    renderAt(`/teach/attendance/${S}`);
    expect(await screen.findByRole('alert')).toHaveTextContent('2 checked in but you counted 1 in the room');
    expect(screen.getByText('Own phone')).toBeInTheDocument();
    expect(screen.getByText('Signed in, not their registered phone')).toBeInTheDocument();
    expect(screen.getByText('Missed 1 still-here check(s)')).toBeInTheDocument();
    expect(screen.getByText(/you opened this 12 m from the centre/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Ask: still here?' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/ping') && i?.method === 'POST')).toBe(true));
    fireEvent.click(screen.getByRole('button', { name: 'Approve phone' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/attendance-devices/d2/decide') && JSON.parse(String(i?.body)).approve === true)).toBe(true));
  });

  it('the class page opens the register and says what needs attention, opening that section', async () => {
    const detail = {
      id: 'c1', name: 'TS March', programme: { id: 'p1', title: 'Technical Support' }, version: 1, centre: { id: 'ce1', name: 'Soweto' }, starts_on: '2027-03-01', ends_on: null, facilitators: [],
      join_code: 'ABCD2345', join_open: true, free_seats: 3, archived: false,
      enrolments: [{ id: 'e1', status: 'active', progress: 10, at_risk: true, induction: 'learner_signed', induction_waived: false, seat_returns_on: null, holds_seat: true, reason: null, learner: { id: 'l1', name: 'Sipho Ndlovu' } }],
    } as unknown as CohortDetail;
    mockApi({ '/cohorts/c1': { data: detail }, '/cohorts/c1/phones': { data: [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', active: null, pending: { id: 'd1', label: 'Chrome on Android', status: 'pending', at: '2027-03-10T07:00:00Z' } }] } }, facilitator());
    renderAt('/admin/cohorts/c1');
    expect(await screen.findByRole('link', { name: 'Open register' })).toHaveAttribute('href', '/teach/attendance?cohort=c1');
    const strip = within(await screen.findByRole('region', { name: 'Needs attention' }));
    expect(strip.getByText('1 learner(s) quiet')).toBeInTheDocument();
    expect(strip.getByText('1 induction(s) to countersign')).toBeInTheDocument();
    fireEvent.click(await strip.findByText('1 phone(s) to approve'));
    const phones = screen.getByRole('button', { name: /Check-in phones/ });
    expect(phones).toHaveAttribute('aria-expanded', 'true');
    expect(await screen.findByRole('button', { name: 'Approve phone' })).toBeInTheDocument();
    // Closing a section is remembered on this device.
    fireEvent.click(screen.getByRole('button', { name: /^Learners/ }));
    expect(JSON.parse(localStorage.getItem('sw.class.sections') ?? '{}')).toMatchObject({ learners: false, phones: true });
  });
});
