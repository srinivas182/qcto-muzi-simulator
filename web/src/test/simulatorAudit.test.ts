import { describe, expect, it } from 'vitest';
import type { ScenarioContent } from '@simuwork/core';
import { auditScenario } from '../sim/audit';

const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const desk = (steps: object[], variants: object[] = []) => ({ scene: 'helpdesk-desk', pass_mark: 70, variants, job: { minutes: 5, customer: '' }, steps }) as unknown as ScenarioContent;

describe('21 Dec 2026: every simulator step can be done on screen', () => {
  it('passes a step whose button is on the screen', () => {
    expect(auditScenario(desk([{ ...base, id: 'r', type: 'tap', target: 'ticket-resolve', prompt: 'Resolve' }]))).toEqual([]);
  });
  it('finds a button that is not on the screen (the "two-factor code" kind of problem)', () => {
    expect(auditScenario(desk([{ ...base, id: 'x', type: 'tap', target: 'two-factor-code', prompt: 'Tap the two-factor code' }]))).toEqual([
      { variant: null, step: 'x', problem: '"two-factor-code" is not on the helpdesk-desk screen' }]);
  });
  it('finds a button that is hidden at that moment, and passes it once the job opens the case', () => {
    const step = { ...base, id: 'e', type: 'tap', target: 'mfa-enrol', prompt: 'Send the enrolment link', sets: { 'mfa-case': 'sent' } };
    expect(auditScenario(desk([step]))[0]?.problem).toMatch(/is hidden at this point/);
    expect(auditScenario(desk([step], [{ id: 'real', start: { 'mfa-case': 'open' } }]))).toEqual([]);
  });
});
