import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { SCENE_INFO, type ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';

vi.mock('../lib/webgl', () => ({ canWebGL: () => true, canWebGL2: () => true }));
type Seen = { sceneId: string; quality: string; onFrames?: (ms: number[]) => void; closer?: boolean; focusBack?: number; onFocus?: (id: string | null) => void };
const seen: Seen[] = [];
vi.mock('../components/sim/Scene3D', () => ({ default: (p: Seen) => { seen.push(p); return <div>3D {p.sceneId} {p.quality}</div>; } }));

const content: ScenarioContent = { scene: 'robot-cell', pass_mark: 70, job: null, variants: [], steps: [
  { id: 'stop', type: 'tap', target: 'estop', prompt: 'Stop the robot.', hints: [], why: '', outcome: null, lesson: null, critical: true, only: [], sets: {}, wrong: [] },
] } as unknown as ScenarioContent;

const openLooks = () => fireEvent.click(screen.getByRole('button', { name: /^Look: / }));

async function run() {
  const { SimRunner } = await import('../components/sim/SimRunner');
  render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={() => undefined} onDone={() => undefined} onQuit={() => undefined} /></I18nProvider>);
}

describe('3D look (No 3D / Simple / Standard / Detailed / Cinematic, W1.1 and C1.1)', () => {
  beforeEach(() => { localStorage.clear(); seen.length = 0; });
  afterEach(() => { delete SCENE_INFO['robot-cell']!.detail_kb; });

  it('C2: starts on Cinematic with data saver on, previews every look with its data cost, and keeps the object buttons', async () => {
    await run();
    expect(await screen.findByText('3D robot-cell cinematic')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Look: Cinematic' })).toHaveAttribute('aria-expanded', 'false');
    openLooks();
    const look = screen.getByRole('group', { name: '3D look' });
    expect([...look.querySelectorAll('button')].map((b) => b.getAttribute('aria-label'))).toEqual(['No 3D', 'Simple', 'Standard', 'Cinematic']); // no models here: no Detailed
    expect(look).toHaveTextContent('Big buttons. Works on any phone, any signal.');
    expect(look).not.toHaveTextContent('KB download'); // nothing here downloads anything
    expect(screen.getByRole('button', { name: 'Cinematic' })).toHaveAttribute('aria-pressed', 'true');
    // W10: in 3D the bench comes first; the parts list is one tap away (and remembered).
    expect(screen.queryByRole('button', { name: 'Emergency stop' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'List of parts' }));
    expect(screen.getByRole('button', { name: 'Emergency stop' })).toBeInTheDocument();
    expect(localStorage.getItem('sw.sim.parts')).toBe('open');
    expect(screen.queryByRole('button', { name: 'Status lamp' })).toBeNull(); // shown only
  });

  it('with models and data saver off, the learner picks Detailed, sees the download size, and it is remembered', async () => {
    SCENE_INFO['robot-cell']!.detail_kb = 240;
    localStorage.setItem('sw.dataSaver', 'off');
    await run();
    await screen.findByText('3D robot-cell cinematic');
    openLooks();
    expect(screen.getByRole('button', { name: 'Detailed' })).toHaveTextContent('+240 KB download');
    fireEvent.click(screen.getByRole('button', { name: 'Detailed' }));
    expect(seen.at(-1)).toMatchObject({ sceneId: 'robot-cell', quality: 'detailed' });
    expect(localStorage.getItem('sw.sim.look')).toBe('detailed');
    expect(screen.queryByRole('group', { name: '3D look' })).toBeNull(); // the picker closes after a choice
  });

  it('Cinematic is chosen like any look; No 3D switches to big buttons and back', async () => {
    await run();
    await screen.findByText('3D robot-cell cinematic');
    openLooks();
    fireEvent.click(screen.getByRole('button', { name: 'Simple' }));
    expect(await screen.findByText('3D robot-cell simple')).toBeInTheDocument();
    openLooks();
    fireEvent.click(screen.getByRole('button', { name: 'Cinematic' }));
    expect(await screen.findByText('3D robot-cell cinematic')).toBeInTheDocument();
    openLooks();
    fireEvent.click(screen.getByRole('button', { name: 'No 3D' }));
    expect(screen.queryByText(/^3D robot-cell/)).toBeNull();
    expect(screen.getByRole('button', { name: 'Look: No 3D' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Emergency stop/ })).toBeInTheDocument();
  });

  it('data saver holds back the Detailed download even if it was picked before', async () => {
    SCENE_INFO['robot-cell']!.detail_kb = 240;
    localStorage.setItem('sw.sim.look', 'detailed');
    await run();
    await screen.findByText('3D robot-cell standard');
    openLooks();
    expect(screen.getByRole('button', { name: 'Standard' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('on auto, a phone that cannot keep up steps down (Cinematic, Standard, Simple) and says so; a look the learner picked is kept', async () => {
    await run();
    await screen.findByText('3D robot-cell cinematic');
    act(() => seen.at(-1)!.onFrames!(Array(24).fill(80)));
    expect(await screen.findByText('3D robot-cell standard')).toBeInTheDocument();
    act(() => seen.at(-1)!.onFrames!(Array(24).fill(80)));
    expect(await screen.findByText('3D robot-cell simple')).toBeInTheDocument();
    expect(screen.getByText(/simpler look/)).toBeInTheDocument();

    openLooks();
    fireEvent.click(screen.getByRole('button', { name: 'Standard' }));
    await screen.findByText('3D robot-cell standard');
    act(() => seen.at(-1)!.onFrames!(Array(24).fill(80)));
    expect(screen.getByText('3D robot-cell standard')).toBeInTheDocument();
    expect(localStorage.getItem('sw.sim.look')).toBe('standard');
  });

  it('Look closer: the next tap zooms instead of acting; Back to the bench returns', async () => {
    await run();
    await screen.findByText('3D robot-cell cinematic');
    fireEvent.click(screen.getByRole('button', { name: 'Look closer' }));
    expect(seen.at(-1)?.closer).toBe(true);
    expect(screen.getByText('Tap a part to zoom in.')).toBeInTheDocument();
    act(() => seen.at(-1)!.onFocus!('pendant'));
    expect(seen.at(-1)?.closer).toBe(false);
    const before = seen.at(-1)?.focusBack ?? 0;
    fireEvent.click(screen.getByRole('button', { name: 'Back to the bench' }));
    expect(seen.at(-1)?.focusBack).toBe(before + 1);
    act(() => seen.at(-1)!.onFocus!(null));
    expect(screen.getByRole('button', { name: 'Look closer' })).toHaveAttribute('aria-pressed', 'false');
  });
});
