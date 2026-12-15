/**
 * U2-4b: the steps of a network builder case, the same way the server builds a stored case's steps
 * (ScenarioContent::cleanNetBuild), with the engine's answers.
 */
import type { NetBuildJob, ScenarioStep } from '@simuwork/core';
import { generate } from './engine';

type Case = NetBuildJob['cases'][number];

/** The same words as the server's NETBUILD_STEPS. */
export const NETBUILD_STEPS = {
  connect: { prompt: 'Cable the office: every device to a switch, the switches to the router.', hints: ['Tap a device, then "Cable from here", then the device to plug it into.', 'Laptops and phones use the Wi-Fi: cable the access point instead.'] },
  address: { prompt: 'Give everyone an address: switch on DHCP, give the printer and server fixed addresses outside the DHCP range, and put the laptops on the right Wi-Fi.', hints: ['Tap the router to switch DHCP on. Its range is .100 to .199, so a fixed address like .20 is outside it.', 'The gateway for a fixed address is the router.', 'Keep guests apart: tick "Keep guests away from the office" on the access point.'] },
  fault: { prompt: 'Something is wrong in this network. What is the fault?', hints: ['Read the list of what the office needs: which ones fail?', 'Tap each device: check its cables and its address.'] },
  fix: { prompt: 'Fix it.', hints: ['Change one thing at a time and watch the list of needs.'] },
  test: { prompt: 'Test it: from a PC, ping the internet and the office (the file server or printer).', hints: ['Tap a PC, then the ping buttons.'] },
  note: { prompt: 'Write the handover note: what you set up or fixed, and the addresses the office must keep.', hints: [] as string[] },
} as const;

export function netBuildSteps(k: Case, outcome: string | null = null): ScenarioStep[] {
  const c = generate(k.kind, k.level, k.seed, k.fault);
  const step = (sid: keyof typeof NETBUILD_STEPS, answers: string[]): ScenarioStep =>
    ({ id: `${k.id}${sid}`, type: 'type', target: sid, prompt: NETBUILD_STEPS[sid].prompt, answers, hints: [...NETBUILD_STEPS[sid].hints], why: '', outcome, lesson: null, critical: false, only: [k.id], sets: {}, wrong: [] }) as ScenarioStep;
  return k.kind === 'build'
    ? [step('connect', ['wired']), step('address', ['ok']), step('test', ['ok']), step('note', ['*'])]
    : [step('fault', [c.answers.fault ?? '']), step('fix', ['fixed']), step('test', ['ok']), step('note', ['*'])];
}
