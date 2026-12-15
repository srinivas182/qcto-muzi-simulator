/**
 * U2-4e: the steps of a workshop safety and maintenance case, the same way the server builds a stored case's steps
 * (ScenarioContent::cleanSafety); each is checked by the engine on the device.
 */
import type { SafetyJob, ScenarioContent, ScenarioStep } from '@simuwork/core';

/** The same words as the server's SAFETY_STEPS. */
export const SAFETY_STEPS = {
  spot: { prompt: 'Walk the workshop: tap every hazard you see.', hints: ['Look for electricity, heat, liquids, batteries, blocked routes and things that can fall.', 'Some things are fine: a sealed first-aid kit, a labelled e-waste bin, a mat that is earthed.'] },
  act: { prompt: 'Make each hazard safe: choose the right action.', hints: ['Remove the danger at its source, and report what you can\'t fix yourself.'] },
  maint: { prompt: 'Do the maintenance job: tap the steps in the right order.', hints: ['Power off and unplug always comes first. Test always comes last.'] },
  log: { prompt: 'Write the maintenance and safety log: what you found, what you did, and what still needs someone else.', hints: [] as string[] },
} as const;

export function safetySteps(id: string, outcome: string | null = null): ScenarioStep[] {
  const step = (sid: keyof typeof SAFETY_STEPS, answers: string[], critical = false): ScenarioStep =>
    ({ id: `${id}${sid}`, type: 'type', target: sid, prompt: SAFETY_STEPS[sid].prompt, answers, hints: [...SAFETY_STEPS[sid].hints], why: '', outcome, lesson: null, critical, only: [id], sets: {}, wrong: [] }) as ScenarioStep;
  return [step('spot', ['found']), step('act', ['safe'], true), step('maint', ['done']), step('log', ['*'])];
}

export function practiceContent(job: SafetyJob, level: 1 | 2 | 3 | 4 = 2, seed = 1000 + Math.floor(Math.random() * 1_000_000)): ScenarioContent {
  return {
    scene: 'safety-walk', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: safetySteps('c1'), safety: { ticket: job.ticket, cases: [{ id: 'c1', level, seed }] },
  } as ScenarioContent;
}
