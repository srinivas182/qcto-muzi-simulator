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

async function run() {
  const { SimRunner } = await import('../components/sim/SimRunner');
  render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={() => undefined} onDone={() => undefined} onQuit={() => undefined} /></I18nProvider>);
}

describe('3D look (Simple / Standard / Detailed, W1.1)', () => {
  beforeEach(() => { localStorage.clear(); seen.length = 0; });
  afterEach(() => { delete SCENE_INFO['robot-cell']!.detail_kb; });

  it('starts realistic (Standard) with data saver on, offers Simple and Standard, and keeps the scene’s object buttons', async () => {
    await run();
    expect(await screen.findByText('3D robot-cell standard')).toBeInTheDocument();
    const look = screen.getByRole('group', { name: '3D look' });
    expect(look).toHaveTextContent('Simple');
    expect(look).toHaveTextContent('Standard');
    expect(look).not.toHaveTextContent('Detailed'); // no models in this scene
    expect(screen.getByRole('button', { name: 'Standard' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Emergency stop' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Status lamp' })).toBeNull(); // shown only
  });

  it('with models and data saver off, the learner picks Detailed, sees the download size, and it is remembered', async () => {
    SCENE_INFO['robot-cell']!.detail_kb = 240;
    localStorage.setItem('sw.dataSaver', 'off');
    await run();
    fireEvent.click(await screen.findByRole('button', { name: 'Detailed (240 KB)' }));
    expect(seen.at(-1)).toMatchObject({ sceneId: 'robot-cell', quality: 'detailed' });
    expect(localStorage.getItem('sw.sim.look')).toBe('detailed');
  });

  it('data saver holds back the Detailed download even if it was picked before', async () => {
    SCENE_INFO['robot-cell']!.detail_kb = 240;
    localStorage.setItem('sw.sim.look', 'detailed');
    await run();
    await screen.findByText('3D robot-cell standard');
    expect(screen.getByRole('button', { name: 'Standard' })).toHaveAttribute('aria-pressed', 'true');
  });

  it('on auto, a phone that cannot keep up steps down to Simple and says so; a look the learner picked is kept', async () => {
    await run();
    await screen.findByText('3D robot-cell standard');
    act(() => seen.at(-1)!.onFrames!(Array(24).fill(80)));
    expect(await screen.findByText('3D robot-cell simple')).toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('simpler look');

    fireEvent.click(screen.getByRole('button', { name: 'Standard' }));
    await screen.findByText('3D robot-cell standard');
    act(() => seen.at(-1)!.onFrames!(Array(24).fill(80)));
    expect(screen.getByText('3D robot-cell standard')).toBeInTheDocument();
    expect(localStorage.getItem('sw.sim.look')).toBe('standard');
  });

  it('Look closer: the next tap zooms instead of acting; Back to the bench returns', async () => {
    await run();
    await screen.findByText('3D robot-cell standard');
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
