/**
 * U2-4c: the steps of a Windows fix-it case, the same way the server builds a stored case's steps
 * (ScenarioContent::cleanWin), with the engine's answers; and fresh practice (a new seed, practice only).
 */
import type { ScenarioContent, ScenarioStep, WinJob } from '@simuwork/core';
import { generate, WIN_FAULTS, type WinFault } from './engine';

/** The same words as the server's WIN_STEPS. */
export const WIN_STEPS = {
  fault: { prompt: 'Find out what is wrong with this PC. What is the fault?', hints: ['Listen to the ticket, then look: Event Viewer shows errors; Device Manager, Services and Task Manager show the rest.'] },
  evidence: { prompt: 'Which tool showed you the fault?', hints: ['Which window first showed something wrong?'] },
  fix: { prompt: 'Fix it, safely.', hints: ['Change only what is broken. Never end Windows system processes, switch off the antivirus or delete the user\'s files.'] },
  verify: { prompt: 'Check that it works for the user.', hints: ['Use the check button: it tests what the user needed.'] },
  note: { prompt: 'Close the ticket: what was wrong, what you did, and how you checked it (in plain words for the user).', hints: [] as string[] },
} as const;

export function winSteps(id: string, fault: WinFault, seed: number, outcome: string | null = null): ScenarioStep[] {
  const a = generate(fault, seed).answers;
  const step = (sid: keyof typeof WIN_STEPS, answers: string[], critical = false): ScenarioStep =>
    ({ id: `${id}${sid}`, type: 'type', target: sid, prompt: WIN_STEPS[sid].prompt, answers, hints: [...WIN_STEPS[sid].hints], why: '', outcome, lesson: null, critical, only: [id], sets: {}, wrong: [] }) as ScenarioStep;
  return [step('fault', [a.fault]), step('evidence', [...a.evidence]), step('fix', ['fixed'], true), step('verify', ['ok']), step('note', ['*'])];
}

export function practiceContent(job: WinJob, fault: WinFault = WIN_FAULTS[Math.floor(Math.random() * WIN_FAULTS.length)]!, seed = 1000 + Math.floor(Math.random() * 1_000_000)): ScenarioContent {
  return {
    scene: 'win-desk', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: winSteps('c1', fault, seed),
    win: { ticket: job.ticket, cases: [{ id: 'c1', fault, seed }] },
  } as ScenarioContent;
}
