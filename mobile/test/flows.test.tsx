import * as SecureStore from 'expo-secure-store';
import { act, cleanup, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { mockApi, seed, session, branding } from './helpers';

/** Type into a field by calling its change handler (works for fields that appear after a state change). */
const type = (label: string, text: string) => act(async () => { (await screen.findByLabelText(label)).props.onChangeText(text); });

/** Let state updates, effects and screen transitions finish before the next touch (renderRouter uses fake timers). */
const settle = () => act(async () => { jest.advanceTimersByTime(1000); });

// Finish animations and pending work from one test before the next one renders.
afterEach(async () => {
  await settle();
  cleanup();
});

describe('first start', () => {
  const tenantApi = () => mockApi({ '/tenant': (_b: unknown, init: RequestInit) => [(init.headers as Record<string, string>)['X-Tenant'] === 'ubuntu' ? 200 : 404, { data: { id: 't1', slug: 'ubuntu', name: 'Ubuntu Skills Academy', status: 'active', branding, locales: {} } }] });

  it('lets people pick their language before anything else', async () => {
    tenantApi();
    await renderRouter('./app', { initialUrl: '/' });
    const zulu = await screen.findByRole('radio', { name: 'isiZulu' });
    await act(async () => fireEvent.press(zulu));
    expect(await screen.findByText('Qala')).toBeOnTheScreen();
    expect(screen.getByText('Zilolongele umsebenzi wangempela, noma kuphi.')).toBeOnTheScreen();
  });

  it('explains when an academy code is unknown', async () => {
    tenantApi();
    await renderRouter('./app', { initialUrl: '/academy' });
    await type('Academy code', 'nope');
    await settle();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Continue' })));
    expect(await screen.findByText("We couldn't find that academy. Check the code and try again.")).toBeOnTheScreen();
  });

  it('accepts a typed academy address and moves on to sign-in', async () => {
    const calls = tenantApi();
    await renderRouter('./app', { initialUrl: '/academy' });
    await type('Academy code', ' UBUNTU.simuwork.co.za ');
    await settle();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Continue' })));
    await settle();
    expect(await screen.findByText('Sign in to Ubuntu Skills Academy')).toBeOnTheScreen();
    expect(calls.at(-1)?.init.headers).toMatchObject({ 'X-Tenant': 'ubuntu' });
  });
});

describe('sign-in', () => {
  it('signs in by phone code, keeps the token in the keystore, and opens the learner home', async () => {
    await seed();
    let verifyBody: Record<string, unknown> | undefined;
    mockApi({
      '/auth/otp/request': { sent_to: '+27 82 *** 4567' },
      '/auth/otp/verify': ((b: Record<string, unknown>) => { verifyBody = b; return [200, { token: 'tok-9', token_type: 'Bearer' }]; }) as never,
      '/session': { data: session() },
    });
    await renderRouter('./app', { initialUrl: '/sign-in' });

    await type('Mobile number', '082 123 4567');
    await settle();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Send code' })));
    await type('6-digit code', '123456');
    await settle();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Sign in' })));

    await waitFor(() => expect(SecureStore.setItemAsync).toHaveBeenCalledWith('sw_token', 'tok-9', expect.anything()));
    await settle();
    expect(verifyBody).toMatchObject({ phone: '082 123 4567', code: '123456', client: 'mobile' });
    expect(await screen.findByText(/Good (morning|afternoon|evening), Thandiwe/)).toBeOnTheScreen();
    expect(screen.getByRole('tab', { name: 'Challenges' })).toBeOnTheScreen();
  });

  it('gives a facilitator today\'s registers and opens one from the phone, with no learning tabs', async () => {
    await seed({ signedIn: true });
    const reg = { id: 'r1', cohort: { id: 'c1', name: 'TS March' }, title: null, place: 'centre', starts_at: '2027-03-10T07:00:00Z', ends_at: '2027-03-10T10:00:00Z', grace_minutes: 15, closed: false,
      counts: { present: 0, late: 0, absent: 0, waiting: 1, flagged: 0 }, rows: [{ enrolment_id: 'e1', name: 'Sipho Ndlovu', status: 'waiting', flags: [], source: null, checked_in_at: null, distance_m: null, reason: null, mark_id: null, selfie: false }],
      now: { code: '482913', qr: 'simuwork:attend:r1:482913', seconds_left: 20 } };
    const calls = mockApi({ '/session': { data: session({ permissions: ['classes.view', 'attendance.mark'] }) }, '/staff/today': { data: { registers: [], classes: [{ id: 'c1', name: 'TS March' }] } },
      '/cohorts/c1/attendance-sessions': { data: reg }, '/attendance-sessions/r1': { data: reg } });
    await renderRouter('./app', { initialUrl: '/home' });
    await act(async () => fireEvent.press(await screen.findByLabelText('Open a register for TS March')));
    expect(await screen.findByText('482 913')).toBeOnTheScreen();
    expect(screen.getByText('Sipho Ndlovu')).toBeOnTheScreen();
    expect(calls.some((c) => c.path === '/cohorts/c1/attendance-sessions' && c.init.method === 'POST')).toBe(true);
  });

  it('shows a manager the numbers and an assessor the runs to decide', async () => {
    await seed({ signedIn: true });
    const run = { id: 'a1', kind: 'run', enrolment_id: 'e1', learner: 'Thandi Mokoena', cohort: 'TS', task: { id: 't1', code: 'TS-P01', title: 'Fix the slow PC' }, round: 1, rounds_allowed: 3, score: 92, passed: true, critical: false };
    mockApi({ '/session': { data: session({ permissions: ['staff.manage', 'assessments.review'] }) },
      '/staff/today': { data: { numbers: { learners: 42, attendance_week: 86, at_risk: 3, runs_week: 120 }, assess: { runs: 1, observe: 0, mark: 2, next: [run] } } } });
    await renderRouter('./app', { initialUrl: '/home' });
    expect(await screen.findByText('86%')).toBeOnTheScreen();
    expect(screen.getByText('1 runs · 0 observations · 2 tests to mark')).toBeOnTheScreen();
    expect(screen.getByText('Thandi Mokoena')).toBeOnTheScreen();
    expect(screen.queryByRole('tab', { name: 'Challenges' })).toBeNull();
  });

  it('lets a moderator agree a sampled decision from the phone', async () => {
    await seed({ signedIn: true });
    const item = { id: 'm1', reason: 'random', learner: 'Thandi Mokoena', assessor: 'Sibusiso', task: { code: 'TS-P01', title: 'Fix the slow PC' }, result: 'competent', appeal_text: null };
    let open = [item];
    const calls = mockApi({ '/session': { data: session({ permissions: ['moderation.perform'] }) }, '/staff/today': { data: { moderation: { open: 1, next: [] } } },
      '/moderation': (() => [200, { data: open }]) as never, '/moderation/m1': (() => { open = []; return [200, { data: item }]; }) as never });
    await renderRouter('./app', { initialUrl: '/home' });
    await act(async () => fireEvent.press(await screen.findByText('Moderation')));
    await act(async () => fireEvent.press(await screen.findByText('Thandi Mokoena · TS-P01')));
    await act(async () => fireEvent.press(screen.getByText('Agree')));
    await waitFor(() => expect(calls.some((c) => c.path === '/moderation/m1' && c.init.method === 'POST')).toBe(true));
    expect(await screen.findByText('Nothing waiting for moderation')).toBeOnTheScreen();
  });

  it('sends a signed-out person to sign-in', async () => {
    await seed();
    mockApi({});
    await renderRouter('./app', { initialUrl: '/home' });
    expect(await screen.findByText('Welcome back')).toBeOnTheScreen();
  });
});
