import AsyncStorage from '@react-native-async-storage/async-storage';
import { act, cleanup, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { mockApi, seed, session } from './helpers';

/** SL-3: a lesson shows one part at a time; press "Next: …" until `find` shows something. */
async function turnTo<T>(find: () => T | null): Promise<T> {
  for (let i = 0; i < 30; i++) {
    const hit = find();
    if (hit) return hit;
    const next = screen.queryByText(/^Next: /);
    if (!next) break;
    await act(async () => fireEvent.press(next));
  }
  return find() as T;
}


const settle = () => act(async () => { jest.advanceTimersByTime(1000); });
afterEach(async () => { await settle(); cleanup(); });

const home = {
  learner: { name: 'Thandiwe Zulu', qcto_missing: 2 },
  enrolments: [{
    id: 'e1', status: 'enrolled', progress: 0, started: false, programme: { code: 'technical-support', title: 'Technical Support', prefix: 'TS' }, version: 1,
    cohort: { name: 'TS February 2027', centre: 'Durban campus', facilitators: ['Ayesha Patel'] }, starts_on: '2020-02-03', ends_on: '2099-12-03', days_left: 120, seat_returns_on: '2099-02-17',
  }],
};

describe('learner home', () => {
  it('shows my programme and starts it when I tap Start learning', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({ '/session': { data: session() }, '/learn/home': { data: home }, '/learn/enrolments/e1/start': { data: { status: 'active' } } });
    await renderRouter('./app', { initialUrl: '/home' });
    expect(await screen.findByText('Technical Support')).toBeOnTheScreen();
    expect(screen.getByText('120 days left')).toBeOnTheScreen();
    expect(screen.getByText('Durban campus')).toBeOnTheScreen();
    expect(screen.getByText('Complete your details.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Start learning' })));
    await waitFor(() => expect(calls.some((c) => c.path === '/learn/enrolments/e1/start' && c.init.method === 'POST')).toBe(true));
  });

  it('joins a class with the code from the poster', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({ '/session': { data: session() }, '/learn/home': { data: { learner: null, enrolments: [] } }, '/cohorts/join': { data: { enrolment_id: 'e9', cohort: 'TS February 2027' } } });
    await renderRouter('./app', { initialUrl: '/home' });
    await act(async () => (await screen.findByLabelText('Class code')).props.onChangeText('abcd2345'));
    await settle();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Join' })));
    expect(await screen.findByText('You are in TS February 2027')).toBeOnTheScreen();
    expect(JSON.parse(String(calls.find((c) => c.path === '/cohorts/join')!.init.body))).toEqual({ code: 'ABCD2345' });
  });
});

describe('lesson player', () => {
  const lesson = {
    id: 'a1', code: 'TS-L02', title: 'Working safely inside a PC', minutes: 5, content_version: 2, locale: 'en', assets: {}, scenarios: {},
    blocks: [
      { id: 'b1', type: 'narration', script: 'Two habits keep you safe.', audio_asset_id: null },
      { id: 'b2', type: 'check', prompt: 'What do you do first?', options: ['Open the case', 'Switch off and unplug'], answer: 1, explain: 'Power first.', outcome: null },
    ],
  };

  it('opens the next lesson from the Continue card, saves the answer and syncs the result', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/home': { data: { ...home, enrolments: [{ ...home.enrolments[0], next: { id: 'a1', kind: 'lesson', title: 'Working safely inside a PC', minutes: 5, started: false } }] } },
      '/learn/enrolments/e1/lessons/a1?locale=en': { data: lesson },
      '/learn/attempts/sync': ((b: { attempts: { client_id: string }[] }) => [200, { data: { accepted: b.attempts.map((a) => a.client_id), rejected: [], progress: { e1: 40 } } }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/home' });
    await act(async () => fireEvent.press(await screen.findByText('Working safely inside a PC')));
    await settle();
    expect(await screen.findByText('Two habits keep you safe.')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Finish lesson' })).toBeDisabled();
    const option = await turnTo(() => screen.queryByText('Switch off and unplug'));
    await act(async () => fireEvent.press(option));
    await settle();
    expect(screen.getByText(/Power first./)).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'Finish lesson' })));
    await settle();
    expect(await screen.findByText('Lesson done. Well done!')).toBeOnTheScreen();
    expect(screen.getByText('Saved to your record.')).toBeOnTheScreen();
    const sent = JSON.parse(String(calls.find((c) => c.path === '/learn/attempts/sync')!.init.body)).attempts[0];
    expect(sent).toMatchObject({ enrolment_id: 'e1', activity_id: 'a1', mode: 'lesson', completed: true, score: 100, device: 'mobile' });
  });
});

describe('simulator', () => {
  const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] };
  const scenario = {
    id: 's1', code: 'TS-S01', title: 'A PC won’t boot', summary: null, minutes: 12, content_version: 1, locale: 'en', lessons: { 'TS-L02': 'l2' }, results: { practice: null, job: null },
    content: { scene: 'pc-bench', pass_mark: 70, variants: [], job: { minutes: 12, customer: 'Thandi' }, steps: [
      { ...base, id: 'unplug', type: 'tap', target: 'wall-switch', prompt: 'Make the PC safe.', critical: true, why: 'Live PCs shock.', lesson: { code: 'TS-L02', block: null },
        sets: { 'wall-switch': 'off' }, wrong: [{ on: 'case-panel', effect: 'spark', message: 'You opened a live PC.' }] },
      { ...base, id: 'fitram', type: 'place', target: 'ram-new', slot: 'slot-a1', prompt: 'Fit the new RAM.', sets: { 'ram-new': 'in' } },
    ] },
  };

  it('plays a customer call: transcript, the customer’s mood, and the moments in the debrief', async () => {
    await seed({ signedIn: true });
    const call = { ...scenario, id: 's7', content: { scene: 'phone-call', pass_mark: 70, variants: [], job: null, steps: [
      { ...base, id: 'greet', type: 'choose', moment: 'greet', line: '', prompt: 'Answer the call.', options: ['Good morning, service desk.', 'Yes?'], answer: 0, wrong: [{ on: 'option:1', effect: 'customer', message: 'The caller is unsure who she reached.' }] },
      { ...base, id: 'verify', type: 'choose', moment: 'verify', critical: true, line: 'Please reset my password.', prompt: 'What do you do first?', options: ['Reset it now.', 'Check who she is first.'], answer: 1 },
    ] } };
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/scenarios/s7?locale=en': { data: call },
      '/learn/attempts/sync': ((b: { attempts: { client_id: string }[] }) => [200, { data: { accepted: b.attempts.map((a) => a.client_id), rejected: [], progress: { e1: 60 } } }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/simulator/s7' });
    await act(async () => fireEvent.press(await screen.findByText('Start: Practice')));
    await act(async () => { const go = screen.queryByText('Start the job'); if (go) fireEvent.press(go); }); // SL-1: the job story card
    expect(await screen.findByText('Phone call')).toBeOnTheScreen();
    expect(screen.getByText('The customer feels calm.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Yes?')));
    expect(screen.getByText(/The caller is unsure who she reached\./)).toBeOnTheScreen();
    expect(screen.getByText('The customer feels annoyed.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Good morning, service desk.')));
    expect(screen.getByLabelText('You: Good morning, service desk.')).toBeOnTheScreen();
    expect(screen.getByLabelText('Customer: Please reset my password.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Check who she is first.')));
    await settle();
    expect(await screen.findByText('Score 88%')).toBeOnTheScreen();
    expect(screen.getByLabelText('Greet: needs work')).toBeOnTheScreen();
    expect(screen.getByLabelText('Check who it is: right first time')).toBeOnTheScreen();
    const sent = JSON.parse(String(calls.find((c) => c.path === '/learn/attempts/sync')!.init.body)).attempts[0];
    expect(sent).toMatchObject({ activity_id: 's7', completed: true, score: 88 });
  });

  it('with the provider’s AI roleplay on, the learner types to the AI customer; the turn goes with the attempt', async () => {
    await seed({ signedIn: true });
    const call = { ...scenario, id: 's8', roleplay: true, content: { scene: 'phone-call', pass_mark: 70, variants: [], job: null, steps: [
      { ...base, id: 'greet', type: 'choose', moment: 'greet', line: '', prompt: 'Answer the call.', options: ['Good morning, service desk.', 'Yes?'], answer: 0 },
    ] } };
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/scenarios/s8?locale=en': { data: call },
      '/learn/enrolments/e1/scenarios/s8/roleplay': (() => [201, { data: { turn: '11111111-1111-4111-8111-111111111111', ok: true, reply: 'Hi, it’s Lerato.', feedback: null } }]) as never,
      '/learn/attempts/sync': ((b: { attempts: { client_id: string }[] }) => [200, { data: { accepted: b.attempts.map((a) => a.client_id), rejected: [], progress: { e1: 60 } } }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/simulator/s8' });
    await act(async () => fireEvent.press(await screen.findByText('Start: Practice')));
    await act(async () => { const go = screen.queryByText('Start the job'); if (go) fireEvent.press(go); }); // SL-1: the job story card
    expect(screen.queryByText('Yes?')).toBeNull();
    await act(async () => fireEvent.changeText(screen.getByLabelText('Say it your own way'), 'Morning, IT desk here!'));
    await act(async () => fireEvent.press(screen.getByText('Send')));
    await settle();
    expect(JSON.parse(String(calls.find((c) => c.path === '/learn/enrolments/e1/scenarios/s8/roleplay')!.init.body))).toMatchObject({ step: 'greet', said: 'Morning, IT desk here!' });
    expect(await screen.findByText('Score 100%')).toBeOnTheScreen();
    const sent = JSON.parse(String(calls.find((c) => c.path === '/learn/attempts/sync')!.init.body)).attempts[0];
    expect(sent.result.events[0]).toMatchObject({ step: 'greet', action: 'choose', value: '0', turn: '11111111-1111-4111-8111-111111111111' });
  });

  it('a desktop scenario without the desk view on the phone falls back to the list, with a typing box', async () => {
    await seed({ signedIn: true });
    const desk = { ...scenario, id: 's9', content: { scene: 'helpdesk-desk', pass_mark: 70, variants: [], job: null, steps: [
      { ...base, id: 'renew', type: 'type', target: 'term', prompt: 'Get the PC a new network address.', answers: ['ipconfig /renew'], wrong: [{ on: 'term', effect: 'none', message: 'That command does not ask for a new address.' }] },
      { ...base, id: 'close', type: 'tap', target: 'ticket-resolve', prompt: 'Resolve the ticket.' },
    ] } };
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/scenarios/s9?locale=en': { data: desk },
      '/learn/attempts/sync': ((b: { attempts: { client_id: string }[] }) => [200, { data: { accepted: b.attempts.map((a) => a.client_id), rejected: [], progress: { e1: 60 } } }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/simulator/s9' });
    await act(async () => fireEvent.press(await screen.findByText('Start: Practice')));
    await act(async () => { const go = screen.queryByText('Start the job'); if (go) fireEvent.press(go); }); // SL-1: the job story card
    expect(await screen.findByText('Get the PC a new network address.')).toBeOnTheScreen();
    const box = screen.getByLabelText('Command prompt');
    await act(async () => fireEvent.changeText(box, 'ipconfig'));
    await act(async () => fireEvent(box, 'submitEditing'));
    expect(screen.getByText(/That command does not ask for a new address\./)).toBeOnTheScreen();
    await act(async () => fireEvent.changeText(screen.getByLabelText('Command prompt'), '  IPCONFIG /renew '));
    await act(async () => fireEvent.press(screen.getByText('Enter')));
    await act(async () => fireEvent.press(await screen.findByText('Resolve ticket')));
    await settle();
    expect(await screen.findByText('Score 88%')).toBeOnTheScreen();
    const sent = JSON.parse(String(calls.find((c) => c.path === '/learn/attempts/sync')!.init.body)).attempts[0];
    expect(sent).toMatchObject({ activity_id: 's9', completed: true, score: 88 });
  });

  it('plays a practice run step by step, shows consequences and debriefs with the server-matching score', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/scenarios/s1?locale=en': { data: scenario },
      '/learn/attempts/sync': ((b: { attempts: { client_id: string }[] }) => [200, { data: { accepted: b.attempts.map((a) => a.client_id), rejected: [], progress: { e1: 60 } } }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/simulator/s1' });
    await act(async () => fireEvent.press(await screen.findByText('Start: Practice')));
    expect(screen.getByText('Your job')).toBeOnTheScreen(); // SL-1: the job story card comes first
    await act(async () => fireEvent.press(screen.getByText('Start the job')));
    expect(await screen.findByText('Make the PC safe.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Side panel of the case')));
    expect(screen.getByText(/You opened a live PC\./)).toBeOnTheScreen();
    // The coach (offline here, so the author's note) explains why.
    await act(async () => fireEvent.press(screen.getByText('Why?')));
    await settle();
    expect(await screen.findByText('Live PCs shock.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Wall socket switch')));
    await act(async () => fireEvent.press(screen.getByText('New RAM stick')));
    expect(screen.getByText('Holding the new ram stick. Now tap where it goes.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Memory slot A1')));
    await settle();
    expect(await screen.findByText('Score 88%')).toBeOnTheScreen(); // (0.75 + 1) / 2; asking "why" is free
    expect(screen.getByText('Review the lesson')).toBeOnTheScreen();
    const sent = JSON.parse(String(calls.find((c) => c.path === '/learn/attempts/sync')!.init.body)).attempts[0];
    expect(sent).toMatchObject({ activity_id: 's1', mode: 'practice', completed: true, score: 88, device: 'mobile' });
  });

  it('SC-2: a learner reports a problem with a step; HQ gets it with the step', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/scenarios/s1?locale=en': { data: scenario },
      '/learn/enrolments/e1/feedback': { data: { id: 'f1' } },
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/simulator/s1' });
    await act(async () => fireEvent.press(await screen.findByText('Start: Practice')));
    await act(async () => { const go = screen.queryByText('Start the job'); if (go) fireEvent.press(go); }); // SL-1: the job story card
    expect(await screen.findByText('Make the PC safe.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Report a problem')));
    await act(async () => fireEvent.changeText(screen.getByLabelText('What went wrong on this step?'), 'The switch is not on the screen'));
    expect(screen.getByDisplayValue('The switch is not on the screen')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Send report')));
    await settle();
    expect(await screen.findByText('Thanks. HQ has your report and will fix it.')).toBeOnTheScreen();
    const sent = JSON.parse(String(calls.find((c) => c.path === '/learn/enrolments/e1/feedback')!.init.body));
    expect(sent).toEqual({ step: 'unplug', verdict: 'wrong', activity_id: 's1', body: 'Learner report: The switch is not on the screen' });
  });
});

describe('job-ready checklist', () => {
  it('shows each skill with its status, from the programme screen', async () => {
    await seed({ signedIn: true });
    mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/activities': { data: { progress: 40, activities: [] } },
      '/learn/enrolments/e1/checklist': { data: { areas: [{ number: 2, title: 'Diagnose faults', outcomes: [
        { code: 'TS-2.2', statement: 'Diagnose memory faults', plain_words: 'Find why a PC will not start', status: 'shown' },
        { code: 'TS-2.3', statement: 'Diagnose network faults', plain_words: null, status: 'not_yet' },
      ] }] } },
    });
    await renderRouter('./app', { initialUrl: '/learn/e1' });
    await act(async () => fireEvent.press(await screen.findByText('Job-ready checklist')));
    expect(await screen.findByText('1 of 2 skills shown')).toBeOnTheScreen();
    expect(screen.getByLabelText('Find why a PC will not start: Shown on a real job')).toBeOnTheScreen();
  });

  it('shares a read-only link through the phone’s share sheet', async () => {
    const { Share } = jest.requireActual<typeof import('react-native')>('react-native');
    const spy = jest.spyOn(Share, 'share').mockResolvedValue({ action: 'sharedAction' } as never);
    await seed({ signedIn: true });
    mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/checklist': { data: { areas: [] } },
      '/learn/enrolments/e1/shares': { data: { id: 'sh1', label: null, created_at: '', expires_at: '', views: 0, live: true, url: 'https://ubuntu.simuwork.co.za/c/TOKEN' } },
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/checklist' });
    await act(async () => fireEvent.press(await screen.findByText('Share with a mentor or employer')));
    await settle();
    expect(spy).toHaveBeenCalledWith({ message: 'Job-ready checklist: https://ubuntu.simuwork.co.za/c/TOKEN' });
  });
});

describe('offline packs', () => {
  const lesson = { id: 'l1', code: 'TS-L01', title: 'Working safely', minutes: 4, content_version: 1, locale: 'en', scenarios: {},
    assets: { a1: { id: 'a1', kind: 'image', url: 'https://cdn.test/a1.webp', mime: 'image/webp', bytes: 2000, name: 'strap' } },
    blocks: [{ id: 'b1', type: 'narration', script: 'Offline narration works.', audio_asset_id: null }], audio: { b1: ['/storage/speech/en/ab/abc111.mp3'] } };
  const scenario = { id: 's1', code: 'TS-S01', title: 'A PC won’t boot', summary: null, minutes: 12, content_version: 1, locale: 'en', lessons: {}, audio: { unplug: { prompt: '/storage/speech/en/cd/cde222.mp3', line: null } },
    content: { scene: 'pc-bench', pass_mark: 70, job: null, variants: [], steps: [{ id: 'unplug', type: 'tap', target: 'wall-switch', prompt: 'Make it safe.', hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] }] } };
  const pack = { format: 1, enrolment_id: 'e1', locale: 'en', version: 'v1', built_at: '', bytes: 3_200_000, lessons: { l1: lesson }, scenarios: { s1: scenario },
    assets: [lesson.assets.a1], runtime: { url: 'https://ubuntu.simuwork.test/embed/sim-3d.html', scenes: ['pc-bench'] } };

  it('downloads a programme, then lessons and the 3D simulator work with no connection', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/activities': { data: { progress: 0, activities: [] } }, '/learn/enrolments/e1/pack?locale=en': { data: pack } });
    await renderRouter('./app', { initialUrl: '/learn/e1' });
    const { Alert } = jest.requireActual<typeof import('react-native')>('react-native');
    const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
    await act(async () => fireEvent.press(await screen.findByText('Download')));
    // On mobile data the learner is told the size first.
    expect(alert.mock.calls[0]![1]).toBe('This download uses about a few MB of data. Wi-Fi is better if you can.');
    await act(async () => (alert.mock.calls[0]![2] as { onPress?: () => void }[])[1]!.onPress!());
    await settle();
    expect(alert).toHaveBeenCalledWith('Saved on this phone. You can now train with no data.');
    expect(await screen.findByText('Ready to use offline')).toBeOnTheScreen();
    expect(screen.getByText(/3.1 MB on this phone/)).toBeOnTheScreen();
    const { File } = jest.requireMock<{ File: { downloadFileAsync: jest.Mock } }>('expo-file-system');
    // W2.4: the natural voices come with the pack, from the server's address.
    expect(File.downloadFileAsync.mock.calls.map((c) => c[0])).toEqual(['https://cdn.test/a1.webp', 'https://ubuntu.simuwork.test/embed/sim-3d.html',
      expect.stringMatching(/^https:\/\/.+\/storage\/speech\/en\/ab\/abc111\.mp3$/), expect.stringMatching(/\/storage\/speech\/en\/cd\/cde222\.mp3$/)]);

    // "Check for updates" sends the version and gets 304: nothing downloaded again.
    mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/pack?locale=en': () => [304, null] });
    await act(async () => fireEvent.press(screen.getByText('Check for updates')));
    await settle();

    // No connection: the app uses the pack.
    global.fetch = jest.fn(async () => { throw new TypeError('Network request failed'); }) as typeof fetch;
    expect(calls.length).toBeGreaterThan(0);
    await renderRouter('./app', { initialUrl: '/learn/e1/lesson/l1' });
    expect(await screen.findByText('Offline narration works.')).toBeOnTheScreen();
    // "Read to me" with no connection plays the voice saved on the phone.
    const { played } = jest.requireMock<{ played: string[] }>('expo-audio');
    played.length = 0;
    await act(async () => fireEvent.press(screen.getByLabelText('Read to me')));
    await waitFor(() => expect(played).toEqual([expect.stringMatching(/^file:.*clip-abc111\.mp3$/)]));
    await renderRouter('./app', { initialUrl: '/learn/e1/simulator/s1' });
    await act(async () => fireEvent.press(await screen.findByText('Start: Practice')));
    await act(async () => { const go = screen.queryByText('Start the job'); if (go) fireEvent.press(go); }); // SL-1: the job story card
    expect(await screen.findByTestId('webview')).toBeOnTheScreen();
    expect(screen.getByText('3D view')).toBeOnTheScreen();
  });
  it('J2: practice tests work offline from the pack, are marked on the phone and sent once online', async () => {
    await seed({ signedIn: true });
    const q = { key: 'l1:b9', prompt: 'What do you do first?', options: ['Open the case', 'Switch off and unplug'], answer: 1, explain: 'Power first.', hint: null, lesson: 'Working safely' };
    const withPractice = { ...pack, version: 'v2', practice: { units: { 1: { title: 'US 14913: Safety', credits: 5, lessons: ['l1'], simulators: ['s1'], questions: [q, { ...q, key: 'l1:b8' }, { ...q, key: 'l1:b7' }] } }, recaps: {} } };
    mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/activities': { data: { progress: 0, activities: [] } }, '/learn/enrolments/e1/pack?locale=en': { data: withPractice } });
    await renderRouter('./app', { initialUrl: '/learn/e1' });
    const { Alert } = jest.requireActual<typeof import('react-native')>('react-native');
    const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
    await act(async () => fireEvent.press(await screen.findByText('Download')));
    await act(async () => (alert.mock.calls[0]![2] as { onPress?: () => void }[])[1]!.onPress!());
    await settle();

    // No connection: the path and its practice test come from the pack.
    global.fetch = jest.fn(async () => { throw new TypeError('Network request failed'); }) as typeof fetch;
    await renderRouter('./app', { initialUrl: '/learn/e1' });
    expect(await screen.findByText('US 14913: Safety')).toBeOnTheScreen();
    await renderRouter('./app', { initialUrl: '/learn/e1/practice/practice/1' });
    expect(await screen.findByText("You're offline: this test is marked on your phone.")).toBeOnTheScreen();
    for (let i = 0; i < 3; i++) {
      await act(async () => fireEvent.press((await screen.findAllByText('Switch off and unplug'))[0]!));
      await act(async () => fireEvent.press(screen.getByRole('button', { name: i < 2 ? 'Next question' : 'See my score' })));
    }
    expect(await screen.findByText('100%')).toBeOnTheScreen();
    expect(screen.getByText("Saved on this phone. It will be sent when you're online.")).toBeOnTheScreen();
    const queued = JSON.parse((await AsyncStorage.getItem('sw.practice.queue'))!) as { n: number; answers: unknown[]; done_at: string }[];
    expect(queued).toHaveLength(1);
    expect(queued[0]!.answers).toHaveLength(3);

    // Back online: sent with when it was taken, then the queue is empty.
    const calls = mockApi({ '/learn/enrolments/e1/practice/practice/1': { data: { score: 100 } } });
    const { syncPractice } = jest.requireActual<typeof import('../src/lib/practiceQueue')>('../src/lib/practiceQueue');
    expect(await syncPractice()).toBe(1);
    expect(JSON.parse(String(calls[0]!.init.body))).toMatchObject({ done_at: queued[0]!.done_at });
    expect(JSON.parse((await AsyncStorage.getItem('sw.practice.queue'))!)).toEqual([]);
  });
});

describe('courses (W4)', () => {
  it('shows the narrator, the explainer, cards and "You learned" in a lesson', async () => {
    await seed({ signedIn: true });
    const blocks = [
      { id: 'avataraa', type: 'avatar', script: 'Hi, I am Sipho.', presenter: 'sipho', video_asset_id: null, low_asset_id: null },
      { id: 'explaina', type: 'explainer', icons: ['plug', 'clock'], captions: ['Unplug the PC first.', 'Wait ten seconds.'], highlights: ['Unplug', ''] },
      { id: 'keyptsaa', type: 'keypoints', items: ['Unplug before you open a PC'] },
      { id: 'cardsaaa', type: 'cards', fronts: ['ESD'], backs: ['Electrostatic discharge'] },
    ];
    mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/lessons/l1?locale=en': { data: { id: 'l1', code: 'L1', title: 'Safety', minutes: 5, content_version: 1, locale: 'en', blocks, assets: {}, scenarios: {}, audio: {} } } });
    await renderRouter('./app', { initialUrl: '/learn/e1/lesson/l1' });
    expect(await screen.findByText('Sipho says')).toBeOnTheScreen();
    expect(await turnTo(() => screen.queryByLabelText('Scene 1 of 2'))).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByLabelText('Next scene')));
    expect(screen.getByLabelText('Scene 2 of 2')).toBeOnTheScreen();
    const card = await turnTo(() => screen.queryByLabelText('Question: ESD. Tap to flip'));
    await act(async () => fireEvent.press(card));
    expect(screen.getByLabelText('Answer: Electrostatic discharge')).toBeOnTheScreen();
    expect(screen.getByText('You learned')).toBeOnTheScreen();
  });

  it('runs the Daily review and keeps reviews on the phone without a signal', async () => {
    await seed({ signedIn: true });
    await AsyncStorage.removeItem('sw.cards');
    const card = { card: 'a1:checkaaa:0', front: 'What do you do first?', back: 'Unplug it', lesson: 'Safety', lesson_id: 'a1', outcome: null, from: 'check', box: 1 };
    mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/cards?locale=en': { data: { due: [card], new: [], stats: { total: 3, learned: 0, due_today: 1, reviewed_today: 0, xp_today: 0 } } },
      '/learn/enrolments/e1/cards/reviews': (() => [0, null]) as never });
    await renderRouter('./app', { initialUrl: '/learn/e1/cards' });
    await act(async () => fireEvent.press(await screen.findByLabelText('Question: What do you do first?. Tap to flip')));
    await act(async () => fireEvent.press(screen.getByText('Got it')));
    expect(await screen.findByText('Review done!')).toBeOnTheScreen();
    const saved = JSON.parse((await AsyncStorage.getItem('sw.cards'))!) as { grade: string; card: string }[];
    expect(saved[0]).toMatchObject({ grade: 'good', card: 'a1:checkaaa:0' });
  });
});

describe('class mode', () => {
  it('the learner joins the class from home and moves are sent live, tagged with the class', async () => {
    await seed({ signedIn: true });
    const scenario = { id: 's1', code: 'TS-S01', title: 'A PC won’t boot', summary: null, minutes: 12, content_version: 1, locale: 'en', lessons: {}, results: { practice: null, job: null },
      content: { scene: 'pc-bench', pass_mark: 70, job: null, variants: [], steps: [
        { id: 'unplug', type: 'tap', target: 'wall-switch', prompt: 'Make it safe.', hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] },
        { id: 'strap', type: 'tap', target: 'strap', prompt: 'Strap on.', hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] },
      ] } };
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/home': { data: { ...home, enrolments: [{ ...home.enrolments[0], next: null, class: { id: 'cs1', cohort_id: 'c1', activity_id: 's1', title: 'A PC won’t boot', code: 'TS-S01', mode: 'practice', started_at: '', live: true } }] } },
      '/learn/enrolments/e1/scenarios/s1?locale=en': { data: scenario },
      '/learn/attempts/sync': ((b: { attempts: { client_id: string }[] }) => [200, { data: { accepted: b.attempts.map((a) => a.client_id), rejected: [], progress: {} } }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/home' });
    await act(async () => fireEvent.press(await screen.findByText('Your class is doing this now')));
    await act(async () => fireEvent.press(await screen.findByText('Join')));
    await act(async () => fireEvent.press(await screen.findByText('Start the job')));
    await act(async () => fireEvent.press(await screen.findByText('Wall socket switch')));
    await settle();
    const sync = calls.find((c) => c.path === '/learn/attempts/sync');
    expect(JSON.parse(String(sync!.init.body)).attempts[0]).toMatchObject({ mode: 'practice', result: { class_session: 'cs1' } });
  });
});

describe('knowledge tests', () => {
  it('takes a test on the phone, keeps answers on the phone and hands in', async () => {
    await seed({ signedIn: true });
    const paper = { id: 's1', task: { id: 't1', code: 'TS-A01', title: 'Knowledge test', pass_mark: 70 }, attempt: 1, locale: 'en', status: 'open', started_at: '', deadline_at: '', seconds_left: 1200, answers: {},
      questions: [{ id: 'q1', type: 'single', prompt: 'What do you do first?', marks: 1, options: ['Call the user', 'Switch off and unplug'] }] };
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/tests/t1/start': { data: paper },
      '/learn/sittings/s1': ((b: { submit?: boolean }) => [200, { data: b.submit ? { id: 's1', status: 'marked', attempt: 1, score: 100, result: 'competent', late: false, submitted_at: '', revise: [] } : paper }]) as never,
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/test/t1' });
    await act(async () => fireEvent.press(await screen.findByText('Start the test')));
    await act(async () => fireEvent.press(await screen.findByLabelText('Switch off and unplug')));
    expect(JSON.parse((await AsyncStorage.getItem('sw.test.s1'))!)).toEqual({ q1: 1 });
    const { Alert } = jest.requireActual<typeof import('react-native')>('react-native');
    const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
    alert.mockClear(); // an earlier test may have spied on Alert already
    await act(async () => fireEvent.press(screen.getByText('Hand in')));
    await act(async () => (alert.mock.calls[0]![2] as { onPress?: () => void }[])[1]!.onPress!());
    await settle();
    expect(await screen.findByText('Competent. Well done!')).toBeOnTheScreen();
    const put = calls.filter((c) => c.path === '/learn/sittings/s1').pop()!;
    expect(JSON.parse(String(put.init.body))).toEqual({ answers: { q1: 1 }, submit: true });
  });

  it('a camera-checked test waits for my agreement and sends it with the start', async () => {
    await seed({ signedIn: true });
    const paper = { id: 's2', task: { id: 't1', code: 'TS-A01', title: 'Knowledge test', pass_mark: 70 }, attempt: 1, locale: 'en', status: 'open', started_at: '', deadline_at: '', seconds_left: 1200, answers: {}, camera: true, photos_max: 6,
      questions: [{ id: 'q1', type: 'single', prompt: 'What do you do first?', marks: 1, options: ['Call the user', 'Switch off and unplug'] }] };
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/assessments': { data: [{ id: 't1', code: 'TS-A01', title: 'Knowledge test', component: 'knowledge', kind: 'test', outcomes: [], minutes: 20, questions: 1, pass_mark: 70, attempts_allowed: 2, attempts_used: 0, open_sitting: null, waiting_for_marking: false, result: null, best_score: null, camera: true }] },
      '/learn/enrolments/e1/tests/t1/start': { data: paper },
    });
    await renderRouter('./app', { initialUrl: '/learn/e1/test/t1' });
    expect(await screen.findByText('This test uses a camera check')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Start the test')));
    expect(calls.some((c) => c.path.endsWith('/start'))).toBe(false); // not until I agree
    await act(async () => fireEvent.press(screen.getByLabelText('I agree to the camera check for this test.')));
    await act(async () => fireEvent.press(screen.getByText('Start the test')));
    await settle();
    const start = calls.find((c) => c.path.endsWith('/start'))!;
    expect(JSON.parse(String(start.init.body))).toMatchObject({ camera_consent: true });
  });

  it('shows the assessor’s feedback with links, and reads questions aloud for a learner who needs it', async () => {
    await seed({ signedIn: true });
    const Speech = jest.requireMock<{ speak: jest.Mock }>('expo-speech');
    Speech.speak.mockClear();
    const item = { id: 't9', code: 'TS-P01', title: 'Fix the slow PC', component: 'practical', kind: 'simulator', outcomes: [], minutes: null, questions: null, pass_mark: null, attempts_allowed: 3, attempts_used: 1,
      open_sitting: null, waiting_for_marking: false, result: 'not_yet', best_score: null, simulator_id: 'a2',
      feedback: { text: 'Switch off at the wall first.', at: '', links: [{ type: 'step', ref: 'unplug', label: 'Make it safe.', activity_id: 'a2' }] } };
    const paper = { id: 's3', task: { id: 't1', code: 'TS-A01', title: 'Knowledge test', pass_mark: 70 }, attempt: 1, locale: 'zu', status: 'open', started_at: '', deadline_at: '', seconds_left: 1800, answers: {}, read_aloud: true, extra_time: 50,
      questions: [{ id: 'q1', type: 'single', prompt: 'What do you do first?', marks: 1, options: ['Call the user', 'Switch off'] }],
      audio: { q1: { prompt: '/storage/speech/zu/ab/q1.mp3', options: [null, null] } } };
    mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/assessments': { data: [item] }, '/learn/enrolments/e1/tests/t1/start': { data: paper } });
    await renderRouter('./app', { initialUrl: '/learn/e1/assessments' });
    expect(await screen.findByText('Switch off at the wall first.')).toBeOnTheScreen();
    expect(screen.getByText('Practise this step: Make it safe.')).toBeOnTheScreen();
    expect(screen.getByText('2 more opportunities on this task.')).toBeOnTheScreen();

    await renderRouter('./app', { initialUrl: '/learn/e1/test/t1' });
    await act(async () => fireEvent.press(await screen.findByText('Start the test')));
    expect(await screen.findByText('You have 50% extra time on this test.')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByLabelText('Read question 1 aloud')));
    // W2.4: the question in the natural isiZulu voice, then each choice (no clip yet) in the phone's voice.
    const { played } = jest.requireMock<{ played: string[] }>('expo-audio');
    await waitFor(() => expect(played.some((u) => u.endsWith('/storage/speech/zu/ab/q1.mp3'))).toBe(true));
    await waitFor(() => expect(Speech.speak).toHaveBeenCalledWith('1. Call the user', expect.objectContaining({ language: 'zu-ZA' })));
  });

  it('checks in a workplace day on the phone and keeps it when there is no signal', async () => {
    await seed({ signedIn: true });
    await AsyncStorage.removeItem('sw.logbook.e1');
    const view = { workplace: { id: 'w1', employer: 'Khanya IT Repairs', site: null, mentor_name: 'Thabo Mokoena', confirm_by: 'link', starts_on: '2027-03-01', ends_on: null },
      outcomes: [{ code: 'TS-1.1', statement: 'Set up a workstation safely' }], summary: { days: 0, confirmed_days: 0, hours: 0, confirmed_hours: 0, min_days: 20, outcomes: {} }, entries: [], late_days: 14 };
    const calls = mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/logbook': ((b: unknown) => (b === undefined ? [200, { data: view }] : [0, null])) as never });
    await renderRouter('./app', { initialUrl: '/learn/e1/logbook' });
    expect(await screen.findByText('Khanya IT Repairs')).toBeOnTheScreen();
    expect(screen.getByText('0/20')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByLabelText('Set up a workstation safely')));
    await act(async () => fireEvent.press(screen.getByText('Send check-in')));
    await settle();
    const saved = JSON.parse((await AsyncStorage.getItem('sw.logbook.e1'))!) as { outcomes: string[]; hours: number }[];
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({ outcomes: ['TS-1.1'], hours: 8 });
    expect(calls.some((c) => c.path === '/learn/enrolments/e1/logbook' && c.init.method === 'POST')).toBe(true);
  });

  it('checks in to class with the code and location, and shows the rate and streak', async () => {
    await seed({ signedIn: true });
    await AsyncStorage.removeItem('sw.attendance');
    const mine = { rate: 75, sessions: [{ id: 's2', title: null, starts_at: '2027-03-09T07:00:00Z', open: false, status: 'present' }, { id: 's1', title: null, starts_at: '2027-03-08T07:00:00Z', open: false, status: 'absent' }] };
    const calls = mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/attendance': { data: mine }, '/learn/attendance/check-in': { data: { status: 'present', flags: [] } } });
    await renderRouter('./app', { initialUrl: '/learn/e1/attendance' });
    expect(await screen.findByText('75%')).toBeOnTheScreen();
    expect(screen.getByText(/Below 80%/)).toBeOnTheScreen();
    await act(async () => fireEvent.changeText(screen.getByLabelText('Code'), '482 913'));
    await act(async () => fireEvent.press(screen.getByText('Check in')));
    expect(await screen.findByText("You're in!")).toBeOnTheScreen();
    const post = calls.find((c) => c.path === '/learn/attendance/check-in')!;
    const form = post.init.body as FormData;
    expect(form.get('code')).toBe('482913');
    expect(form.get('latitude')).toBe('-26.2485');
    expect(form.get('enrolment_id')).toBe('e1');
  });

  it('keeps a class check-in on the phone when there is no signal', async () => {
    await seed({ signedIn: true });
    await AsyncStorage.removeItem('sw.attendance');
    mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/attendance': { data: { rate: null, sessions: [] } }, '/learn/attendance/check-in': (() => [0, null]) as never });
    await renderRouter('./app', { initialUrl: '/learn/e1/attendance' });
    await act(async () => fireEvent.changeText(await screen.findByLabelText('Code'), '111222'));
    await act(async () => fireEvent.press(screen.getByText('Check in')));
    expect(await screen.findByText('Saved — it sends when you are online')).toBeOnTheScreen();
    const saved = JSON.parse((await AsyncStorage.getItem('sw.attendance'))!) as { offline: boolean; code: string }[];
    expect(saved[0]).toMatchObject({ offline: true, code: '111222' });
  });

  it('appeals a not-yet-competent result from the phone', async () => {
    await seed({ signedIn: true });
    const item = { id: 't9', code: 'TS-P01', title: 'Fix the slow PC', component: 'practical', kind: 'simulator', outcomes: [], minutes: null, questions: null, pass_mark: null, attempts_allowed: 3, attempts_used: 1,
      open_sitting: null, waiting_for_marking: false, result: 'not_yet', best_score: null, feedback: null, appeal: { subject_type: 'decision', subject_id: 'd1', status: null, note: null, can: true } };
    const calls = mockApi({ '/session': { data: session() }, '/learn/enrolments/e1/assessments': { data: [item] }, '/learn/appeals': { data: { id: 'm1', status: 'open' } } });
    await renderRouter('./app', { initialUrl: '/learn/e1/assessments' });
    await act(async () => fireEvent.press(await screen.findByText('Appeal this result')));
    await act(async () => fireEvent.changeText(screen.getByLabelText('Why do you think the result is not right?'), 'I switched off at the wall first.'));
    await act(async () => fireEvent.press(screen.getByText('Send appeal')));
    await settle();
    const post = calls.find((c) => c.path === '/learn/appeals')!;
    expect(JSON.parse(String(post.init.body))).toEqual({ subject_type: 'decision', subject_id: 'd1', text: 'I switched off at the wall first.' });
  });
});

describe('J1 learning path', () => {
  const a = (id: string, kind: 'lesson' | 'scenario', title: string, status: string) => ({ id, kind, code: id, title, summary: null, minutes: 5, required: true, content_version: 1, outcomes: [], status, best_score: null, attempts: 0 });
  const path = { progress: 40, credits: { earned: 0, total: 5 }, units_done: 0, units: 1, next: null, stops: [
    { type: 'unit', number: 1, title: 'US 14913: Safety', credits: 5, outcomes: 2, lessons: [a('a1', 'lesson', 'Working safely inside a PC', 'done')], simulators: [a('s1', 'scenario', 'A PC won’t boot', 'new')], check: { questions: 1, best: null, done: false }, minutes: 20, done: false, started: true, percent: 40 },
    { type: 'recap', number: 1, covers: [1], questions: 1, best: null, done: false },
  ] };

  it('shows units with credits and runs a practice test with instant feedback', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({
      '/session': { data: session() },
      '/learn/enrolments/e1/activities': { data: { progress: 40, activities: [] } },
      '/learn/enrolments/e1/path': { data: path },
      '/learn/enrolments/e1/practice/practice/1?locale=en': { data: { questions: [{ key: 'a1:b2', prompt: 'What do you do first?', options: ['Open the case', 'Switch off and unplug'], answer: 1, explain: 'Power first.', hint: null, lesson: 'Safety' }] } },
      '/learn/enrolments/e1/practice/practice/1': { data: { score: 100, passed: true, correct: 1, total: 1, results: [], unit_done: true } },
    });
    await renderRouter('./app', { initialUrl: '/learn/e1' });
    expect(await screen.findByText('US 14913: Safety')).toBeOnTheScreen();
    expect(screen.getByText('0 of 5 credits · 0 of 1 units done')).toBeOnTheScreen();
    expect(screen.getByText('Recap checkpoint 1')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByText('Practice test (1 questions)')));
    await act(async () => fireEvent.press(await screen.findByText('Switch off and unplug')));
    expect(screen.getByText('Correct!')).toBeOnTheScreen();
    await act(async () => fireEvent.press(screen.getByRole('button', { name: 'See my score' })));
    expect(await screen.findByText('100%')).toBeOnTheScreen();
    expect(JSON.parse(String(calls.find((c) => c.path === '/learn/enrolments/e1/practice/practice/1' && c.init.method === 'POST')!.init.body))).toEqual({ answers: [{ key: 'a1:b2', choice: 1 }] });
  });
});

describe('J3a Ask', () => {
  it('answers from the home screen and opens the linked screen in the app', async () => {
    await seed({ signedIn: true });
    const calls = mockApi({
      '/session': { data: session() }, '/learn/home': { data: home },
      '/assistant': { data: { enabled: true, available: true, left: 30, listen: [], speak: [] } },
      '/assistant/ask': { data: { answer: 'Start with unit 1.', links: [{ path: '/learn/enrolments/e1', label: 'My programme' }, { path: '/admin', label: 'Not in the app' }], left: 29 } },
    });
    await renderRouter('./app', { initialUrl: '/home' });
    await act(async () => fireEvent.press(await screen.findByRole('button', { name: 'Ask' })));
    await act(async () => fireEvent.press(screen.getByText('What should I do next?')));
    expect(await screen.findByText('Start with unit 1.')).toBeOnTheScreen();
    expect(screen.queryByText('Not in the app')).toBeNull();
    expect(JSON.parse(String(calls.find((c) => c.path === '/assistant/ask')!.init.body))).toMatchObject({ question: 'What should I do next?', locale: 'en' });
    expect(screen.getByText(/29 questions left today/)).toBeOnTheScreen();
  });
});
