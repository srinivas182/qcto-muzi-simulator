import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { SCENE_INFO, type ScenarioContent } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';

vi.mock('../lib/webgl', () => ({ canWebGL: () => true }));
const seen: { sceneId: string; detailed: boolean }[] = [];
vi.mock('../components/sim/Scene3D', () => ({ default: (p: { sceneId: string; detailed: boolean }) => { seen.push({ sceneId: p.sceneId, detailed: p.detailed }); return <div>3D {p.sceneId}</div>; } }));

const content: ScenarioContent = { scene: 'robot-cell', pass_mark: 70, job: null, variants: [], steps: [
  { id: 'stop', type: 'tap', target: 'estop', prompt: 'Stop the robot.', hints: [], why: '', outcome: null, lesson: null, critical: true, only: [], sets: {}, wrong: [] },
] } as unknown as ScenarioContent;

async function run() {
  const { SimRunner } = await import('../components/sim/SimRunner');
  render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={() => undefined} onDone={() => undefined} onQuit={() => undefined} /></I18nProvider>);
}

describe('3D look (Simple / Detailed)', () => {
  beforeEach(() => { localStorage.clear(); seen.length = 0; });
  afterEach(() => { delete SCENE_INFO['robot-cell']!.detail_kb; });

  it('a scene with no models shows no switch, and object buttons use the scene’s own labels', async () => {
    await run();
    expect(await screen.findByText('3D robot-cell')).toBeInTheDocument();
    expect(screen.queryByRole('group', { name: '3D look' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Emergency stop' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Status lamp' })).toBeNull(); // shown only
  });

  it('with models the learner switches to Detailed, sees the download size, and it is remembered', async () => {
    SCENE_INFO['robot-cell']!.detail_kb = 240;
    localStorage.setItem('sw.dataSaver', 'off');
    await run();
    fireEvent.click(await screen.findByRole('button', { name: 'Detailed (240 KB)' }));
    expect(seen.at(-1)).toEqual({ sceneId: 'robot-cell', detailed: true });
    expect(localStorage.getItem('sw.sim.look')).toBe('detailed');
  });

  it('data saver keeps the Simple look even if Detailed was picked before', async () => {
    SCENE_INFO['robot-cell']!.detail_kb = 240;
    localStorage.setItem('sw.sim.look', 'detailed');
    await run();
    await screen.findByText('3D robot-cell');
    expect(seen.at(-1)?.detailed).toBe(false);
    expect(screen.getByRole('button', { name: 'Simple' })).toHaveAttribute('aria-pressed', 'true');
  });
});
