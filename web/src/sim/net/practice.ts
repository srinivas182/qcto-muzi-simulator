/**
 * U2-4a: the steps of a network troubleshooting case, the same way the server builds a stored case's steps
 * (ScenarioContent::cleanNet), with the engine's answers; and fresh practice (a new seed, practice only).
 */
import type { NetJob, ScenarioContent, ScenarioStep } from '@simuwork/core';
import { FAULTS, generate, type NetFault } from './engine';

/** The same words as the server's NET_STEPS. */
export const NET_STEPS = {
  fault: { prompt: 'Find out what is wrong with the connection. What is the fault?', hints: ['Start with ipconfig /all: is there a cable, an address, a gateway and a DNS server?', 'Then ping step by step: the gateway, the file server by IP, then by name.'] },
  evidence: { prompt: 'Which command showed you the fault?', hints: ['Think back: which output first looked wrong?'] },
  fix: { prompt: 'Fix it at the PC.', hints: ['Most fixes are one command: ipconfig /renew, netsh interface ip set address … dhcp, netsh interface ip set dns …, or netsh wlan connect.'] },
  test: { prompt: 'Prove it works: ping the file server by name and a website by name.', hints: ['A name that answers proves DNS, the gateway and the cable all at once.'] },
  note: { prompt: 'Close the ticket: what was wrong, what you did, and how you checked it (for the user, in plain words).', hints: [] as string[] },
} as const;

export function netSteps(id: string, fault: NetFault, seed: number, outcome: string | null = null): ScenarioStep[] {
  const a = generate(fault, seed).answers;
  const step = (sid: keyof typeof NET_STEPS, answers: string[]): ScenarioStep =>
    ({ id: `${id}${sid}`, type: 'type', target: sid, prompt: NET_STEPS[sid].prompt, answers, hints: [...NET_STEPS[sid].hints], why: '', outcome, lesson: null, critical: false, only: [id], sets: {}, wrong: [] }) as ScenarioStep;
  return [step('fault', [a.fault]), step('evidence', [...a.evidence]), step('fix', ['fixed']), step('test', ['ok']), step('note', ['*'])];
}

export function practiceContent(job: NetJob, fault: NetFault = FAULTS[Math.floor(Math.random() * FAULTS.length)]!, seed = 1000 + Math.floor(Math.random() * 1_000_000)): ScenarioContent {
  return {
    scene: 'net-cli', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: netSteps('c1', fault, seed),
    net: { ticket: job.ticket, cases: [{ id: 'c1', fault, seed }] },
  } as ScenarioContent;
}
