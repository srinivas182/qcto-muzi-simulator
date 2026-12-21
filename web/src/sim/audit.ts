import { SCENES, simReducer, startRun, stepsFor, touchableIn, type ScenarioContent, type SimState } from '@simuwork/core';
import { DESK_SCENES } from './desk/scenes';
import { resolve, type Block } from './desk/kit';

/**
 * Srini, 21 Dec 2026: "cross check all simulators … so the team can validate them topic by topic". Plays every
 * simulator's guided path, for every variant, with the right move at each step, and reports any step a learner
 * could not do: a target that is not in the scene, one that is hidden at that moment, or a step that does not move on.
 */
export interface AuditProblem { variant: string | null; step: string; problem: string }

function deskTarget(sceneId: string, id: string, state: Record<string, string>): string | null {
  const scene = DESK_SCENES[sceneId];
  if (!scene) return null; // not a desk: other checks apply
  for (const app of scene.apps) {
    for (const b of app.blocks as Block[]) {
      const blockHidden = resolve(b, state).hidden;
      const ids: { id: string; el: object }[] = [];
      if ('id' in b && b.id) ids.push({ id: b.id, el: b });
      if (b.kind === 'buttons') for (const it of b.items) ids.push({ id: it.id, el: it });
      if (b.kind === 'list') for (const r of b.rows) if (r.id) ids.push({ id: r.id, el: r });
      if (b.kind === 'grid') for (const row of b.rows) for (const c of row) if (typeof c !== 'string') ids.push({ id: c.id, el: {} });
      const hit = ids.find((x) => x.id === id);
      if (!hit) continue;
      if (blockHidden || resolve(hit.el as never, state).hidden) return `"${id}" is hidden at this point (in ${app.title})`;
      return 'ok';
    }
  }
  return `"${id}" is not on the ${sceneId} screen`;
}

/** Desks with their own screens (Windows, network, logs…) check their own targets; only the plain scene kinds are checked here. */
function ownDesk(c: ScenarioContent): boolean {
  const x = c as unknown as Record<string, unknown>;
  return c.scene === 'code-workbench' || ['win', 'net', 'netbuild', 'soc', 'safety', 'shift', 'biz', 'git', 'code', 'workbench', 'review'].some((k) => x[k] !== undefined && x[k] !== null);
}

/** What stops the learner on the current step (a target missing or hidden), or null when it can be done. */
export function stepProblem(content: ScenarioContent, s: SimState): string | null {
  const step = s.steps[s.step];
  if (!step || s.done || ownDesk(content) || (step.type !== 'tap' && step.type !== 'type' && step.type !== 'place')) return null;
  const desk = deskTarget(content.scene, step.target, s.scene);
  if (desk !== null) return desk === 'ok' ? null : desk;
  if (SCENES[content.scene] && !touchableIn(content.scene).includes(step.target) && !(step.target in (SCENES[content.scene] ?? {}))) return `"${step.target}" is not in the ${content.scene} scene`;
  return null;
}

export function auditScenario(content: ScenarioContent): AuditProblem[] {
  const problems: AuditProblem[] = [];
  const variants = content.variants?.length ? content.variants.map((v) => v.id) : [null];
  for (const variant of variants) {
    let s: SimState = startRun(content, 'practice', variant);
    const steps = stepsFor(content, variant);
    if (steps.length === 0) problems.push({ variant, step: '-', problem: 'This variant has no steps.' });
    for (let guard = 0; guard < steps.length + 2 && !s.done; guard++) {
      const step = s.steps[s.step]!;
      const at = s.step;
      const stuck = stepProblem(content, s);
      if (stuck) problems.push({ variant, step: step.id, problem: stuck });
      const t = guard * 1000;
      if (step.type === 'tap') s = simReducer(s, { type: 'tap', object: step.target, t });
      else if (step.type === 'choose') s = simReducer(s, { type: 'choose', index: step.answer, t });
      else if (step.type === 'type') s = simReducer(s, { type: 'type', object: step.target, text: step.answers.includes('*') ? 'I checked the cause and fixed it properly.' : step.answers[0] ?? '', t });
      else if (step.type === 'place') { s = simReducer(s, { type: 'tap', object: step.target, t }); s = simReducer(s, { type: 'tap', object: step.slot, t: t + 1 }); }
      else { problems.push({ variant, step: (step as { id: string }).id, problem: 'unknown step type' }); break; }
      s = simReducer(s, { type: 'dismiss' });
      if (!s.done && s.step === at) { problems.push({ variant, step: step.id, problem: 'the right move does not move the job on' }); break; }
    }
  }
  return problems;
}
