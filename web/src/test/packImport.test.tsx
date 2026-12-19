import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const hq = () => session({ area: 'platform', tenant: null, permissions: ['programmes.view', 'programmes.manage', 'content.author', 'roles.manage_platform'], navigation: nav('hq.build') });
const programmes = { data: [{ code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', summary: '', version: 3, published_at: null, counts: null, draft: null, status: 'active' }] };

/** 16 Dec 2026: a module pack is imported by the worker; the Build page follows it and keeps the result or the reason. */
describe('module pack import in the background', () => {
  it('shows the import running, and the page can be left', async () => {
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/module-pack': { data: { status: 'reading', file: 'ts.zip', at: '2027-02-10T09:00:00Z' } } }, hq());
    renderAt('/hq/build?p=technical-support');
    expect(await screen.findByText('Importing ts.zip in the background…')).toBeInTheDocument();
    expect(screen.getByText(/You can leave this page/)).toBeInTheDocument();
  });

  it('keeps the reason on screen when it failed', async () => {
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/module-pack': { data: { status: 'failed', file: 'ts.zip', message: 'The pack could not be read: bad zip', at: '2027-02-10T09:00:00Z' } } }, hq());
    renderAt('/hq/build?p=technical-support');
    expect(await screen.findByRole('alert')).toHaveTextContent('The import of ts.zip did not finish');
    expect(screen.getByRole('alert')).toHaveTextContent('bad zip');
  });

  it('shows the report when it is done', async () => {
    const report = { status: 'published', version: 4, kind: 'modules', saqa_id: null, launched: true, totals: { modules: 2, topics: 3, activities: 4, documents: 5, words: 1000, credits: 10 }, to_confirm: [], modules: [] };
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/module-pack': { data: { status: 'done', file: 'ts.zip', report, at: '2027-02-10T09:00:00Z' } } }, hq());
    renderAt('/hq/build?p=technical-support');
    expect(await screen.findByText('Imported and published as version 4.')).toBeInTheDocument();
  });

  it('U6-2: the Pack check shows each module\'s documents and adds one document to a module', async () => {
    const mod = (module: string, title: string, documents: Record<string, number>, tasks = 0, none = 0) => ({ module, title, outcomes: 4, tasks, none, documents, files: [] });
    const before = { modules: [mod('KM-03', 'Networking basics', { learner_guide: 1, workbook: 0, practical: 0, assessment: 1, memo: 1 }, 3, 1), mod('PM-03', 'Build a network', { learner_guide: 0, workbook: 0, practical: 1, assessment: 0, memo: 0 }), mod('WM-01', 'Work experience', { learner_guide: 0, workbook: 0, practical: 0, assessment: 0, memo: 0 })], other: [] };
    const calls = mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/pack-check': { data: before },
      '/platform/programmes/technical-support/sources': { data: { ...before, modules: [mod('KM-03', 'Networking basics', { learner_guide: 1, workbook: 1, practical: 0, assessment: 1, memo: 1 }), before.modules[1], before.modules[2]], added: { filename: 'KM-03 Workbook.docx', kind: 'workbook', module: 'KM-03' } } } }, hq());
    renderAt('/hq/build?p=technical-support');
    const card = await screen.findByLabelText('Pack check');
    expect(within(card).getByText(/1 module\(s\) are missing a document/)).toBeInTheDocument();
    const km = within(card).getByRole('row', { name: /KM-03/ });
    expect(within(km).getByRole('img', { name: 'Workbook: missing' })).toBeInTheDocument();
    expect(km).toHaveTextContent('3 of 4 outcomes');
    expect(within(card).getByRole('row', { name: /WM-01/ })).toHaveTextContent('Workplace logbook');
    fireEvent.click(within(km).getByRole('button', { name: 'Add a document' }));
    fireEvent.change(screen.getByLabelText('Add a document', { selector: 'input' }), { target: { files: [new File(['x'], 'KM-03 Workbook.docx')] } });
    expect(await screen.findByText(/Added KM-03 Workbook.docx to KM-03/)).toBeInTheDocument();
    await waitFor(() => expect(within(screen.getByRole('row', { name: /KM-03/ })).getByRole('img', { name: 'Workbook: found' })).toBeInTheDocument());
    const sent = calls.mock.calls.find(([u, i]) => String(u).endsWith('/sources') && (i as RequestInit)?.method === 'POST')![1] as RequestInit;
    expect((sent.body as FormData).get('module')).toBe('KM-03');
  });

  it('U6-4: one plan shows what is made, the AI cost and (when ticked) the video cost, and builds it all', async () => {
    const plan = { version: 4, outcomes: 33, material: true, live_as_made: false, make: { lessons: 15, simulators: 15, jobs: 30, questions: 240, tests: 15 },
      ai: { zar: 305.03, items: 45, ready: true }, videos: { minutes: 12, zar: 444, ready: true, balance: { amount: 120, currency: 'usd' } },
      month: { spent: 0, budget: 3500, left: 3500 }, fits: true };
    const calls = mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/plan': { data: plan },
      '/platform/programmes/technical-support/pilot': { data: { pilot_live: true } }, '/platform/programmes/technical-support/build': { data: { version: 4, outcomes: [], missing: { lesson: 0, simulator: 0, assessment: 0 }, progress: null, avatar: true } } }, hq());
    renderAt('/hq/build?p=technical-support');
    const card = await screen.findByLabelText('The plan and its cost');
    expect(card).toHaveTextContent('The build makes 15 lessons, about 30 simulator jobs and about 240 questions');
    expect(within(card).getByText('≈ R305.03')).toBeInTheDocument();
    expect(within(card).getByText(/Not included/)).toBeInTheDocument();
    expect(within(card).getByRole('button', { name: 'Build all · ≈ R305.03' })).toBeInTheDocument();
    fireEvent.click(within(card).getByLabelText('Add presenter videos'));
    expect(within(card).getByText('≈ R444.00')).toBeInTheDocument();
    expect(within(card).getByText(/Balance: 120.00 USD/)).toBeInTheDocument();
    fireEvent.click(within(card).getByLabelText(/Live as each item is made/));
    fireEvent.click(within(card).getByRole('button', { name: 'Build all · ≈ R749.03' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/build') && (i as RequestInit)?.method === 'POST')).toBe(true));
    const pilot = calls.mock.calls.find(([u]) => String(u).endsWith('/pilot'))![1] as RequestInit;
    expect(JSON.parse(String(pilot.body))).toEqual({ on: true });
    const build = calls.mock.calls.find(([u, i]) => String(u).endsWith('/build') && (i as RequestInit)?.method === 'POST')![1] as RequestInit;
    expect(JSON.parse(String(build.body))).toEqual({ kinds: ['lesson', 'simulator', 'assessment'], videos: true });
  });

  it('19 Dec 2026: a held test says why, and the plan includes repairing it', async () => {
    const plan = { version: 4, outcomes: 33, material: true, live_as_made: true, make: { lessons: 0, simulators: 0, jobs: 0, questions: 0, tests: 0, repairs: 3 },
      ai: { zar: 12.5, items: 3, ready: true }, videos: { minutes: 0, zar: null, ready: true, balance: null }, month: { spent: 0, budget: 3500, left: 3500 }, fits: true };
    const item = (code: string, status: string, problems: string[] = []) => ({ id: code, code, title: code, status, ai: true, reviewed: false, changed: false, problems });
    const outcomes = [{ code: 'TS-1', statement: 'Interact in oral communication', plain_words: null, area: 1, area_title: 'US 119472', lesson: item('TS-L03', 'published'), simulator: item('TSN-01', 'published'),
      assessment: item('TS-K06', 'draft', ['The bank has 6 questions; each test draws 10. Add questions or draw fewer.']) }];
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/plan': { data: plan },
      '/platform/programmes/technical-support/build': { data: { version: 4, outcomes, missing: { lesson: 0, simulator: 0, assessment: 0, repair: 3 }, progress: null, avatar: true } } }, hq());
    renderAt('/hq/build?p=technical-support');
    const card = await screen.findByLabelText('The plan and its cost');
    expect(card).toHaveTextContent("It also repairs 3 tests that can't go live yet");
    expect(within(card).getByRole('button', { name: 'Build all · ≈ R12.50' })).toBeInTheDocument();
    expect(screen.getByText(/Held: The bank has 6 questions; each test draws 10\. .* The next build repairs it\./)).toBeInTheDocument();
  });
});
