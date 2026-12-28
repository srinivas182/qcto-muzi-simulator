import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { PracticalBoard } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

vi.mock('../lib/signingLocation', () => ({ signingLocation: async () => ({ latitude: -26.2485, longitude: 27.854, accuracy: 12, location: 'shared' }) }));
vi.mock('../lib/photo', () => ({ compressPhoto: async (f: Blob) => f, blobToDataUrl: async () => 'data:image/jpeg;base64,AAAA', dataUrlToBlob: async () => new Blob(['x'], { type: 'image/jpeg' }) }));

const S = '0f8fad5b-d9cb-469f-a165-70867728950e';
const facilitator = () => session({ permissions: ['attendance.mark', 'classes.view'], navigation: nav('admin') });
const board = (over: Partial<PracticalBoard> = {}): PracticalBoard => ({
  session: { id: S, class: 'TS March', title: 'Networking', starts_at: '2027-03-10T07:00:00Z', ends_at: '2027-03-10T10:00:00Z', place: 'centre', open: true },
  task_id: 't1',
  tasks: [{ id: 't1', code: 'PM-01-OBS', title: 'Set up a workstation', items: ['Connects the cables safely', 'Logs in and checks the network'] }],
  learners: [
    { enrolment_id: 'e1', name: 'Sipho Ndlovu', present: 'checked_in', records: [] },
    { enrolment_id: 'e2', name: 'Thandi Mokoena', present: 'by_hand', records: [{ id: 'r1', status: 'not_yet', note: 'Cables loose', try: 1, flags: ['marked_by_hand'], task_id: 't1', checklist: [true, false], photo_ids: [], by: 'Ms Naidoo', at: '2027-03-10T08:00:00Z', where: 'Recorded 10 Mar 2027 10:00 · Location -26.2485, 27.854 (±12 m) · IP 10.0.0.1', withdrawn_reason: null }] },
    { enrolment_id: 'e3', name: 'Lerato Khumalo', present: null, records: [] },
  ],
  photos: [],
  ...over,
});
const shot = () => fireEvent.change(screen.getByTestId('prc-camera'), { target: { files: [new File(['x'], 'w.jpg', { type: 'image/jpeg', lastModified: Date.parse('2027-03-10T08:10:00Z') })] } });

beforeEach(() => localStorage.clear());

describe('PE-1a practical work in the live class', () => {
  it('lists who is here, who is not, the task and the history with where and when', async () => {
    const put: unknown[] = [];
    mockApi({ [`/attendance-sessions/${S}/practical`]: { data: board() }, [`/attendance-sessions/${S}/practical/task`]: (i?: RequestInit) => { put.push(JSON.parse(String(i?.body))); return { data: board({ task_id: null }) }; } }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    expect(await screen.findByRole('heading', { name: 'Practical work in class' })).toBeInTheDocument();
    expect(screen.getByText('Not here today: Lerato Khumalo')).toBeInTheDocument();
    expect(screen.getByText('Present (marked by hand)')).toBeInTheDocument();
    expect(screen.getByText(/Location on \(±12 m\)/)).toBeInTheDocument();
    fireEvent.click(screen.getByText('Records (1)'));
    expect(screen.getByText('Cables loose')).toBeInTheDocument();
    expect(screen.getByText(/IP 10\.0\.0\.1/)).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText("Today's practical task"), { target: { value: '' } });
    await waitFor(() => expect(put).toEqual([{ task_id: null }]));
  });

  it('done needs a photo; one group photo is tagged to everyone picked, with the checklist and location', async () => {
    const sent: Record<string, unknown>[] = [];
    mockApi({
      [`/attendance-sessions/${S}/practical`]: { data: board() },
      [`/attendance-sessions/${S}/practical/photos`]: { data: { id: 'p1', flags: [], at: '', url: '/practical-photos/p1' } },
      [`/attendance-sessions/${S}/practical/records`]: (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: board() }; },
    }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    fireEvent.click(await screen.findByRole('button', { name: 'Mark all done (2)' }));
    expect(screen.getByRole('dialog', { name: 'Record for 2 learner(s)' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save for 2' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Take a photo of the work first.');
    shot();
    expect(await screen.findByAltText('Work photo')).toBeInTheDocument();
    expect(screen.getByText('One photo for the group: it is tagged to all 2 learners.')).toBeInTheDocument();
    fireEvent.click(screen.getByLabelText('Connects the cables safely'));
    fireEvent.click(screen.getByRole('button', { name: 'Save for 2' }));
    await waitFor(() => expect(sent).toHaveLength(1));
    expect(sent[0]).toMatchObject({ enrolment_ids: ['e1', 'e2'], status: 'done', photo_ids: ['p1'], checklist: [true, false], latitude: -26.2485, accuracy: 12, location: 'shared' });
  });

  it('not yet asks what still needs practice', async () => {
    mockApi({ [`/attendance-sessions/${S}/practical`]: { data: board() } }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    fireEvent.click(await screen.findByLabelText('Sipho Ndlovu'));
    fireEvent.click(screen.getByRole('radio', { name: 'Not yet' }));
    expect(screen.getByLabelText('What still needs practice?')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save for 1' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Say what still needs practice.');
  });

  it('with no signal the photo and the record wait on the phone', async () => {
    mockApi({
      [`/attendance-sessions/${S}/practical`]: { data: board() },
      [`/attendance-sessions/${S}/practical/photos`]: () => { throw new TypeError('Failed to fetch'); },
      [`/attendance-sessions/${S}/practical/records`]: () => { throw new TypeError('Failed to fetch'); },
    }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    fireEvent.click(await screen.findByLabelText('Sipho Ndlovu'));
    shot();
    expect(await screen.findByLabelText('On this phone, not sent yet')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save for 1' }));
    expect(await screen.findByText('1 saved on this phone, waiting for signal')).toBeInTheDocument(); // one learner's record (its photo is part of it)
    const q = JSON.parse(localStorage.getItem('sw.practical.outbox') ?? '[]') as { kind: string; body?: { photo_client_ids: string[] } }[];
    expect(q.map((x) => x.kind)).toEqual(['photo', 'record']);
    expect(q[1]!.body!.photo_client_ids).toHaveLength(1);
  });

  it('what waits is sent by itself once the network works (no Send now), and a busy server keeps it', async () => {
    localStorage.setItem('sw.practical.outbox', JSON.stringify([
      { kind: 'photo', session: S, client_id: 'ph1', image: 'data:image/jpeg;base64,/9j/', taken_at: '2027-03-10T07:30:00Z', place: {} },
      { kind: 'record', session: S, client_id: 'r1', body: { enrolment_ids: ['e1'], status: 'done', client_id: 'r1', photo_client_ids: ['ph1'] } },
      { kind: 'record', session: S, client_id: 'r2', body: { enrolment_ids: ['e2'], status: 'done', client_id: 'r2' } },
    ]));
    let busy = true;
    const sent: string[] = [];
    mockApi({
      [`/attendance-sessions/${S}/practical`]: { data: board() },
      [`/attendance-sessions/${S}/practical/photos`]: () => (busy ? new Response('{}', { status: 503 }) : (sent.push('photo'), { data: { id: 'p1', flags: [] } })),
      [`/attendance-sessions/${S}/practical/records`]: () => { sent.push('record'); return { data: board() }; },
    }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    expect(await screen.findByText('2 saved on this phone, waiting for signal')).toBeInTheDocument(); // two learners, not three files
    // The server was busy (503): nothing dropped.
    await waitFor(() => expect(JSON.parse(localStorage.getItem('sw.practical.outbox') ?? '[]')).toHaveLength(3));
    busy = false;
    window.dispatchEvent(new Event('online'));
    await waitFor(() => expect(sent).toEqual(['photo', 'record', 'record']));
    await waitFor(() => expect(screen.queryByText(/saved on this phone/)).toBeNull());
  });

  it('the register has a Practical work button', async () => {
    mockApi({ [`/attendance-sessions/${S}`]: { data: { id: S, cohort: { id: 'c1', name: 'TS March' }, title: null, place: 'centre', starts_at: '2027-03-10T07:00:00Z', ends_at: '2027-03-10T10:00:00Z', grace_minutes: 15, closed: true, counts: { present: 0, late: 0, absent: 0, waiting: 0, flagged: 0 }, rows: [] } } }, facilitator());
    renderAt(`/teach/attendance/${S}`);
    expect(await screen.findByRole('link', { name: 'Practical work' })).toHaveAttribute('href', `/teach/attendance/${S}/practical`);
  });
});

describe('PE-1b the learner sees and answers practical work', () => {
  const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
  const mine = [{
    id: 'r1', status: 'not_yet', note: 'Cables loose', try: 1, by: 'Ms Naidoo', at: '2027-03-10T08:00:00Z', task: { code: 'PM-01-OBS', title: 'Set up a workstation' },
    class: 'TS March', session_title: 'Networking', session_at: '2027-03-10T07:00:00Z', photo_ids: ['p1'], not_right: false,
    replies: [{ id: 'x1', author: 'staff', name: 'Ms Naidoo', body: 'Try again next week', not_right: false, photo: false, at: '2027-03-10T09:00:00Z' }],
  }];

  it('shows the record with note, photo and thread; "That\'s not right" needs words and sends the flag', async () => {
    const sent: FormData[] = [];
    mockApi({ '/learn/practical': { data: mine }, '/learn/practical-records/r1/replies': (i?: RequestInit) => { sent.push(i?.body as FormData); return { data: {} }; } }, learner());
    renderAt('/learn/practical');
    expect(await screen.findByRole('heading', { name: 'My practical work from class' })).toBeInTheDocument();
    expect(screen.getByText('PM-01-OBS · Set up a workstation')).toBeInTheDocument();
    expect(screen.getByText(/Cables loose/)).toBeInTheDocument();
    expect(screen.getByText('Try again next week')).toBeInTheDocument();
    expect(screen.getByAltText('Photo of the work')).toHaveAttribute('src', expect.stringContaining('/learn/practical-photos/p1'));
    fireEvent.click(screen.getByRole('button', { name: "That's not right" }));
    fireEvent.change(screen.getByLabelText('What is not right?'), { target: { value: 'no' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Say what is not right.');
    fireEvent.change(screen.getByLabelText('What is not right?'), { target: { value: 'I did it without help' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    await waitFor(() => expect(sent).toHaveLength(1));
    expect(sent[0]!.get('not_right')).toBe('1');
    expect(sent[0]!.get('body')).toBe('I did it without help');
    expect(sent[0]!.get('latitude')).toBe('-26.2485');
  });

  it('the Attendance page links to it', async () => {
    mockApi({ '/learn/home': { data: { learner: null, enrolments: [] } }, '/learn/attendance/phone': { data: { active: null, pending: null } } },
      session({ permissions: ['learning.use'], navigation: [...nav('learn', 'learn.courses', 'learn.attendance')] }));
    renderAt('/learn/attendance');
    expect(await screen.findByRole('link', { name: /My practical work from class/ })).toHaveAttribute('href', '/learn/practical');
  });

  it('staff see the learner\'s reply and answer it', async () => {
    const sent: Record<string, unknown>[] = [];
    const b = board();
    b.learners[1]!.records[0]!.replies = [{ id: 'x2', author: 'learner', name: 'Thandi Mokoena', body: 'I tightened them', not_right: true, photo: false, at: '2027-03-10T09:00:00Z' }];
    mockApi({ [`/attendance-sessions/${S}/practical`]: { data: b }, '/practical-records/r1/replies': (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: b }; } }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    fireEvent.click(await screen.findByText('Records (1)'));
    expect(screen.getByText('I tightened them')).toBeInTheDocument();
    expect(screen.getByText(/says this is not right/)).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Answer the learner'), { target: { value: 'Thanks, noted' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    await waitFor(() => expect(sent[0]).toMatchObject({ body: 'Thanks, noted', latitude: -26.2485 }));
  });
});

describe('PE-1b the assessor signs off a class', () => {
  const assessor = () => session({ permissions: ['assessments.review', 'assessments.signoff', 'classes.view'], navigation: nav('admin', 'assess') });
  const rec = (id: string, learner: string, over: Record<string, unknown> = {}) => ({
    id, enrolment_id: `e-${id}`, learner, status: 'done', try: 1, task: { id: 't1', code: 'PM-01-OBS', title: 'Set up a workstation', items: ['Cables', 'Network'] },
    checklist: [true, true], note: null, flags: [], photo_ids: ['p1'], by: 'Ms Naidoo', where: 'Recorded 10 Mar 2027 · IP 10.0.0.1', replies: 0, may_sign: true, ...over,
  });
  const groups = [{ session: { id: S, class: 'TS March', title: 'Networking', starts_at: '2027-03-10T07:00:00Z' }, records: [rec('r3', 'Lerato Khumalo', { flags: ['marked_by_hand'] }), rec('r1', 'Sipho Ndlovu'), rec('r2', 'Thandi Mokoena')] }];

  it('approve all unflagged picks the clean records; feedback, flagged check and declaration are needed', async () => {
    const sent: Record<string, unknown>[] = [];
    mockApi({ '/assess/practical': { data: groups }, '/assess/practical/decisions': (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: [], decided: ['d1', 'd2'] }; } }, assessor());
    renderAt('/assess/practical');
    expect(await screen.findByText('Present by hand')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Approve all unflagged (2)' }));
    expect(screen.getByRole('dialog', { name: 'Sign off 2 learner(s)' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Sign off 2' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Say what the learner did well');
    fireEvent.change(screen.getByLabelText('What did the learner do well? (for the file)'), { target: { value: 'Set up safely and checked the network.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign off 2' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Tick the declaration to sign off.');
    fireEvent.click(screen.getByLabelText(/I declare that I reviewed/));
    fireEvent.click(screen.getByRole('button', { name: 'Sign off 2' }));
    await waitFor(() => expect(sent[0]).toMatchObject({ record_ids: ['r1', 'r2'], result: 'competent', declaration: true, flags_checked: false }));
  });

  it('a flagged record needs the "I checked" tick', async () => {
    mockApi({ '/assess/practical': { data: groups } }, assessor());
    renderAt('/assess/practical');
    fireEvent.click(await screen.findByLabelText('Lerato Khumalo'));
    fireEvent.change(screen.getByLabelText('What did the learner do well? (for the file)'), { target: { value: 'Set up safely and checked the network.' } });
    fireEvent.click(screen.getByLabelText(/I declare that I reviewed/));
    fireEvent.click(screen.getByRole('button', { name: 'Sign off 1' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Some records are flagged');
  });

  it('the queue shows how many wait; the academy chooses who signs off', async () => {
    mockApi({ '/assess/practical': { data: groups }, '/assess/queue': { data: { mark: [], runs: [], observe: [], done: [] } }, '/cohorts': { data: [] } }, assessor());
    renderAt('/assess');
    expect(await screen.findByRole('link', { name: /3 practical record\(s\) from class waiting/ })).toHaveAttribute('href', '/assess/practical');
  });
});

describe('PE-1b practice after class and patterns', () => {
  it('sends the matching simulator to those not there yet or to the class', async () => {
    const sent: Record<string, unknown>[] = [];
    const b = board({ practice: [{ id: 'a1', code: 'SIM-WS', title: 'Workstation simulator', sent: 0 }], not_there_yet: 1 });
    mockApi({ [`/attendance-sessions/${S}/practical`]: { data: b }, [`/attendance-sessions/${S}/practical/practice`]: (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: b, sent: 1 }; } }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    fireEvent.click(await screen.findByRole('button', { name: 'Send to those who need more practice (1)' }));
    await waitFor(() => expect(sent[0]).toEqual({ activity_id: 'a1', to: 'not_yet' }));
    expect(await screen.findByText('Sent to 1 learner(s)')).toBeInTheDocument();
  });

  it('the learner sees the practice with a link to the simulator', async () => {
    mockApi({ '/learn/practical': { data: [], practice: [{ id: 'p1', enrolment_id: 'e1', activity_id: 'a1', title: 'Workstation simulator', by: 'Ms Naidoo', at: '2027-03-10T10:00:00Z' }] } },
      session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/practical');
    expect(await screen.findByText('Practice from your facilitator')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Practise now' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/a1');
  });

  it('a manager sees flag counts per facilitator on the attendance page', async () => {
    mockApi({
      '/attendance/today': { data: { sessions: [], cohorts: [] } },
      '/practical/patterns': { data: { days: 30, staff: [{ name: 'Ms Naidoo', records: 8, flagged: 4, flags: { outside_centre: 3, marked_by_hand: 1 } }] } },
    }, session({ permissions: ['attendance.mark', 'staff.manage', 'classes.view'], navigation: nav('admin', 'teach.attendance') }));
    renderAt('/teach/attendance');
    expect(await screen.findByText('Practical work checks (last 30 days)')).toBeInTheDocument();
    expect(screen.getByText('4 (50%)')).toBeInTheDocument();
  });
});

describe('PE-2b the academy adds its own checklist items', () => {
  it('shows the curriculum checklist, adds an academy item and ticks it after the curriculum items', async () => {
    const added: Record<string, unknown>[] = [];
    const sent: Record<string, unknown>[] = [];
    const withItem = board({ tasks: [{ id: 't1', code: 'PM-01-OBS', title: 'Set up a workstation', items: ['Connects the cables safely', 'Logs in and checks the network'], academy: [{ id: 'x1', item: 'Labels both cable ends', by: 'Ms Naidoo', mine: true }] }] });
    mockApi({
      [`/attendance-sessions/${S}/practical`]: { data: board() },
      [`/attendance-sessions/${S}/practical/items`]: (i?: RequestInit) => { added.push(JSON.parse(String(i?.body))); return { data: withItem }; },
      [`/attendance-sessions/${S}/practical/photos`]: { data: { id: 'p1', flags: [], at: '', url: '' } },
      [`/attendance-sessions/${S}/practical/records`]: (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: withItem }; },
    }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    fireEvent.click(await screen.findByText('Checklist (2 items)'));
    fireEvent.change(screen.getByLabelText('Add an item'), { target: { value: 'Labels both cable ends' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add an item' }));
    await waitFor(() => expect(added[0]).toEqual({ item: 'Labels both cable ends' }));
    expect(await screen.findByText('Checklist (3 items)')).toBeInTheDocument();
    expect(screen.getByText('added by Ms Naidoo')).toBeInTheDocument();
    fireEvent.click(screen.getByLabelText('Sipho Ndlovu'));
    expect(screen.getByText('Academy')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('checkbox', { name: 'Connects the cables safely' }));
    fireEvent.click(screen.getByRole('checkbox', { name: /Labels both cable ends/ }));
    shot();
    await screen.findByAltText('Work photo');
    fireEvent.click(screen.getByRole('button', { name: 'Save for 1' }));
    await waitFor(() => expect(sent[0]).toMatchObject({ checklist: [true, false, true] }));
  });
});

describe('PE-2c a practical task of the academy\'s own', () => {
  it('a class with no tasks can add one under a module; it becomes today\'s task and its maker can change or retire it', async () => {
    const sent: unknown[] = [];
    const own = { id: 'a1', code: 'AC-1234-01', title: 'Crimp a network cable', items: ['Strips the jacket', 'Crimps the plug'], own: true, module: 'Network and connectivity support', centre: 'Soweto', editable: true, used: false };
    mockApi({
      [`/attendance-sessions/${S}/practical`]: { data: board({ tasks: [], task_id: null, modules: ['Hardware support', 'Network and connectivity support'] }) },
      [`/attendance-sessions/${S}/practical/tasks`]: (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: board({ tasks: [own], task_id: 'a1', modules: ['Hardware support', 'Network and connectivity support'] }) }; },
    }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    expect(await screen.findByText(/No practical tasks for this programme yet/)).toBeInTheDocument();
    fireEvent.click(screen.getByText("+ Add a practical task of your academy's own"));
    fireEvent.change(screen.getByLabelText('Task name'), { target: { value: 'Crimp a network cable' } });
    fireEvent.change(screen.getByLabelText('Module or duty area it belongs to'), { target: { value: 'Network and connectivity support' } });
    fireEvent.change(screen.getByLabelText('Checklist items (one per line)'), { target: { value: 'Strips the jacket\n\nCrimps the plug' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add and use today' }));
    await waitFor(() => expect(sent).toEqual([{ title: 'Crimp a network cable', module: 'Network and connectivity support', items: ['Strips the jacket', 'Crimps the plug'] }]));
    expect(await screen.findByText("Your academy's own task · Network and connectivity support · from Soweto")).toBeInTheDocument();
    expect(screen.getByText('Change this task')).toBeInTheDocument();
    expect(screen.getByText('Retire it')).toBeInTheDocument();
  });
});

describe('HELP-1 "I need help"', () => {
  it('the facilitator sees who needs help first, with the note, and taps Helped', async () => {
    const done: string[] = [];
    const b = board({ learners: [
      { enrolment_id: 'e1', name: 'Sipho Ndlovu', present: 'checked_in', records: [] },
      { enrolment_id: 'e2', name: 'Thandi Mokoena', present: 'by_hand', records: [], mark_id: 'm2', help: { at: new Date(Date.now() - 3 * 60000).toISOString(), note: 'The cable will not click' } },
    ] });
    mockApi({ [`/attendance-sessions/${S}/practical`]: { data: b }, [`/attendance-sessions/${S}/help/m2/done`]: () => { done.push('m2'); return { data: {} }; } }, facilitator());
    renderAt(`/teach/attendance/${S}/practical`);
    expect((await screen.findAllByText(/Needs help · 3 min ago · The cable will not click/)).length).toBe(2); // HELP-2: in the bar and next to the name
    expect(screen.getAllByRole('checkbox').map((c) => c.getAttribute('aria-label'))[0]).toBe('Thandi Mokoena'); // who needs help comes first
    expect(screen.getByText('1 learner(s) need help')).toBeInTheDocument(); // HELP-2: the bar at the top
    fireEvent.click(screen.getAllByRole('button', { name: 'Helped' })[0]!);
    await waitFor(() => expect(done).toEqual(['m2']));
  });
});
