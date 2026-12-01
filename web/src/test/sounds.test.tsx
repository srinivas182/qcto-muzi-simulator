import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { simReducer, startRun, type ScenarioContent, type ScenarioStep } from '@simuwork/core';
import { I18nProvider } from '../lib/i18n';
import { buzzFor, soundsFor } from '../sim/sounds';

const played: string[][] = [];
const buzzed: boolean[] = [];
vi.mock('../sim/audio', () => ({ play: (n: string[]) => { played.push(n); }, buzz: (serious: boolean) => { buzzed.push(serious); } }));
vi.mock('../lib/webgl', () => ({ canWebGL: () => false, canWebGL2: () => false }));

const step = (s: Partial<ScenarioStep>): ScenarioStep => ({ id: 'x', type: 'tap', target: '', prompt: 'Do it.', hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [], ...s } as ScenarioStep);
const content = {
  scene: 'phone-bench', pass_mark: 70, job: null, variants: [], steps: [
    step({ id: 'heat', target: 'heat-pad', sets: { 'heat-pad': 'on' } }),
    step({ id: 'plug', target: 'battery-plug', critical: true, sets: { 'battery-plug': 'disconnected' }, wrong: [{ on: 'flex-display', effect: 'spark', message: 'Short!' }] }),
    step({ id: 'fit', type: 'place', target: 'screen-new', slot: 'flex-display', sets: { 'screen-new': 'connected' } }),
    step({ id: 'test', target: 'phone-power', sets: { display: 'ok' } }),
  ],
} as unknown as ScenarioContent;

describe('workshop sounds (W2.1)', () => {
  beforeEach(() => { localStorage.clear(); played.length = 0; buzzed.length = 0; });

  it('each move sounds like what it changed; a mistake like its consequence; finishing like a pass', () => {
    let s = startRun(content, 'practice');
    const go = (a: Parameters<typeof simReducer>[1]) => { const prev = s; s = simReducer(s, a); return { sounds: soundsFor(prev, s), buzz: buzzFor(prev, s) }; };
    expect(go({ type: 'tap', object: 'heat-pad', t: 1 }).sounds).toEqual(['hum']);
    expect(go({ type: 'tap', object: 'flex-display', t: 2 })).toEqual({ sounds: ['crackle'], buzz: 'long' }); // a safety step
    expect(go({ type: 'tap', object: 'battery-plug', t: 3 }).sounds).toEqual(['snap']);
    expect(go({ type: 'tap', object: 'screen-new', t: 4 }).sounds).toEqual(['pick']);
    expect(go({ type: 'tap', object: 'flex-display', t: 5 }).sounds).toEqual(['snap']); // the new screen clicks into its connector
    expect(go({ type: 'tap', object: 'phone-power', t: 6 }).sounds).toEqual(['boot', 'fail']); // the safety mistake earlier fails the run

    // The same job done cleanly ends with the chime.
    s = startRun(content, 'practice');
    for (const o of ['heat-pad', 'battery-plug', 'screen-new', 'flex-display']) go({ type: 'tap', object: o, t: 1 });
    expect(go({ type: 'tap', object: 'phone-power', t: 2 }).sounds).toEqual(['boot', 'chime']);
  });

  it('a wrong move on an ordinary step gives a short buzz and a dull thud when it has no effect', () => {
    const c = { ...content, steps: [step({ id: 'a', target: 'heat-pad', sets: {} }), step({ id: 'b', target: 'strap' })] } as unknown as ScenarioContent;
    const s = startRun(c, 'practice');
    const next = simReducer(s, { type: 'tap', object: 'spudger', t: 1 });
    expect(soundsFor(s, next)).toEqual(['thud']);
    expect(buzzFor(s, next)).toBe('short');
    expect(soundsFor(next, next)).toEqual([]); // nothing happened, nothing plays
  });

  it('plays as the learner works, and the switch turns sounds and buzzes off, remembered', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={() => undefined} onDone={() => undefined} onQuit={() => undefined} /></I18nProvider>);
    fireEvent.click(await screen.findByRole('button', { name: /^Heat pad/ }));
    expect(played).toEqual([['hum']]);
    fireEvent.click(screen.getByRole('button', { name: 'Workshop sounds on' }));
    expect(localStorage.getItem('sw.sim.sound')).toBe('off');
    fireEvent.click(screen.getByRole('button', { name: /^Display connector/ }));
    expect(played).toHaveLength(1);
    expect(buzzed).toEqual([]);
    expect(screen.getByRole('button', { name: 'Workshop sounds off' })).toHaveAttribute('aria-pressed', 'false');
  });

  it('each part says its own state in plain words: a working phone screen is "Working", a screw hole has its screw in', async () => {
    const { SimRunner } = await import('../components/sim/SimRunner');
    render(<I18nProvider><SimRunner content={content} mode="practice" customer={null} onMove={() => undefined} onDone={() => undefined} onQuit={() => undefined} /></I18nProvider>);
    expect(await screen.findByRole('button', { name: /^Screw hole over the board\s*Screw in$/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /^Battery connector\s*Connected$/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /^Screw mat\s*Empty$/ })).toBeInTheDocument();
  });
});
