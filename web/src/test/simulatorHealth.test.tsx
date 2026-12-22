import { fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const good = { scene: 'pc-bench', pass_mark: 70, variants: [], job: null, steps: [{ ...base, id: 'cause', type: 'choose', prompt: 'Cause?', options: ['A', 'B'], answer: 1 }] };
// A desk job whose step asks for a button that is not on the screen: a learner would be stuck.
const broken = { scene: 'helpdesk-desk', pass_mark: 70, variants: [], job: null, steps: [{ ...base, id: 'tapit', type: 'tap', prompt: 'Tap the two-factor code.', target: 'mfa-enrol' }] };
const health = (locked: boolean) => ({ data: { locked, programmes: [{ code: 'technical-support', title: 'Technical Support', simulators: [
  { id: 's1', code: 'TS-S01', title: 'A PC won’t boot', content: good, version: 1, edited: false, reports: 0 },
  { id: 's2', code: 'TS-S33', title: 'Lost phone, new sign-in', content: broken, version: 3, edited: false, reports: 2,
    reading: ['Step "note": picking up and putting down only works on the 3D bench. On a screen, use a tap, a typed answer or a choice.'] },
] }] } });

describe('SC-1 simulator health', () => {
  it('HQ checks every live simulator, sees what a learner could not do and the open reports, and keeps simulators locked', async () => {
    let locked = true;
    const fetch = mockApi({
      '/platform/simulator-health': () => health(locked),
      '/platform/simulator-health/editing': (init?: RequestInit) => { locked = !JSON.parse(String(init?.body)).editing; return { data: { locked } }; },
    }, session({ area: 'platform', permissions: ['content.review', 'settings.manage'], navigation: nav('hq.simulators.health'), tenant: null }));
    renderAt('/hq/simulators/health');
    expect(await screen.findByText('Simulators are locked')).toBeInTheDocument();
    expect(screen.getAllByText('2 open reports')).toHaveLength(2); // the total and the simulator's own badge
    // SL-4: what a person would find hard to read or do, which the robot check can't see.
    expect(screen.getByText('1 hard to read or do')).toBeInTheDocument();
    expect(screen.getByText(/Step "note": picking up and putting down only works on the 3D bench/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Check all simulators' }));
    expect(await screen.findByText(/1 of 2 simulators have a step learners can't do/)).toBeInTheDocument();
    const ts = screen.getByRole('region', { name: 'Technical Support' });
    expect(within(ts).getByRole('link', { name: /TS-S33/ })).toHaveAttribute('href', '/hq/programmes/technical-support/scenarios/s2');
    expect(within(ts).getByText(/Step tapit/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('switch', { name: 'Allow editing simulators' }));
    expect(await screen.findByText('Simulator editing is on')).toBeInTheDocument();
    expect(fetch.mock.calls.some(([u, i]) => String(u).endsWith('/simulator-health/editing') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true);
  });

  it('SC-2: HQ plays a live simulator as a learner gets it; guided mode marks the step for the browser check', async () => {
    mockApi({ '/platform/simulator-health': () => health(true) },
      session({ area: 'platform', permissions: ['content.review'], navigation: nav('hq.simulators.health'), tenant: null }));
    renderAt('/hq/simulators/health/s1?mode=guided');
    expect(await screen.findByRole('heading', { name: /TS-S01 · A PC won’t boot/ })).toBeInTheDocument();
    expect(screen.getByText(/Simulator 1 of 2/)).toBeInTheDocument();
    const step = document.querySelector('[data-sim-step]');
    expect(step?.getAttribute('data-sim-step')).toBe('cause');
    expect(step?.getAttribute('data-sim-type')).toBe('choose');
    fireEvent.click(document.querySelector('[data-sim-right]') as HTMLElement);
    expect(await screen.findByText('Finished: every step worked.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Next simulator/ }));
    expect(await screen.findByRole('heading', { name: /TS-S33/ })).toBeInTheDocument();
  });
});
