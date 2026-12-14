import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

vi.mock('../lib/webgl', () => ({ canWebGL: () => false, canWebGL2: () => false }));

/** Sprint C1.1: the Simulator gallery. Browse every programme and play a simulator without enrolling. */
const list = { data: [
  { code: 'cellphone-repair', prefix: 'CPR', title: 'Cellphone Repair', simulators: [
    { id: 'a1', code: 'CPR-S02', title: 'A phone that won’t charge', summary: 'Test it with a USB meter.', minutes: 6, scene: 'phone-bench', kit: 'bench', variants: 2, outcomes: ['CPR-2.1', 'CPR-2.2'], reviewed_by: null },
    // P4-1/P4-2: the newer kits show in the gallery too (a kit without an icon once broke the whole page).
    { id: 'a9', code: 'CYD-L01', title: 'Morning shift: too many failed logins', summary: null, minutes: 15, scene: 'soc-logs', kit: 'logs', variants: 4, outcomes: ['CYD-PM02-PA0301'], reviewed_by: null },
  ] },
  { code: 'robotics', prefix: 'ROB', title: 'Robotics', simulators: [] },
] };
const play = { data: { id: 'a1', code: 'CPR-S02', title: 'A phone that won’t charge', summary: null, minutes: 6, locale: 'en', audio: [], programme: { code: 'cellphone-repair', title: 'Cellphone Repair' },
  content: { scene: 'phone-bench', pass_mark: 70, job: null, variants: [], steps: [
    { id: 'try', type: 'tap', target: 'phone-power', prompt: 'Try to switch it on.', hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: { 'phone-power': 'off' }, wrong: [] },
  ] } } };

describe('Simulator gallery', () => {
  it('a provider admin sees every programme, honest sign-off status, and plays a simulator with nothing saved', async () => {
    const calls = mockApi({ '/simulators': list, '/simulators/a1': play }, session({ permissions: ['catalogue.view'], navigation: nav('admin.simulators') }));
    renderAt('/admin/simulators');
    expect(await screen.findByRole('heading', { name: 'Simulator gallery' })).toBeInTheDocument();
    expect(screen.getByText('2 simulators across 1 programmes. Try any of them: nothing is saved.')).toBeInTheDocument();
    expect(screen.getAllByText('Awaiting SME sign-off')).toHaveLength(2);
    expect(screen.getByRole('link', { name: /Morning shift: too many failed logins/ })).toBeInTheDocument();
    expect(screen.getByText('No simulators published yet.')).toBeInTheDocument();
    expect(screen.getByText('2 faults')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('link', { name: /A phone that won’t charge/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'Practice' }));
    fireEvent.click(await screen.findByRole('button', { name: /Power button|phone-power|Switch/i }));
    expect(await screen.findByText('Score 100%')).toBeInTheDocument();
    expect(calls.mock.calls.some(([u]) => String(u).includes('/attempts'))).toBe(false); // nothing saved
  });
});
