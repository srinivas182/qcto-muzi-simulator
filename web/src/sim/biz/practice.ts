/**
 * P4-2: fresh practice for business numbers. A new seed makes a new township business; the steps are built here the
 * same way the server builds a stored case's steps (ScenarioContent::cleanBiz), with the engine's answers.
 */
import type { BizJob, ScenarioContent, ScenarioStep } from '@simuwork/core';
import { generate } from './engine';

/** Target → [step id, question, hints], in order (the same words as ScenarioContent::BIZ_STEPS). */
export const BIZ_STEPS: [keyof ReturnType<typeof generate>['answers'], string, string, string[]][] = [
  ['fixed', 'fix', 'What are the total fixed costs per month? (rands)', ['Add up every cost that stays the same each month, however much you sell.']],
  ['contribution', 'con', 'How much does each sale contribute? (price minus the cost of that sale, in rands)', ['Contribution = selling price − cost of one sale.']],
  ['breakeven', 'brk', 'How many sales a month to break even? (round up)', ['Break-even = fixed costs ÷ contribution per sale. Round up: half a sale is not enough.']],
  ['worst', 'wst', 'Worst case: profit per month if sales are only 70% of what the owner expects? (rands)', ['Worst-case sales = 70% of expected sales (round down). Profit = sales × contribution − fixed costs.']],
  ['capital', 'cap', 'How much start-up capital is needed? (rands)', ['Add up everything the owner must buy before the first sale.']],
  ['decision', 'dec', 'Your advice to the owner?', ['Viable when even the worst case makes a profit; with changes when only the expected sales do.']],
];

export function practiceContent(job: BizJob, seed = 1000 + Math.floor(Math.random() * 1_000_000)): ScenarioContent {
  const a = generate(seed).answers;
  const step = (id: string, target: string, prompt: string, answer: string, hints: string[] = []): ScenarioStep =>
    ({ id: `c1${id}`, type: 'type', target, prompt, answers: [answer], hints, why: '', outcome: null, lesson: null, critical: false, only: ['c1'], sets: {}, wrong: [] }) as unknown as ScenarioStep;
  return {
    scene: 'biz-numbers', pass_mark: 70, job: null, variants: [{ id: 'c1', start: {} }],
    steps: [...BIZ_STEPS.map(([target, id, prompt, hints]) => step(id, target, prompt, a[target], hints)), step('why', 'why', 'Your note to the owner: what the numbers say, and what you advise.', '*')],
    biz: { task: job.task, cases: [{ id: 'c1', seed }] },
  } as ScenarioContent;
}
