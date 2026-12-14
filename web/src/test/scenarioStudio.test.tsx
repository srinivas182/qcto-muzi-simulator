import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { StudioScenarioDetail } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

// jsdom has no Web Worker: the coding job form's checks run the same sandbox function in-process.
vi.mock('../sim/desk/code', async (orig) => {
  const m = await orig<typeof import('../sim/desk/code')>();
  return { ...m, runInWorker: (code: string, tests: Parameters<typeof m.runTests>[1]) => Promise.resolve(m.runTests(code, tests)) };
});

const hq = (permissions: string[]) => session({ area: 'platform', tenant: null, permissions, navigation: nav('hq', 'hq.programmes') });
const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const detail = (): StudioScenarioDetail => ({
  id: 's1', kind: 'scenario', code: 'TS-S01', title: 'A PC won’t boot', summary: null, minutes: 12, weight: 2, required: true, status: 'draft', content_version: 1,
  has_draft: true, blocks: 0, steps: 1, outcomes: ['TS-3.2'], review: {}, published_at: null,
  draft: { review: {}, i18n: {}, scenario: { scene: 'pc-bench', pass_mark: 70, job: { minutes: 12, customer: 'Thandi waits.' }, variants: [],
    steps: [{ ...base, id: 'unplug', type: 'tap', target: 'wall-switch', prompt: 'Make it safe.', critical: true, wrong: [{ on: 'case-panel', effect: 'spark', message: 'Live PC!' }] }] } },
  problems: [], outcome_details: [{ code: 'TS-3.2', statement: 'Replace memory safely.' }], lessons: [{ code: 'TS-L02', title: 'Working safely' }],
  scenes: { 'pc-bench': ['pc-power', 'wall-switch', 'strap', 'case-panel', 'ram-old', 'ram-new', 'slot-a1', 'monitor', 'screwdriver', 'psu-cable'] }, ai_ready: true,
});
const sent = (calls: ReturnType<typeof mockApi>, method: string) => {
  const c = calls.mock.calls.findLast(([u, i]) => String(u).endsWith('/platform/activities/s1') && (i as RequestInit | undefined)?.method === method);
  return c ? JSON.parse(String((c[1] as RequestInit).body)) : undefined;
};

describe('Scenario Studio', () => {
  it('builds steps with forms, previews them live, adds a second cause and saves', async () => {
    const calls = mockApi({ '/platform/activities/s1': { data: detail() } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/scenarios/s1');
    const preview = (await screen.findByText('Live preview')).closest('div')!.parentElement as HTMLElement;
    expect(within(preview).getByText('Make it safe.')).toBeInTheDocument();
    fireEvent.click(within(preview).getByRole('button', { name: /Side panel of the case/ }));
    expect(within(preview).getByRole('alert')).toHaveTextContent('Live PC!');

    fireEvent.change(screen.getByLabelText('Instruction'), { target: { value: 'Switch it off at the wall.' } });
    expect(within(preview).getByText('Switch it off at the wall.')).toBeInTheDocument(); // the preview follows the editor

    fireEvent.click(screen.getByRole('button', { name: 'Decide' }));
    const prompts = screen.getAllByLabelText('Instruction');
    fireEvent.change(prompts[1]!, { target: { value: 'What is the cause?' } });

    fireEvent.click(screen.getByRole('button', { name: 'Add a cause' }));
    fireEvent.click(screen.getByRole('button', { name: 'Add a cause' }));
    const labels = screen.getAllByLabelText('What this cause is (only HQ sees this)');
    fireEvent.change(labels[0]!, { target: { value: 'Faulty RAM' } });
    fireEvent.change(labels[1]!, { target: { value: 'Loose cable' } });
    // The second step belongs only to the first cause.
    const onlyBoxes = screen.getAllByRole('checkbox', { name: 'Loose cable' });
    fireEvent.click(onlyBoxes[1]!);

    fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(sent(calls, 'PATCH')).toBeDefined());
    const body = sent(calls, 'PATCH').scenario;
    expect(body.steps).toHaveLength(2);
    expect(body.steps[0].prompt).toBe('Switch it off at the wall.');
    expect(body.steps[1]).toMatchObject({ type: 'choose', prompt: 'What is the cause?', only: [body.variants[0].id] });
    expect(body.variants.map((v: { label: string }) => v.label)).toEqual(['Faulty RAM', 'Loose cable']);
  });

  it('translates side by side and previews the translation', async () => {
    mockApi({ '/platform/activities/s1': { data: detail() } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/scenarios/s1');
    fireEvent.click(await screen.findByRole('tab', { name: /isiZulu/ }));
    fireEvent.change(screen.getByLabelText('Instruction'), { target: { value: 'Yenza kuphephe.' } });
    expect(screen.getAllByText('Yenza kuphephe.').length).toBeGreaterThan(0);
    expect(screen.getByRole('button', { name: 'Save changes' })).toBeEnabled();
  });

  it('the Scenario Studio menu shows programme cards, and a card opens that programme\'s scenarios', async () => {
    const d = detail();
    mockApi({ '/platform/activities': { data: [{ code: 'technical-support', title: 'Technical Support', activities: [d] }, { code: 'call-centre', title: 'Call Centre Agent', activities: [] }] } }, session({ area: 'platform', tenant: null, permissions: ['programmes.view', 'content.author'], navigation: nav('hq', 'hq.studio.scenarios') }));
    renderAt('/hq/studio/scenarios');
    const card = await screen.findByRole('link', { name: /Technical Support/ });
    expect(card).toHaveAttribute('href', '/hq/studio/scenarios/technical-support');
    expect(screen.getByRole('link', { name: /Call Centre Agent/ })).toHaveTextContent('0 simulators');
    fireEvent.click(card);
    expect(await screen.findByRole('link', { name: /A PC won’t boot/ })).toHaveAttribute('href', '/hq/programmes/technical-support/scenarios/s1');
  });
  it('a coding job opens the coding job form; checking it records the check, and saving keeps the review answers', async () => {
    const step = (id: string, target: string, answers: string[]) => ({ ...base, id, type: 'type' as const, target, prompt: id, answers });
    const d = detail();
    d.code = 'JSP-S10';
    d.draft.scenario = { scene: 'code-workbench', pass_mark: 70, job: { minutes: 15, customer: '' }, variants: [], outcome: 'TS-3.2',
      steps: [step('wbpredict', 'predict', ['1']), step('wblines', 'lines', ['2']), step('wbdecide', 'decision', ['request']), step('wbwhy', 'why', ['*'])],
      workbench: { language: 'javascript', mode: 'review', task: { title: 'Review the fee change.', detail: '', lines: '' }, ticket: null, requirements: [], example: '', topic: 'functions', file: 'fee.js',
        starter: 'function fee(n) {\n  return n * 3;\n}', solution: 'function fee(n) {\n  return n * 2;\n}',
        tests: [{ name: 'Two', call: 'fee(2)', expect: 4 }], hidden: [], hints: [], preview: null, fresh: [],
        review: { title: 'Fee', author: 'Sipho', branch: 'fee', description: 'Doubles the fee.', before: 'function fee(n) {\n  return n;\n}', predict: { question: 'What does fee(2) give?', call: 'fee(2)', options: ['4', '6'] } } } };
    d.problems = ['Run "Check this job" after your last change, then save.'];
    const calls = mockApi({ '/platform/activities/s1': { data: d } }, hq(['programmes.view', 'content.author']));
    renderAt('/hq/programmes/technical-support/scenarios/s1');

    expect(await screen.findByRole('radio', { name: 'Review a change' }, { timeout: 4000 })).toHaveAttribute('aria-checked', 'true');
    expect(screen.queryByText('What this cause is (only HQ sees this)')).not.toBeInTheDocument(); // no causes and steps
    // The answers kept in the steps show on the form.
    expect(screen.getByRole('radio', { name: 'Option 2 is right' })).toBeChecked();
    expect(screen.getByRole('button', { name: /^2\s*return n \* 3;/ })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('radio', { name: 'Request changes' })).toBeChecked();
    expect(screen.getByRole('button', { name: 'Save changes' })).toBeDisabled(); // opening it changes nothing

    // Proving the unchanged job records the check at once.
    fireEvent.click(screen.getByRole('button', { name: 'Check this job' }));
    expect(await screen.findByText("The marked prediction is what the branch's code returns (6).")).toBeInTheDocument();
    expect(screen.getByText('The starting code fails a check: the bug is real.')).toBeInTheDocument();
    await waitFor(() => expect(sent(calls, 'PATCH')).toMatchObject({ checked: true }));

    // An edit makes the check stale; saving then does not claim a check.
    fireEvent.click(screen.getByRole('button', { name: /^3\s*}/ }));
    expect(screen.getByText('You changed the job after this check. Check it again.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(sent(calls, 'PATCH')?.checked).toBeUndefined());
    const wb = sent(calls, 'PATCH').scenario.workbench;
    expect(wb.review).toMatchObject({ issues: [2, 3], decision: 'request', predict: { answer: 1 } });
  });
});
