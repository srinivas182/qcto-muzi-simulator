import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it, vi } from 'vitest';
import { bestLook, summary, type Measured } from '../sim/phoneCheck';
import { I18nProvider } from '../lib/i18n';

// Each look reports fixed frame times: Simple 60 fps, Standard 40, Detailed 20 (too slow).
// Detailed also loads its models, through a stubbed glTF loader.
vi.mock('three/examples/jsm/loaders/GLTFLoader.js', () => ({ GLTFLoader: class { setMeshoptDecoder() { return this; } async loadAsync() { return { scene: {} }; } } }));
vi.mock('three/examples/jsm/libs/meshopt_decoder.module.js', () => ({ MeshoptDecoder: {} }));
vi.mock('../sim/view', () => ({
  SceneView: class {
    constructor(_c: unknown, _d: unknown, _t: unknown, o: { quality: string; onFrames: (ms: number[]) => void; loadModel?: (url: string) => Promise<unknown> }) {
      const ms = o.quality === 'simple' ? 16.7 : o.quality === 'standard' ? 25 : 50;
      void o.loadModel?.('/scenes/models/x.glb');
      queueMicrotask(() => o.onFrames(Array(24).fill(ms)));
    }
    apply() {}
    dispose() {}
  },
}));

const r = (scene: string, quality: Measured['quality'], fps: number): Measured => ({ scene, quality, fps, startMs: 400 });

describe('phone check (W1.5)', () => {
  it('the best look is the highest that stays smooth (25 fps or more), else Simple', () => {
    const results = [r('a', 'simple', 60), r('a', 'standard', 31), r('a', 'detailed', 18), r('b', 'simple', 40), r('b', 'standard', 12)];
    expect(bestLook(results, 'a')).toBe('standard');
    expect(bestLook(results, 'b')).toBe('simple');
    expect(bestLook([r('c', 'simple', 10)], 'c')).toBe('simple');
  });

  it('the shareable summary names the device and one line per scene, with nothing personal', () => {
    const text = summary({ model: 'SM-A055F', screen: '720×1600', cores: 8, memoryGb: 4, gpu: 'Mali-G52', network: '4g' },
      [r('phone-bench', 'simple', 60), { ...r('phone-bench', 'detailed', 28), modelsMs: 1400 }], new Date('2026-12-01T10:00:00Z'));
    expect(text).toContain('Phone: SM-A055F · screen 720×1600 · 8 cores · 4 GB · 4g');
    expect(text).toContain('phone-bench: simple 60 fps, detailed 28 fps (+1.4 s models) → best: detailed');
  });

  it('runs every 3D scene in each look, marks the best, and offers the result to share', async () => {
    const PhoneCheck = (await import('../pages/public/PhoneCheck')).default;
    render(<I18nProvider><MemoryRouter><PhoneCheck /></MemoryRouter></I18nProvider>);
    fireEvent.click(screen.getByRole('button', { name: 'Check this phone' }));
    expect(await screen.findByText(/Done\. Send the result/, undefined, { timeout: 5000 })).toBeInTheDocument();
    const text = screen.getByText(/SimuWork phone check/).textContent ?? '';
    for (const scene of ['pc-bench', 'laptop-bench', 'phone-bench', 'robot-cell', 'drone-bench']) expect(text).toContain(`${scene}:`);
    expect(text).toMatch(/phone-bench: simple 60 fps, standard 40 fps, detailed 20 fps \(\+\d\.\d s models\)/);
    expect(text).toContain('→ best: standard');
    expect(screen.getByRole('link', { name: 'Share on WhatsApp' }).getAttribute('href')).toMatch(/^https:\/\/wa\.me\/\?text=SimuWork/);
  });
});
