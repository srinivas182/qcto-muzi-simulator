import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ProgrammeCoverage, ProgrammeVersionContent, ProviderLayer } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const content: ProgrammeVersionContent = {
  programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'Information technology' },
  version: 1, status: 'published', summary: 'First-line and second-line support.', purpose: 'To turn classroom knowledge into practice.',
  occupations: ['IT support technician'], workplace_requirements: ['A ticketing system'], tools: ['Remote support software'], to_confirm: ['Logbook format'],
  source: null, change_notes: null, published_at: '2026-11-27T10:00:00Z', qualifications: [],
  duty_areas: [{
    number: 1, title: 'Service desk and ticket management',
    outcomes: [
      { code: 'TS-1.1', statement: 'Log each request as a ticket with accurate details.', plain_words: null },
      { code: 'TS-1.2', statement: 'Prioritise tickets by impact and urgency.', plain_words: null },
    ],
    evidence: [{ id: 'e1', description: 'Ticket extract', type: 'record', min_count: 1 }],
  }],
};

const layer = (over: Partial<ProviderLayer> = {}): ProviderLayer => ({
  checks: [{ key: 'a'.repeat(40), text: 'Logbook format required by your SDP', status: null, note: null, answered_by: null, answered_at: null }],
  checks_done: 0,
  additions: { enabled: false, outcomes: [], evidence: [] },
  ...over,
});

const provider = (permissions: string[]) => session({ permissions, navigation: nav('admin', 'admin.programmes', 'admin.guide') });

describe('Provider catalogue', () => {
  it('shows the published programme read-only, with the checklist progress', async () => {
    mockApi({ '/programmes/technical-support': { data: content, provider: layer() } }, provider(['catalogue.view']));
    renderAt('/admin/programmes/technical-support');

    expect(await screen.findByText('Log each request as a ticket with accurate details.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Set-up checklist: 0 of 1 done/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Add an outcome' })).not.toBeInTheDocument();
    expect(screen.queryByText(/Ask SimuWork HQ/)).not.toBeInTheDocument(); // only shown to people who manage the catalogue
  });

  it('records a "to confirm" answer and asks why when it is not applicable', async () => {
    const calls = mockApi({
      '/programmes/technical-support': { data: content, provider: layer() },
      [`/programmes/technical-support/checks/${'a'.repeat(40)}`]: { provider: layer({ checks_done: 1, checks: [{ key: 'a'.repeat(40), text: 'Logbook format required by your SDP', status: 'not_applicable', note: 'We use the SETA logbook', answered_by: 'Nomsa Dlamini', answered_at: '2026-11-28T09:00:00Z' }] }) },
    }, provider(['catalogue.view', 'catalogue.manage']));
    renderAt('/admin/programmes/technical-support');

    fireEvent.click(await screen.findByRole('tab', { name: 'Set-up checklist' }));
    fireEvent.click(screen.getByRole('radio', { name: 'Not applicable' }));
    const save = screen.getByRole('button', { name: 'Save changes' });
    expect(save).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Why is it not applicable?'), { target: { value: 'We use the SETA logbook' } });
    fireEvent.click(save);

    await waitFor(() => {
      const call = calls.mock.calls.find(([u]) => String(u).includes('/checks/'));
      expect((call?.[1] as RequestInit | undefined)?.method).toBe('PUT');
      expect(JSON.parse(String((call?.[1] as RequestInit | undefined)?.body))).toEqual({ status: 'not_applicable', note: 'We use the SETA logbook' });
    });
    expect(await screen.findByText(/Nomsa Dlamini/)).toBeInTheDocument();
  });

  it('lets a provider add its own outcome only when HQ has switched additions on', async () => {
    const off = mockApi({ '/programmes/technical-support': { data: content, provider: layer() } }, provider(['catalogue.view', 'catalogue.manage']));
    const first = renderAt('/admin/programmes/technical-support');
    expect(await screen.findByText(/Ask SimuWork HQ to switch on provider additions/)).toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: 'Add an outcome to duty area 1' })).not.toBeInTheDocument();
    first.unmount();
    off.mockReset();

    const on = layer({ additions: { enabled: true, outcomes: [], evidence: [] } });
    const added = layer({ additions: { enabled: true, outcomes: [{ id: 'p1', duty_area: 1, code: 'TS-1.P1', statement: 'Follow the client change-freeze calendar.', plain_words: null }], evidence: [] } });
    const calls = mockApi({
      '/programmes/technical-support': { data: content, provider: on },
      '/programmes/technical-support/additions/outcomes': { provider: added },
    }, provider(['catalogue.view', 'catalogue.manage']));
    renderAt('/admin/programmes/technical-support');

    fireEvent.change(await screen.findByRole('textbox', { name: 'Add an outcome to duty area 1' }), { target: { value: 'Follow the client change-freeze calendar.' } });
    fireEvent.click(screen.getAllByRole('button', { name: 'Add an outcome' })[0]!);
    expect(await screen.findByText('TS-1.P1')).toBeInTheDocument();
    expect(screen.getByText('Your addition')).toBeInTheDocument();
    const call = calls.mock.calls.find(([u]) => String(u).endsWith('/additions/outcomes'));
    expect(JSON.parse(String((call?.[1] as RequestInit | undefined)?.body))).toEqual({ duty_area: 1, statement: 'Follow the client change-freeze calendar.' });
  });

  it('renders a mentor guide page from markdown without injecting HTML', async () => {
    mockApi({ '/reference-pages/the-workplace-mentor-s-guide': { data: { slug: 'the-workplace-mentor-s-guide', title: "The workplace mentor's guide", source: null, markdown: '## What a mentor does\n\n- Give **regular** feedback\n- [ ] Induction done\n\n| Phase | Timing |\n|---|---|\n| Observe | First weeks |\n\n<script>alert(1)</script>' } } }, provider(['catalogue.view']));
    const { container } = renderAt('/admin/guide/the-workplace-mentor-s-guide');

    expect(await screen.findByRole('heading', { name: 'What a mentor does' })).toBeInTheDocument();
    expect(screen.getByText('regular').tagName).toBe('STRONG');
    expect(within(screen.getByRole('table')).getByText('First weeks')).toBeInTheDocument();
    expect(container.querySelector('script')).toBeNull();
    expect(screen.getByText('<script>alert(1)</script>')).toBeInTheDocument();
  });
});

describe('HQ coverage and providers', () => {
  const hq = (permissions: string[]) => session({ area: 'platform', tenant: null, permissions, navigation: nav('hq', 'hq.programmes', 'hq.providers') });
  const coverage: ProgrammeCoverage = { version: 1, summary: { outcomes: 2, ready: 1, planned: 0, readiness: 50 }, outcomes: { 'TS-1.1': { simulator: { status: 'linked', title: 'Help desk triage' } } } };

  it('the production board shows each outcome by duty area, gaps in red, and the gates per item', async () => {
    const board = {
      version: 1, summary: { outcomes: 2, with_lesson: 1, with_simulator: 0, with_questions: 1, ready: 0, items: 1, items_ready: 0 },
      duty_areas: [{ id: 'd1', number: 1, title: 'Support requests', outcomes: ['TS-1.1', 'TS-1.2'], drafting: { status: 'partial', made: ['TS-L02'], failed: ['scenario'], at: '2026-11-28T10:00:00Z' } }], ai_ready: true,
      outcomes: [
        { code: 'TS-1.1', statement: 'Log a request', duty_area: 'd1', lesson: 'published', simulator: null, questions: { published: 3, draft: 1 }, translations: 'some', items: ['a1'] },
        { code: 'TS-1.2', statement: 'Prioritise it', duty_area: 'd1', lesson: null, simulator: null, questions: { published: 0, draft: 0 }, translations: null, items: [] },
      ],
      items: [{ id: 'a1', kind: 'lesson', code: 'TS-L01', title: 'Logging a request', status: 'published', reviewed_by: 'Zanele', ai: false, ready: false,
        gates: [{ gate: 'why', steps: ['a', 'b'] }, { gate: 'languages', missing: ['xh', 'af'] }, { gate: 'reading', words_per_sentence: 26 }] }],
    };
    const calls = mockApi({
      '/platform/programmes/technical-support': { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active' }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } },
      '/platform/programmes/technical-support/production': { data: board },
      '/platform/programmes/technical-support/production/draft': { data: { status: 'queued', made: [], failed: [], at: '2026-11-28T10:05:00Z' } },
    }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support');
    fireEvent.click(await screen.findByRole('tab', { name: 'Production' }));
    expect(await screen.findByText('Duty area 1 · Support requests')).toBeInTheDocument();
    const row = screen.getByText('Prioritise it').closest('tr')!;
    expect(within(row).getAllByText('Missing')).toHaveLength(2); // no lesson, no simulator
    expect(within(row).getByText('0 live · 0 draft')).toBeInTheDocument();
    expect(within(screen.getByText('Log a request').closest('tr')!).getByText('Published')).toBeInTheDocument();
    expect(screen.getByText('Quality gates: 0 of 1 items pass')).toBeInTheDocument();
    expect(screen.getByText('2 step(s) without "why it matters"')).toBeInTheDocument();
    expect(screen.getByText('Not reviewed: XH, AF')).toBeInTheDocument();
    expect(screen.getByText('Hard to read (26 words a sentence)')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /TS-L01/ })).toHaveAttribute('href', '/hq/programmes/technical-support/lessons/a1');

    // Batch AI drafting: the last run made a lesson and could not make the scenario.
    expect(screen.getByText(/^AI drafts made:/).closest('p')).toHaveTextContent('AI drafts made: TS-L02. Each needs an SME’s review. Could not draft: scenario. Try again.');
    const scene = screen.getByLabelText('Scene for the simulator') as HTMLSelectElement;
    expect(scene.value).toBe('pc-bench'); // a scene made for this programme comes first
    fireEvent.change(scene, { target: { value: 'phone-call' } });
    fireEvent.click(screen.getByRole('button', { name: 'Draft the gaps with AI' }));
    await waitFor(() => {
      const call = calls.mock.calls.find(([u, init]) => String(u).endsWith('/production/draft') && (init as RequestInit | undefined)?.method === 'POST');
      expect(JSON.parse(String((call?.[1] as RequestInit).body))).toEqual({ duty_area: 'd1', scene: 'phone-call' });
    });
  });

  it('the review queue lists what waits for an SME, AI drafts first, with a comment thread per item', async () => {
    const items = [
      { type: 'activity', kind: 'scenario', id: 's1', code: 'TS-S02', title: 'A caller can’t print', programme: { code: 'technical-support', title: 'Technical Support' }, ai: true, open_comments: 1, updated_at: null },
      { type: 'task', kind: 'test', id: 't1', code: 'TS-K01', title: 'Duty area 1 test', programme: { code: 'technical-support', title: 'Technical Support' }, ai: false, open_comments: 0, updated_at: null },
    ];
    const calls = mockApi({
      '/platform/review-queue': { data: items },
      '/platform/content-comments/activity/s1': { data: [{ id: 'c1', ref: 'verify', body: 'Make this step critical.', author: 'Zanele', at: '2026-11-28T10:00:00Z', resolved: false, resolved_by: null }] },
      '/platform/content-comments': { data: { id: 'c2' } },
      '/platform/content-comments/c1': { data: { id: 'c1', resolved: true } },
    }, session({ area: 'platform', tenant: null, permissions: ['content.review'], navigation: nav('hq', 'hq.review') }));
    renderAt('/hq/review');
    expect(await screen.findByText('A caller can’t print')).toBeInTheDocument();
    expect(screen.getByText('AI draft')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Review in studio' }).map((a) => a.getAttribute('href'))).toEqual(['/hq/programmes/technical-support/scenarios/s1', '/hq/programmes/technical-support/assessment/t1']);
    fireEvent.click(screen.getByRole('button', { name: 'Comments (1 open)' }));
    expect(await screen.findByText('Make this step critical.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Add a comment'), { target: { value: 'Agreed, and add a receipt step.' } });
    fireEvent.change(screen.getByLabelText('Step or block id (optional)'), { target: { value: 'receipt' } });
    fireEvent.click(screen.getByRole('button', { name: 'Post comment' }));
    fireEvent.click(screen.getByRole('button', { name: 'Mark resolved' }));
    await waitFor(() => {
      const sent = calls.mock.calls.filter(([, init]) => ['POST', 'PATCH'].includes(String((init as RequestInit | undefined)?.method))).map(([u, init]) => [String(u).replace(/^.*\/api\/v1/, ''), JSON.parse(String((init as RequestInit).body))]);
      expect(sent).toEqual([
        ['/platform/content-comments', { subject_type: 'activity', subject_id: 's1', ref: 'receipt', body: 'Agreed, and add a receipt step.' }],
        ['/platform/content-comments/c1', { resolved: true }],
      ]);
    });
  });

  it('HQ settings keep the AI key write-only: save, test, and only the last four characters are shown', async () => {
    const calls = mockApi({
      '/platform/settings/ai': (init?: RequestInit) => ({ data: init?.method === 'PUT'
        ? { configured: true, source: 'settings', last4: 'XyZ9', model: 'claude-chosen', saved: { by: 'Srini', at: '2026-11-29T05:00:00Z' } }
        : { configured: false, source: null, last4: null, model: 'claude-default', saved: null } }),
      '/platform/settings/ai/test': { data: { ok: true, message: null } },
    }, session({ area: 'platform', tenant: null, permissions: ['settings.manage'], navigation: nav('hq', 'hq.settings') }));
    renderAt('/hq/settings');
    expect(await screen.findByText('Not set up')).toBeInTheDocument();
    // V-3c: step-by-step "How to connect", open while the key is not set up, with a link to the key page.
    expect(screen.getByText(/Open Settings → API keys, press Create key/)).toBeVisible();
    expect(screen.getByRole('link', { name: /Open Claude Console API keys/ })).toHaveAttribute('href', 'https://platform.claude.com/settings/keys');
    expect(screen.getByRole('button', { name: 'Test the key' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('API key'), { target: { value: 'sk-ant-api03-secretsecretXyZ9' } });
    fireEvent.change(screen.getByLabelText('Model'), { target: { value: 'claude-chosen' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(await screen.findByText('Connected')).toBeInTheDocument();
    expect(screen.getByText(/Key in use ends in XyZ9/)).toBeInTheDocument();
    expect((screen.getByLabelText('API key') as HTMLInputElement).value).toBe(''); // cleared after saving, never shown again
    const put = calls.mock.calls.find(([, init]) => (init as RequestInit | undefined)?.method === 'PUT')!;
    expect(JSON.parse(String((put[1] as RequestInit).body))).toEqual({ key: 'sk-ant-api03-secretsecretXyZ9', model: 'claude-chosen' });
    fireEvent.click(screen.getByRole('button', { name: 'Test the key' }));
    expect(await screen.findByText('The AI key works.')).toBeInTheDocument();
  });

  it('HQ voices: keys write-only, a voice per language to test, a pronunciation list, usage this month (W2.2)', async () => {
    const lang = (provider: string, female: string, ready: boolean) => ({ provider, female, male: 'm', ready, lexicon: '' });
    const before = { azure: { configured: false, last4: null, region: 'southafricanorth', saved: null }, readspeaker: { configured: false, last4: null, saved: null },
      voices: { en: lang('azure', 'en-ZA-LeahNeural', false), af: lang('azure', 'af-ZA-AdriNeural', false), zu: lang('azure', 'zu-ZA-ThandoNeural', false), xh: lang('readspeaker', 'Zoleka', false) },
      usage: { azure: { chars: 0, clips: 0 }, readspeaker: { chars: 0, clips: 0 } } };
    const after = { ...before, azure: { ...before.azure, configured: true, last4: 'WXYZ' }, voices: { ...before.voices, zu: { ...before.voices.zu, ready: true, lexicon: 'Nomsa = Nom-sa' } }, usage: { ...before.usage, azure: { chars: 1234, clips: 9 } } };
    const calls = mockApi({
      '/platform/settings/ai': { data: { configured: true, source: 'settings', last4: 'XyZ9', model: 'm', saved: null } },
      '/platform/settings/voices': (init?: RequestInit) => ({ data: init?.method === 'PUT' ? after : before }),
      '/platform/settings/voices/test': { data: { ok: true, url: '/storage/speech/zu/ab/clip.mp3', message: null } },
    }, session({ area: 'platform', tenant: null, permissions: ['settings.manage'], navigation: nav('hq', 'hq.settings') }));
    renderAt('/hq/settings#voices'); // A6: Settings shows one section at a time; the link opens Voices
    expect(await screen.findByText(/Zoleka/)).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText(/Azure Speech key/), { target: { value: 'azureKEY0123456789abcdefWXYZ' } });
    fireEvent.change(screen.getAllByLabelText('Say it like this (one per line)')[2]!, { target: { value: 'Nomsa = Nom-sa' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save voices' }));
    expect(await screen.findByText(/Azure 1\s234/)).toBeInTheDocument();
    const put = calls.mock.calls.find(([url, init]) => String(url).includes('/settings/voices') && (init as RequestInit | undefined)?.method === 'PUT')!;
    expect(JSON.parse(String((put[1] as RequestInit).body))).toEqual({ azure_key: 'azureKEY0123456789abcdefWXYZ', lexicon: { zu: 'Nomsa = Nom-sa' } });
    expect((screen.getByLabelText(/Azure Speech key/) as HTMLInputElement).value).toBe(''); // never shown again
    const tests = screen.getAllByRole('button', { name: 'Test' });
    expect(tests[0]).toBeDisabled(); // English not ready in this answer
    fireEvent.click(tests[2]!);
    await waitFor(() => expect(document.querySelector('audio')?.getAttribute('src')).toBe('/storage/speech/zu/ab/clip.mp3'));
  });

  it('shows readiness and lets an author set coverage per outcome', async () => {
    const calls = mockApi({
      '/platform/programmes/technical-support': { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active' }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } },
      '/platform/programmes/technical-support/coverage': { data: coverage },
      '/platform/programmes/technical-support/coverage/TS-1.2': { data: { ...coverage, summary: { outcomes: 2, ready: 1, planned: 1, readiness: 50 } } },
    }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support');

    fireEvent.click(await screen.findByRole('tab', { name: 'Coverage' }));
    expect(await screen.findByRole('meter', { name: 'Ready' })).toHaveAttribute('aria-valuenow', '50');
    fireEvent.change(screen.getByRole('combobox', { name: 'Course · TS-1.2' }), { target: { value: 'planned' } });

    await waitFor(() => {
      const call = calls.mock.calls.find(([u]) => String(u).endsWith('/coverage/TS-1.2'));
      expect(JSON.parse(String((call?.[1] as RequestInit | undefined)?.body))).toEqual({ channel: 'course', status: 'planned' });
    });
    fireEvent.click(screen.getByRole('radio', { name: 'Not covered' }));
    expect(screen.queryByText('Log each request as a ticket with accurate details.')).not.toBeInTheDocument();
  });

  it('P3-2: coverage shows each outcome\'s lessons and question bank, opening on the gaps', async () => {
    const teaching = { version: 1, target: 10, summary: { outcomes: 2, lessons: 1, banked: 1, simulators: 1 }, outcomes: [
      { code: 'TS-1.1', unit: 1, area: 'Service desk', title: 'Greet the user', lessons: [{ id: 'l1', code: 'TS-L01', title: 'Greeting users', status: 'published' }], questions: 12, simulators: 1 },
      { code: 'TS-1.2', unit: 1, area: 'Service desk', title: 'Log each request', lessons: [], questions: 3, simulators: 0 },
    ] };
    mockApi({
      '/platform/programmes/technical-support': { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active' }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } },
      '/platform/programmes/technical-support/coverage': { data: coverage },
      '/platform/programmes/technical-support/teaching': { data: teaching },
    }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support');
    fireEvent.click(await screen.findByRole('tab', { name: 'Coverage' }));
    expect(await screen.findByText('Lessons and question banks')).toBeInTheDocument();
    expect(screen.getByText('No lesson yet')).toBeInTheDocument();
    expect(screen.getByText('3/10')).toBeInTheDocument();
    expect(screen.queryByText('Greeting users')).toBeNull(); // complete outcomes are hidden until "Show all"
    fireEvent.click(screen.getByRole('button', { name: 'Show all' }));
    expect(screen.getByText('Greeting users')).toBeInTheDocument();
  });

  it('C6c: an expert confirms the AI-proposed links from earlier outcomes to the curriculum, or adds one', async () => {
    let view = {
      sources: [{ code: 'TS-1.1', statement: 'Receive and log a request', items: 3, links: [{ to: 'TS-1.2', statement: 'Log each request as a ticket with accurate details.', status: 'proposed', reason: 'Both are about logging.' }] }],
      outcomes: [{ code: 'TS-1.1', statement: 'Greet the user', area: 'Service desk' }, { code: 'TS-1.2', statement: 'Log each request as a ticket with accurate details.', area: 'Service desk' }],
      unconfirmed: 1,
    };
    const sent: { method?: string; body: unknown }[] = [];
    mockApi({
      '/platform/programmes/technical-support': { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active' }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } },
      '/platform/programmes/technical-support/coverage': { data: coverage },
      '/platform/programmes/technical-support/crosswalk': (init?: RequestInit) => {
        if (init?.method && init.method !== 'GET') {
          const body = JSON.parse(String(init.body)) as { from: string; to: string };
          sent.push({ method: init.method, body });
          if (init.method === 'PUT') view = { ...view, unconfirmed: 0, sources: [{ ...view.sources[0]!, links: [{ ...view.sources[0]!.links[0]!, to: body.to, status: 'confirmed' }] }] };
        }
        return { data: view };
      },
    }, hq(['programmes.view', 'content.review']));
    renderAt('/hq/programmes/technical-support');
    fireEvent.click(await screen.findByRole('tab', { name: 'Coverage' }));
    expect(await screen.findByText('1 earlier outcomes still need a confirmed link.')).toBeInTheDocument();
    expect(screen.getByText('Both are about logging.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Propose links with AI' })).not.toBeInTheDocument(); // experts confirm; HQ content staff propose
    expect(screen.getByRole('button', { name: 'Confirm all proposed' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    await waitFor(() => expect(sent[0]).toEqual({ method: 'PUT', body: { from: 'TS-1.1', to: 'TS-1.2' } }));
    expect(await screen.findByText('Confirmed')).toBeInTheDocument();
    fireEvent.change(screen.getByRole('combobox', { name: 'Add a link for TS-1.1' }), { target: { value: 'TS-1.1' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));
    await waitFor(() => expect(sent[1]).toEqual({ method: 'PUT', body: { from: 'TS-1.1', to: 'TS-1.1' } }));
  });

  it('pilot go-live: a platform admin puts the programme live before the experts review', async () => {
    let on = false;
    const calls = mockApi({
      '/platform/programmes/technical-support': () => ({ data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active', pilot_live: on }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } }),
      '/platform/programmes/technical-support/pilot': (init?: RequestInit) => { on = (JSON.parse(String(init?.body)) as { on: boolean }).on; return { data: { pilot_live: on }, published: { lessons: 0, simulators: 6, tests: 6, held: [] } }; },
    }, hq(['programmes.view', 'roles.manage_platform']));
    renderAt('/hq/programmes/technical-support');
    fireEvent.click(await screen.findByRole('switch', { name: "Pilot: go live before the experts' review" }));
    expect(await screen.findByText('Live now: 0 lessons, 6 simulators and 6 tests.')).toBeInTheDocument();
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/pilot') && (i as RequestInit).body === JSON.stringify({ on: true }))).toBe(true);
    expect(await screen.findByText("Pilot is on: everything is live before the experts' review")).toBeInTheDocument();
  });

  it('launch: one click runs the launch and shows each step as it finishes', async () => {
    let state: unknown = null;
    const done = { status: 'done', steps: { live: { status: 'done', note: '10 lessons, 33 simulators and 6 tests went live.' }, link: { status: 'done', note: '24 links applied by AI, awaiting an expert.' }, gaps: { status: 'done', note: '40 items being drafted by AI.' }, web: { status: 'done', note: '5 simulators offered.' }, videos: { status: 'done', note: '9 lessons: the AI writes each presenter intro.' } } };
    const calls = mockApi({
      '/platform/programmes/technical-support': { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active', pilot_live: false }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } },
      '/platform/programmes/technical-support/launch': (init?: RequestInit) => { if (init?.method === 'POST') state = done; return { data: state }; },
    }, hq(['programmes.view', 'roles.manage_platform']));
    renderAt('/hq/programmes/technical-support');
    const box = await screen.findByRole('checkbox', { name: 'with presenter videos' });
    expect(box).not.toBeChecked(); // 16 Dec 2026: off by default (videos cost credits); tick it to include them
    fireEvent.click(box);
    fireEvent.click(await screen.findByRole('button', { name: 'Launch' }));
    expect(await screen.findByText(/24 links applied by AI/)).toBeInTheDocument();
    expect(screen.getByText('Presenter intro and video for every lesson')).toBeInTheDocument();
    expect(screen.getByText('Missing items drafted by AI')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Run again' })).toBeInTheDocument();
    const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/launch') && (i as RequestInit | undefined)?.method === 'POST');
    expect(JSON.parse(String((post?.[1] as RequestInit).body))).toEqual({ videos: true });
  });

  it('lets provider managers switch additions on for one provider', async () => {
    const calls = mockApi({
      '/platform/providers': { data: [{ id: 'p-1', name: 'Ubuntu Skills Academy', slug: 'ubuntu', status: 'active', programme_additions: false }] },
      '/platform/providers/p-1/programme-additions': { data: { id: 'p-1', name: 'Ubuntu Skills Academy', slug: 'ubuntu', status: 'active', programme_additions: true } },
    }, hq(['providers.view', 'providers.manage']));
    renderAt('/hq/providers');

    const toggle = await screen.findByRole('switch', { name: 'Let Ubuntu Skills Academy add its own outcomes and evidence' });
    expect(toggle).toHaveAttribute('aria-checked', 'false');
    fireEvent.click(toggle);
    await waitFor(() => expect(toggle).toHaveAttribute('aria-checked', 'true'));
    expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/programme-additions') && (i as RequestInit).method === 'PATCH')).toBe(true);
  });

  it('shows the switch read-only to people who can only view providers', async () => {
    mockApi({ '/platform/providers': { data: [{ id: 'p-1', name: 'Ubuntu Skills Academy', slug: 'ubuntu', status: 'trial', programme_additions: false }] } }, hq(['providers.view']));
    renderAt('/hq/providers');
    expect(await screen.findByRole('switch')).toBeDisabled();
  });
});
