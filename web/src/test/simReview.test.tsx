import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ScenarioContent, ScenarioStep } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

vi.mock('../lib/webgl', () => ({ canWebGL: () => false, canWebGL2: () => false }));

const step = (s: Partial<ScenarioStep>): ScenarioStep => ({ id: 'x', type: 'tap', target: '', prompt: 'Do it.', hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [], ...s } as ScenarioStep);
const content = {
  scene: 'phone-bench', pass_mark: 70, job: null, variants: [], steps: [
    step({ id: 'heat', target: 'heat-pad', prompt: 'Warm the screen.', sets: { 'heat-pad': 'on' } }),
    step({ id: 'plug', target: 'battery-plug', prompt: 'Disconnect the battery.', sets: { 'battery-plug': 'disconnected' } }),
  ],
} as unknown as ScenarioContent;

const sim = (id: string, code: string, review: object) => ({ id, code, title: `Job ${code}`, summary: null, minutes: 5, scene: 'phone-bench', kit: 'bench', variants: 0, outcomes: [], reviewed_by: null, review });
const hq = (permissions: string[]) => session({ area: 'platform', tenant: null, permissions: ['programmes.view', ...permissions], navigation: nav('hq.simulators') });

describe('Expert review of simulators (V1)', () => {
  it('HQ sees each simulator\'s status and the progress per programme, and can filter by status', async () => {
    mockApi({ '/platform/simulators': { data: [{ code: 'cellphone-repair', prefix: 'CPR', title: 'Cellphone Repair', simulators: [
      sim('11111111-1111-4111-8111-111111111111', 'CPR-S01', { status: 'validated', by: 'Nomsa Dube', at: '2026-12-12T10:00:00Z', open: 0 }),
      sim('22222222-2222-4222-8222-222222222222', 'CPR-S02', { status: 'changes', by: 'Nomsa Dube', at: '2026-12-12T10:00:00Z', open: 2 }),
    ] }] } }, hq(['content.review']));
    renderAt('/hq/simulators');
    expect(await screen.findByText('1 of 2 simulators validated')).toBeInTheDocument();
    expect(screen.getByText('Validated by Nomsa Dube')).toBeInTheDocument();
    fireEvent.click(within(screen.getByRole('group', { name: 'Show by review status' })).getByRole('button', { name: 'Changes asked' }));
    expect(screen.queryByText('Job CPR-S01')).toBeNull();
    expect(screen.getByText('Job CPR-S02')).toBeInTheDocument();
  });

  it('the expert reports a problem at the step they are on, and can validate only once every report is fixed', async () => {
    const id = '11111111-1111-4111-8111-111111111111';
    let reports: { id: string; ref: string; body: string; author: string; at: string; resolved: boolean; resolved_by: string | null; shot: boolean }[] = [{ id: 'c1', ref: 'step:plug', body: 'Unplug the charger first.', author: 'Nomsa Dube', at: '2026-12-12T10:00:00Z', resolved: false, resolved_by: null, shot: true }];
    const sent: unknown[] = [];
    const fetchMock = mockApi({
      [`/platform/simulators/${id}`]: { data: { id, code: 'CPR-S01', title: 'A cracked screen', summary: null, minutes: 5, locale: 'en', content, audio: [], programme: { code: 'cellphone-repair', title: 'Cellphone Repair' } } },
      [`/platform/simulators/${id}/review`]: () => ({ data: { status: 'in_review', by: null, at: null, open: reports.filter((r) => !r.resolved).length, reports } }),
      [`/platform/simulators/${id}/reports`]: (init?: RequestInit) => { sent.push(JSON.parse(String(init?.body))); return { data: {} }; },
      '/platform/content-comments/c1': () => { reports = reports.map((r) => ({ ...r, resolved: true, resolved_by: 'Lwazi' })); return { data: {} }; },
      [`/platform/simulators/${id}/validate`]: { data: {} },
    }, hq(['content.review', 'content.author']));
    renderAt(`/hq/simulators/${id}`);

    // The report already made, with the step in words and a picture.
    expect(await screen.findByText('Step 2: Disconnect the battery.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'See the picture' })).toHaveAttribute('href', `/api/v1/platform/review-shots/c1`);
    expect(screen.getByRole('button', { name: 'Validate' })).toBeDisabled();

    // Playing: report at the step the expert is on (the first one, before any move).
    fireEvent.click(screen.getByRole('button', { name: 'Practice' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Report a problem' }));
    expect(screen.getByLabelText('Where is the problem?')).toHaveValue('heat');
    fireEvent.change(screen.getByLabelText('What is wrong, and what should it be?'), { target: { value: 'Too hot for this phone.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send report' }));
    await waitFor(() => expect(sent).toEqual([{ step: 'heat', body: 'Too hot for this phone.', shot: null }]));

    // Back on the page: an author marks the report fixed; now the expert can validate.
    fireEvent.click(screen.getByRole('button', { name: /Back|Quit|Stop/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'Mark fixed' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Validate' })).toBeEnabled());
    fireEvent.click(screen.getByRole('button', { name: 'Validate' }));
    await waitFor(() => expect(fetchMock.mock.calls.some(([u, i]) => String(u).endsWith('/validate') && (i as RequestInit | undefined)?.method === 'POST')).toBe(true));
  });

  it('C6a: HQ chooses how far the websites offer a validated simulator; an unvalidated one stays enrolled only', async () => {
    const id = '11111111-1111-4111-8111-111111111111';
    let review: { status: string; preview: string | null } = { status: 'in_review', preview: null };
    const sent: unknown[] = [];
    mockApi({
      [`/platform/simulators/${id}`]: { data: { id, code: 'CPR-S01', title: 'A cracked screen', summary: null, minutes: 5, locale: 'en', content, audio: [], programme: { code: 'cellphone-repair', title: 'Cellphone Repair' } } },
      [`/platform/simulators/${id}/review`]: () => ({ data: { ...review, by: null, at: null, open: 0, reports: [] } }),
      [`/platform/simulators/${id}/preview`]: (init?: RequestInit) => { const b = JSON.parse(String(init?.body)) as { level: string | null }; sent.push(b); review = { ...review, preview: b.level }; return { data: {} }; },
    }, hq(['content.publish']));
    const { unmount } = renderAt(`/hq/simulators/${id}`);
    expect(await screen.findByText(/Only a simulator an expert has validated/)).toBeInTheDocument();
    expect(screen.getByRole('radio', { name: 'Anyone, no sign-up' })).toBeDisabled();
    expect(screen.getByRole('radio', { name: 'Enrolled only' })).toBeChecked();
    unmount();

    review = { status: 'validated', preview: null };
    renderAt(`/hq/simulators/${id}`);
    fireEvent.click(await screen.findByRole('radio', { name: 'Anyone, no sign-up' }));
    await waitFor(() => expect(sent).toEqual([{ level: 'open' }]));
    await waitFor(() => expect(screen.getByRole('radio', { name: 'Anyone, no sign-up' })).toBeChecked());
  });

  it('providers see the gallery without any review tools', async () => {
    mockApi({ '/simulators': { data: [{ code: 'cellphone-repair', prefix: 'CPR', title: 'Cellphone Repair', simulators: [{ ...sim('11111111-1111-4111-8111-111111111111', 'CPR-S01', {}), review: undefined }] }] } },
      session({ permissions: ['catalogue.view'], navigation: nav('admin.simulators') }));
    renderAt('/admin/simulators');
    expect(await screen.findByText('Job CPR-S01')).toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Show by review status' })).toBeNull();
  });
});
