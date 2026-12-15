/**
 * U2-4d: the steps of a help-desk shift, the same way the server builds a stored shift's steps
 * (ScenarioContent::cleanShift), with the engine's answers; and the content of one ticket's desk.
 */
import type { ScenarioContent, ScenarioStep, ShiftJob } from '@simuwork/core';
import type { NetFault } from '../net/engine';
import { netSteps } from '../net/practice';
import type { BuildFault } from '../netbuild/engine';
import { netBuildSteps } from '../netbuild/practice';
import type { WinFault } from '../win/engine';
import { winSteps } from '../win/practice';
import { generate, type Ticket } from './engine';

/** The same words as the server's SHIFT_STEPS. */
export const SHIFT_STEPS = {
  prio: { prompt: 'Set the priority of this ticket: who is affected (impact) and how soon they need it (urgency).', hints: ['Use the matrix: a whole team with a deadline today is P1; one person with no rush is P4.'] },
  first: { prompt: 'Which ticket do you work on first?', hints: ['The highest priority first. With the same priority, the one with less time left.'] },
  fix: { prompt: 'Work on the next ticket: open it, fix it at its desk, and get back to the queue.', hints: ['The ticket opens the desk the fault needs: the command prompt, Windows or the network.'] },
  handover: { prompt: 'Hand over the shift: what you fixed, what is still open, and anything the next person must watch.', hints: [] as string[] },
} as const;

export interface ShiftAnswers { priorities: string[]; order: string[] }

export function shiftSteps(id: string, level: 1 | 2 | 3 | 4, seed: number, outcome: string | null = null): ScenarioStep[] {
  const s = generate(level, seed);
  const step = (sid: string, kind: keyof typeof SHIFT_STEPS, answers: string[]): ScenarioStep =>
    ({ id: `${id}${sid}`, type: 'type', target: sid, prompt: SHIFT_STEPS[kind].prompt, answers, hints: [...SHIFT_STEPS[kind].hints], why: '', outcome, lesson: null, critical: false, only: [id], sets: {}, wrong: [] }) as ScenarioStep;
  return [
    ...s.tickets.map((t, k) => step(`prio${k + 1}`, 'prio', [t.priority])),
    step('first', 'first', [s.order[0]!]),
    ...s.order.map((_, j) => step(`fix${j + 1}`, 'fix', ['fixed'])),
    step('handover', 'handover', ['*']),
  ];
}

/** One ticket's desk, as a practice-sized job of its own (a single case). */
export function ticketContent(t: Ticket): ScenarioContent {
  const ticket = { text: t.text };
  const base = { pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }] };
  if (t.desk === 'net') return { ...base, scene: 'net-cli', steps: netSteps('c1', t.fault as NetFault, t.seed), net: { ticket, cases: [{ id: 'c1', fault: t.fault as NetFault, seed: t.seed }] } } as ScenarioContent;
  if (t.desk === 'win') return { ...base, scene: 'win-desk', steps: winSteps('c1', t.fault as WinFault, t.seed), win: { ticket, cases: [{ id: 'c1', fault: t.fault as WinFault, seed: t.seed }] } } as ScenarioContent;
  const k = { id: 'c1', kind: 'fix' as const, level: 3 as const, seed: t.seed, fault: t.fault as BuildFault };
  return { ...base, scene: 'net-build', steps: netBuildSteps(k), netbuild: { ticket, cases: [k] } } as ScenarioContent;
}

export function practiceContent(job: ShiftJob, level: 1 | 2 | 3 | 4 = 2, seed = 1000 + Math.floor(Math.random() * 1_000_000)): ScenarioContent {
  return {
    scene: 'helpdesk-shift', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: shiftSteps('c1', level, seed),
    shift: { ticket: job.ticket, cases: [{ id: 'c1', level, seed }] },
  } as ScenarioContent;
}
