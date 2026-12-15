import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { StudioActivityDetail } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const hq = (permissions: string[]) => session({ area: 'platform', tenant: null, permissions, navigation: nav('hq', 'hq.programmes') });
const lesson = (over: Partial<StudioActivityDetail> = {}): StudioActivityDetail => ({
  id: 'a1', kind: 'lesson', code: 'TS-L01', title: 'Working safely inside a PC', summary: null, minutes: 4, weight: 1, required: true, status: 'draft', content_version: 1,
  has_draft: true, blocks: 1, outcomes: ['TS-2.2'], review: {}, published_at: null,
  draft: { blocks: [{ id: 'b1', type: 'check', prompt: 'What do you do first?', options: ['Open the case', 'Switch off and unplug'], answer: 1, explain: 'Power can hurt you.', outcome: 'TS-2.2' }], i18n: {}, review: {} },
  problems: [], outcome_details: [{ code: 'TS-2.2', statement: 'Diagnose faults in memory.' }], scenarios: [{ code: 'TS-S01', title: 'A PC won’t boot' }], assets: {}, ai_ready: true,
  ...over,
});
const sent = (calls: ReturnType<typeof mockApi>, end: string, method: string) => {
  const c = calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === method);
  return c ? JSON.parse(String((c[1] as RequestInit).body ?? 'null')) : undefined;
};

describe('Course Studio', () => {
  it('V-1: the classroom video shows length, HeyGen cost and balance before it starts, and refuses when the balance is too low', async () => {
    const block = { id: 'cv000001', type: 'classroom' as const, presenter: 'sipho' as const, video_asset_id: null, seconds: null, scenes: [
      { kind: 'presenter' as const, layout: 'title' as const, title: 'Working safely inside a PC', points: [], details: [], say: 'Sawubona, I am Sipho.' },
      { kind: 'slide' as const, layout: 'steps' as const, title: 'The safe sequence', points: ['Shut down', 'Unplug'], details: ['', ''], say: 'First, shut down.' },
    ] };
    let enough = false;
    const calls = mockApi({
      '/platform/activities/a1': { data: lesson({ draft: { blocks: [block], i18n: {}, review: {} } }) },
      '/platform/activities/a1/classroom-video': (init?: RequestInit) => init?.method === 'POST' ? { data: { queued: true } } : { data: {
        seconds: 600, presenter_seconds: 120, slide_seconds: 480, cost: 27.98, configured: true, enough,
        balance: { amount: enough ? 100 : 5, currency: 'usd' }, message: enough ? null : 'Your HeyGen balance is not sufficient: $5.00 available, about $30.78 needed. Top up in HeyGen, then try again.' } },
    }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    // V-1b: the steps at the top say where you are and what to press next.
    expect(await screen.findByText('Script written: 2 scenes, about 1 min')).toBeInTheDocument();
    expect(screen.getByText('Check the scenes, then make the video')).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: 'Make video' })[0]!);
    expect(await screen.findByText('About 10 min')).toBeInTheDocument();
    expect(screen.getByText('2 min presenter, 8 min slides')).toBeInTheDocument();
    expect(screen.getByText('$27.98')).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('Your HeyGen balance is not sufficient');
    expect(screen.getByRole('button', { name: 'Confirm and make video' })).toBeDisabled();
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

    enough = true;
    fireEvent.click(screen.getAllByRole('button', { name: 'Make video' })[1]!);
    expect(await screen.findByText('HeyGen balance: $100.00')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Confirm and make video' }));
    await waitFor(() => expect(sent(calls, '/classroom-video', 'POST')).toEqual({ block_id: 'cv000001' }));
  });

  it('SS-2: the lesson shows where the provider\'s material teaches it', async () => {
    mockApi({ '/platform/activities/a1': { data: lesson() }, '/platform/activities/a1/material': { data: [{ filename: 'SS_LG Module 5.pdf', kind: 'learner_guide', module: 'M05', text: 'A network designer first meets the users.' }] } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    fireEvent.click(await screen.findByText("From the provider's material", {}, { timeout: 4000 }));
    expect(await screen.findByText('SS_LG Module 5.pdf')).toBeInTheDocument();
    expect(screen.getByText('A network designer first meets the users.')).toBeInTheDocument();
  });
  it('edits blocks with a live phone preview and saves the draft', async () => {
    const calls = mockApi({ '/platform/activities/a1': { data: lesson() } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    const preview = await screen.findByText('Learner’s phone');
    const phone = preview.nextElementSibling as HTMLElement;
    expect(within(phone).getByText('What do you do first?')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Question'), { target: { value: 'What must you do first?' } });
    expect(within(phone).getByText('What must you do first?')).toBeInTheDocument();
    fireEvent.click(within(phone).getByRole('button', { name: /Switch off and unplug/ }));
    expect(within(phone).getByRole('status')).toHaveTextContent('Right! Power can hurt you.');

    fireEvent.click(screen.getByRole('button', { name: 'Add a block' }));
    fireEvent.click(screen.getByRole('button', { name: 'Key points' }));
    fireEvent.change(screen.getByLabelText('Point 1'), { target: { value: 'Wear an antistatic strap' } });
    fireEvent.click(screen.getAllByRole('button', { name: 'Save changes' })[0]!);
    await waitFor(() => expect(sent(calls, '/platform/activities/a1', 'PATCH')).toBeDefined());
    const body = sent(calls, '/platform/activities/a1', 'PATCH');
    expect(body.blocks).toHaveLength(2);
    expect(body.blocks[0]).toMatchObject({ prompt: 'What must you do first?', answer: 1 });
    expect(body.blocks[1]).toMatchObject({ type: 'keypoints', items: ['Wear an antistatic strap'] });
  });

  it('13 Dec: a presenter video shows that it is being made, and Make is hidden until it is ready or failed', async () => {
    const block = { id: 'av1', type: 'avatar' as const, script: 'Hi, I am Thandi.', presenter: 'thandi' as const, video_asset_id: null, low_asset_id: null };
    mockApi({ '/platform/activities/a1': { data: lesson({ draft: { blocks: [block], i18n: {}, review: {} }, videos: { av1: { status: 'making', at: new Date().toISOString() } } }) } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    expect(await screen.findByText(/Being made by the video service/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Make presenter video' })).not.toBeInTheDocument();
  });

  it('13 Dec: a failed presenter video says why, and can be made again', async () => {
    const block = { id: 'av1', type: 'avatar' as const, script: 'Hi, I am Thandi.', presenter: 'thandi' as const, video_asset_id: null, low_asset_id: null };
    mockApi({ '/platform/activities/a1': { data: lesson({ draft: { blocks: [block], i18n: {}, review: {} }, videos: { av1: { status: 'failed', at: new Date().toISOString(), error: 'Insufficient credits' } } }) } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    expect(await screen.findByText('The video could not be made: Insufficient credits')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Make presenter video' })).toBeInTheDocument();
  });

  it('13 Dec: a presenter intro goes to the top, AI writes its words, and Make video saves first', async () => {
    const calls = mockApi({
      '/platform/activities/a1': { data: lesson() },
      '/platform/activities/a1/avatar-script': { data: { script: 'Hi, I am Thandi. Today you open a PC safely.' } },
      '/platform/activities/a1/avatar': { data: { queued: true } },
    }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    fireEvent.click(await screen.findByRole('button', { name: 'Add a block' }));
    fireEvent.click(screen.getByRole('button', { name: 'Presenter intro' }));
    expect(screen.getAllByText(/^\d\. /)[0]).toHaveTextContent('1. Presenter intro');
    expect(screen.getByRole('status')).toHaveTextContent('You have unsaved changes.');
    expect(screen.getByRole('button', { name: 'Make presenter video' })).toBeDisabled();

    fireEvent.click(screen.getByRole('button', { name: 'Write with AI' }));
    expect(await screen.findByDisplayValue('Hi, I am Thandi. Today you open a PC safely.')).toBeInTheDocument();
    expect(sent(calls, '/avatar-script', 'POST')).toEqual({ presenter: 'thandi' });

    fireEvent.click(screen.getByRole('button', { name: 'Make presenter video' }));
    await waitFor(() => expect(sent(calls, '/a1/avatar', 'POST')).toMatchObject({ block_id: expect.any(String) }));
    const order = calls.mock.calls.map(([u, i]) => `${(i as RequestInit | undefined)?.method ?? 'GET'} ${String(u).split('/v1')[1]}`);
    const saved = order.indexOf('PATCH /platform/activities/a1');
    expect(saved).toBeGreaterThan(-1);
    expect(saved).toBeLessThan(order.indexOf('POST /platform/activities/a1/avatar'));
    expect(sent(calls, '/platform/activities/a1', 'PATCH').blocks[0]).toMatchObject({ type: 'avatar', script: 'Hi, I am Thandi. Today you open a PC safely.' });
  });

  it('translates beside the English text and only subject experts can mark a language reviewed', async () => {
    const calls = mockApi({ '/platform/activities/a1': { data: lesson() } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    fireEvent.click(await screen.findByRole('tab', { name: /isiZulu/ }));
    expect(screen.getByText(/Until then they get English/)).toBeInTheDocument();
    expect(screen.getAllByText('What do you do first?')).toHaveLength(2); // English source above the box, and the preview
    fireEvent.change(screen.getByLabelText('prompt'), { target: { value: 'Wenzani kuqala?' } });
    expect(screen.queryByText('Mark this language as reviewed')).not.toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: 'Save changes' })[0]!);
    await waitFor(() => expect(sent(calls, '/platform/activities/a1', 'PATCH')?.i18n).toEqual({ zu: { b1: { prompt: 'Wenzani kuqala?' } } }));
  });

  it('asks before an AI draft replaces blocks, and lists what must be fixed before publishing', async () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    const calls = mockApi({ '/platform/activities/a1': { data: lesson({ problems: ['Block 1: write the text.'], draft: { blocks: [{ id: 'b1', type: 'text', body: '' }], i18n: {}, review: {} } }) } },
      hq(['programmes.view', 'content.author', 'content.review', 'content.publish']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    expect(await screen.findByRole('alert')).toHaveTextContent('Block 1: write the text.');
    fireEvent.click(screen.getByRole('button', { name: 'Draft with AI' }));
    expect(confirm).toHaveBeenCalled();
    expect(sent(calls, '/ai-draft', 'POST')).toBeUndefined();
    expect(screen.getByText('Mark this language as reviewed')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Publish' })).toBeInTheDocument();
  });

  it('hides AI buttons when AI drafting is not set up', async () => {
    mockApi({ '/platform/activities/a1': { data: lesson({ ai_ready: false }) } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/lessons/a1');
    expect(await screen.findByRole('heading', { level: 1, name: 'Working safely inside a PC' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Draft with AI' })).not.toBeInTheDocument();
  });

  it('13 Dec: Course Studio shows one card per programme, and a card opens its lessons to filter, add and reorder', async () => {
    const row = (id: string, code: string, title: string, over: Partial<StudioActivityDetail> = {}) => ({ ...lesson({ id, code, title, status: 'published', has_draft: false, ...over }), draft: undefined });
    const groups = [
      { code: 'technical-support', title: 'Technical Support', prefix: 'TS', outcomes: 60, covered: 42, activities: [
        row('a1', 'TS-L01', 'Working safely inside a PC', { has_video: true }),
        row('a2', 'TS-L02', 'Working a ticket to the end', { awaiting_review: true }),
        row('a3', 'TS-L03', 'When Windows misbehaves', { status: 'draft' }),
      ] },
      { code: 'cellphone-repair', title: 'Cellphone Repair', prefix: 'CPR', outcomes: 20, covered: 5, activities: [] },
    ];
    const calls = mockApi({ '/platform/activities': { data: groups }, '/platform/programmes/technical-support/activities/order': { data: { ok: true } } },
      session({ area: 'platform', tenant: null, permissions: ['programmes.view', 'content.author'], navigation: nav('hq', 'hq.studio.courses') }));
    renderAt('/hq/studio/courses');
    const card = await screen.findByRole('link', { name: /Technical Support/ });
    expect(card).toHaveTextContent('3 lessons');
    expect(card).toHaveTextContent('42 of 60 outcomes have a lesson');
    expect(card).toHaveTextContent('1 of 3 with a presenter video');
    expect(within(card).getByRole('meter')).toHaveAttribute('aria-valuenow', '70');

    fireEvent.click(card);
    expect(await screen.findByRole('heading', { level: 1, name: 'Technical Support' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('radio', { name: 'No video yet' }));
    expect(screen.queryByText('Working safely inside a PC')).not.toBeInTheDocument();
    expect(screen.getByText('Working a ticket to the end')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('radio', { name: 'All' }));
    fireEvent.click(screen.getByRole('button', { name: 'Move When Windows misbehaves up' }));
    await waitFor(() => expect(sent(calls, '/activities/order', 'PUT')).toEqual({ kind: 'lesson', ids: ['a1', 'a3', 'a2'] }));
    expect(screen.getByRole('button', { name: 'New lesson' })).toBeInTheDocument();
  });
});
