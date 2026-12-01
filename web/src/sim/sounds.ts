/**
 * Which sounds a move makes (Sprint W2.1). Pure, so it is tested without audio.
 *
 * A right move sounds like what changed in the scene: a connector snaps, the heat pad hums, screws ratchet, the
 * screen boots. A wrong move sounds like its consequence (sparks crackle, smoke hisses) or a dull thud. Finishing
 * sounds like a pass or a fail.
 */
import type { SimEffect, SimState } from '@simuwork/core';
import type { SoundName } from './audio';

/** What a new state sounds like, for any object. */
const BY_STATE: Record<string, SoundName> = {
  on: 'click', off: 'click', connected: 'snap', disconnected: 'snap', plugged: 'snap', unplugged: 'snap',
  lifted: 'whoosh', open: 'whoosh', closed: 'place', pulled: 'whoosh', out: 'place', in: 'place', bin: 'place',
  tray: 'ratchet', full: 'place', ok: 'boot', used: 'whoosh', marked: 'crackle', smoking: 'hiss',
};

/** Objects whose sound is their own, whatever the state. */
const BY_OBJECT: Record<string, Partial<Record<string, SoundName>>> = {
  'heat-pad': { on: 'hum', off: 'click' },
  'screw-short': { in: 'ratchet', tray: 'ratchet' },
  'screw-long': { in: 'ratchet', tray: 'ratchet' },
  display: { ok: 'boot', logo: 'boot', off: 'click', black: 'click' },
  strap: { on: 'snap' },
};

const BY_EFFECT: Record<SimEffect, SoundName | null> = { none: 'thud', spark: 'crackle', static: 'static', beep: 'beep', smoke: 'hiss', customer: 'thud' };

const changed = (a: Record<string, string>, b: Record<string, string>) => Object.keys(b).filter((k) => a[k] !== b[k]);

/** The sounds for going from one state of a run to the next: at most two, never repeated. */
export function soundsFor(prev: SimState, next: SimState): SoundName[] {
  if (next.events.length === prev.events.length && next.holding === prev.holding) return [];
  const out: SoundName[] = [];
  if (next.feedback?.kind === 'wrong' && next.events.length > prev.events.length) {
    out.push(BY_EFFECT[next.feedback.effect] ?? 'thud');
  } else {
    if (next.holding && next.holding !== prev.holding) out.push('pick');
    for (const id of changed(prev.scene, next.scene)) {
      const state = next.scene[id]!;
      const s = BY_OBJECT[id]?.[state] ?? BY_STATE[state] ?? 'click';
      if (!out.includes(s)) out.push(s);
    }
    if (out.length === 0 && next.events.length > prev.events.length) out.push('tick'); // a right answer that changes nothing visible
  }
  if (next.done && !prev.done) out.push(next.critical ? 'fail' : 'chime');
  return out.slice(0, 3);
}

/** A buzz for a wrong move: longer when the step it happened on is a safety step. */
export function buzzFor(prev: SimState, next: SimState): 'short' | 'long' | null {
  if (next.feedback?.kind !== 'wrong' || next.events.length === prev.events.length) return null;
  return prev.steps[prev.step]?.critical ? 'long' : 'short';
}
