/**
 * P4-1: fresh practice for a log investigation. A new seed makes new logs; the steps are built here the same way the
 * server builds a stored case's steps (ScenarioContent::cleanSoc), with the engine's answers. Practice only.
 */
import type { ScenarioContent, ScenarioStep, SocJob } from '@simuwork/core';
import { ATTACKS, DETAIL, generate, type Attack } from './engine';

const HINTS = {
  ip: ['Sort out the normal traffic first: office computers use 10.0.1.x addresses.', 'Look for one outside address that appears again and again in a short time.'],
  technique: ['Read what that IP address does in each line: failed logins, odd web addresses, blocked ports, or a mail and a link.'],
  first: ['The attacker may look around normally first: find the first line that is clearly harmful.'],
  detail: ['Read the attack lines closely: the answer is written in them.'],
  action: ['Stop the harm that is happening right now.'],
};

export function practiceContent(job: SocJob, attack: Attack = ATTACKS[Math.floor(Math.random() * ATTACKS.length)]!, seed = 1000 + Math.floor(Math.random() * 1_000_000)): ScenarioContent {
  const a = generate(attack, seed).answers;
  const step = (id: string, target: string, prompt: string, answer: string, hints: string[] = []): ScenarioStep =>
    ({ id: `c1${id}`, type: 'type', target, prompt, answers: [answer], hints, why: '', outcome: null, lesson: null, critical: false, only: ['c1'], sets: {}, wrong: [] }) as unknown as ScenarioStep;
  return {
    scene: 'soc-logs', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: [
      step('ip', 'ip', 'Which IP address is attacking?', a.ip, HINTS.ip),
      step('tech', 'technique', 'What kind of attack is it?', a.technique, HINTS.technique),
      step('first', 'first', 'Click the first line of the attack, then confirm it.', a.first, HINTS.first),
      step('det', 'detail', DETAIL[attack], a.detail, HINTS.detail),
      step('act', 'action', 'What do you do first?', a.action, HINTS.action),
      step('why', 'why', 'Your incident note: what happened, and why you responded that way?', '*'),
    ],
    soc: { task: job.task, ticket: job.ticket, cases: [{ id: 'c1', attack, seed }] },
  } as ScenarioContent;
}
