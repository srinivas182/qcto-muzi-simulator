/**
 * SL-1 (Srini, 22 Dec 2026: "learners will laugh at us … we cannot make it so much complicated"): the shared rules
 * that make every simulator understandable for a learner who struggles with reading, on the web and in the app.
 *
 * - What to do next is said for the kind of thing on screen: you type into a note box, you never "pick it up".
 * - A note box or command prompt that a step asks you to "tap" or "use" is done by typing into it.
 * - A typed answer that is nearly right says exactly what to change (a missing command word, a typo, an extra word).
 */
import type { ScenarioStep, SimAction } from './scenario';
import { normaliseTyped } from './scenario';

/**
 * The boxes a learner types into, per desk scene (note boxes, command prompts, spreadsheet cells, code lines).
 * web/src/test/simple.test.ts checks this list against the desk screens, so it cannot drift.
 */
export const DESK_INPUTS: Record<string, readonly string[]> = {
  'code-desk': ['vat-code'],
  'flight-desk': ['plan'],
  'office-desk': ['mail-body', 'cell-b6'],
  'helpdesk-desk': ['ticket-note', 'term'],
  'soc-desk': ['incident-note', 'term'],
  'agent-desk': ['crm-search', 'wrap-note'],
  'analyst-desk': ['cell-total', 'cell-lookup'],
  'dev-desk': ['code-line', 'term'],
  'founder-desk': ['cell-breakeven'],
};

export function isInput(scene: string, id: string): boolean {
  return DESK_INPUTS[scene]?.includes(id) ?? false;
}

/** A guide line as a message key and its values (each app translates it). */
export interface GuideLine { key: 'sim.guide.tap' | 'sim.guide.pick' | 'sim.guide.put' | 'sim.guide.typeThis' | 'sim.guide.writeIn' | 'sim.guide.choose'; values: Record<string, string> }

/**
 * What to do next, in plain words. `name` gives an object's label. On a screen, a box you type into is never "picked
 * up" or "tapped": the line says to type in it (SL-1: "Pick up the ticket work note" confused even HQ).
 */
export function guideLine(scene: string, step: ScenarioStep, holding: string | null, name: (id: string) => string): GuideLine {
  if (step.type === 'choose') return { key: 'sim.guide.choose', values: {} };
  if (step.type === 'type') {
    const answer = step.answers[0] ?? '';
    return answer === '*' || answer === '' ? { key: 'sim.guide.writeIn', values: { name: name(step.target) } } : { key: 'sim.guide.typeThis', values: { text: answer, name: name(step.target) } };
  }
  if (step.type === 'tap') return isInput(scene, step.target) ? { key: 'sim.guide.writeIn', values: { name: name(step.target) } } : { key: 'sim.guide.tap', values: { name: name(step.target) } };
  if (isInput(scene, step.target)) return { key: 'sim.guide.writeIn', values: { name: name(step.target) } };
  if (isInput(scene, step.slot)) return { key: 'sim.guide.writeIn', values: { name: name(step.slot) } };
  return holding === step.target ? { key: 'sim.guide.put', values: { name: name(step.slot) } } : { key: 'sim.guide.pick', values: { name: name(step.target) } };
}

/** The object to outline for the current step (the box to type into, the part to pick up, or where it goes). */
export function guideTarget(scene: string, step: ScenarioStep, holding: string | null): string | null {
  if (step.type === 'choose') return null;
  if (step.type === 'place') {
    if (isInput(scene, step.target)) return step.target;
    if (isInput(scene, step.slot)) return step.slot;
    return holding === step.target ? step.slot : step.target;
  }
  return step.target;
}

/**
 * The moves that text typed into a box stands for. A "type" step takes the text as it is. A step that asks to tap
 * or use a note box or command prompt (older and AI-built content) is done by writing in it: the text becomes the
 * tap (or the pick-up and the put), so the server scores it exactly as before.
 */
export function typedMoves(scene: string, step: ScenarioStep | undefined, object: string, text: string, t: number): SimAction[] {
  if (step && text.trim() !== '' && isInput(scene, object)) {
    if (step.type === 'tap' && step.target === object) return [{ type: 'tap', object, t }];
    if (step.type === 'place' && (step.target === object || step.slot === object)) return [{ type: 'tap', object: step.target, t }, { type: 'tap', object: step.slot, t }];
  }
  return [{ type: 'type', object, text, t }];
}

/** Advice for a typed answer that is not right, as a message key and its values; null when nothing specific helps. */
export interface TypedAdvice { key: 'sim.near.missingStart' | 'sim.near.missingEnd' | 'sim.near.extra' | 'sim.near.spelling' | 'sim.near.order' | 'sim.near.empty'; values: Record<string, string> }

function distance(a: string, b: string): number {
  if (Math.abs(a.length - b.length) > 3) return 9;
  const d = Array.from({ length: b.length + 1 }, (_, i) => i);
  for (let i = 1; i <= a.length; i++) {
    let prev = d[0]!;
    d[0] = i;
    for (let j = 1; j <= b.length; j++) {
      const cur = d[j]!;
      d[j] = Math.min(d[j]! + 1, d[j - 1]! + 1, prev + (a[i - 1] === b[j - 1] ? 0 : 1));
      prev = cur;
    }
  }
  return d[b.length]!;
}

/**
 * What to change in a typed answer that is nearly right. Compared without case or extra spaces, like scoring.
 * "10.20.4.1" for "ping 10.20.4.1" → the command word is missing; "pign 10.20.4.1" → check the spelling of "pign".
 */
export function typedAdvice(typed: string, answers: readonly string[]): TypedAdvice | null {
  const got = normaliseTyped(typed);
  if (got === '') return { key: 'sim.near.empty', values: {} };
  const options = answers.filter((a) => a !== '*').map((a) => ({ raw: a.trim(), n: normaliseTyped(a) }));
  for (const a of options) {
    if (a.n === got) return null;
    const want = a.n.split(' ');
    const have = got.split(' ');
    if (want.length > have.length && a.n.endsWith(` ${got}`)) return { key: 'sim.near.missingStart', values: { typed: typed.trim(), word: a.raw.split(/\s+/).slice(0, want.length - have.length).join(' '), answer: a.raw } };
    if (want.length > have.length && a.n.startsWith(`${got} `)) return { key: 'sim.near.missingEnd', values: { typed: typed.trim(), answer: a.raw } };
    if (have.length > want.length && (got.startsWith(`${a.n} `) || got.endsWith(` ${a.n}`))) return { key: 'sim.near.extra', values: { typed: typed.trim(), answer: a.raw } };
    if (have.length === want.length && have.length > 1 && [...have].sort().join(' ') === [...want].sort().join(' ')) return { key: 'sim.near.order', values: { answer: a.raw } };
    if (have.length === want.length) {
      const off = have.map((w, i) => (w === want[i] ? 0 : distance(w, want[i]!)));
      const wrong = off.filter((x) => x > 0);
      if (wrong.length === 1 && wrong[0]! <= 2) return { key: 'sim.near.spelling', values: { word: typed.trim().split(/\s+/)[off.findIndex((x) => x > 0)] ?? '', answer: a.raw } };
    }
  }
  return null;
}

/**
 * The terminal's reply to a command it does not know (desk command prompts): the right command when the learner
 * left out the command word or mistyped it, else a plain "not a command" line. Null when the command is known.
 */
export function commandAdvice(commands: readonly string[], typed: string): string | null {
  const got = normaliseTyped(typed);
  if (commands.some((c) => normaliseTyped(c) === got)) return null;
  const close = commands.find((c) => { const n = normaliseTyped(c); return n.endsWith(` ${got}`) || (n.split(' ').length === got.split(' ').length && distance(n, got) <= 2); });
  return close ?? '';
}
