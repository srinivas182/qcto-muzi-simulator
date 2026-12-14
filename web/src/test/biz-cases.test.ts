/**
 * P4-2: the checking engine for business numbers. Every stored case's answers are worked out again by the business
 * engine from its seed and must match; UPDATE_BIZ=1 writes them. The engine's sums are checked here too.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { DECISIONS, digits, generate, rands, worstSales } from '../sim/biz/engine';

const DIR = resolve(process.cwd(), '../api/database/data/biz');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();

describe('business engine', () => {
  it('works out every answer from the case itself, the same every time', () => {
    const seen = new Set<string>();
    for (let seed = 1; seed <= 200; seed++) {
      const c = generate(seed);
      expect(generate(seed)).toEqual(c);
      const fixed = c.fixed.reduce((s, x) => s + x.amount, 0);
      const contribution = c.price - c.variable;
      expect(c.answers.fixed).toBe(String(fixed));
      expect(c.answers.contribution).toBe(String(contribution));
      expect(contribution).toBeGreaterThan(0);
      expect(Number(c.answers.breakeven) * contribution).toBeGreaterThanOrEqual(fixed);
      expect((Number(c.answers.breakeven) - 1) * contribution).toBeLessThan(fixed);
      expect(c.answers.worst).toBe(String(contribution * worstSales(c.expected) - fixed));
      expect(c.answers.capital).toBe(String(c.startup.reduce((s, x) => s + x.amount, 0)));
      expect(DECISIONS as readonly string[]).toContain(c.answers.decision);
      seen.add(c.answers.decision);
    }
    expect(seen.size).toBe(3); // every kind of advice comes up
    expect(worstSales(350)).toBe(245); // exact, not 244.99…
  });

  it('shows rands the South African way and reads what learners type', () => {
    expect(rands(12500)).toBe('R12 500');
    expect(rands(-3400)).toBe('-R3 400');
    expect(digits('R 12 500')).toBe('12500');
    expect(digits('-R3,400')).toBe('-3400');
  });
});

describe('stored business cases', () => {
  for (const f of files) {
    it(`${f}: every case's answers come from the engine`, () => {
      const job = JSON.parse(readFileSync(resolve(DIR, f), 'utf8'));
      const cases = job.content.biz.cases as { seed: number; answers: Record<string, string> }[];
      expect(cases.length).toBeGreaterThan(0);
      for (const c of cases) {
        const worked = generate(c.seed).answers;
        if (process.env.UPDATE_BIZ) c.answers = { ...worked };
        expect(c.answers).toEqual(worked);
      }
      if (process.env.UPDATE_BIZ) writeFileSync(resolve(DIR, f), `${JSON.stringify(job, null, 1)}\n`);
    });
  }
});
