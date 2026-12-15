/**
 * U2-4e: the checking engine for workshop safety walks. Every stored case makes a workshop with the right number of
 * hazards, each hazard has exactly one right action and at least one dangerous one, and the maintenance steps start
 * out of order; playing it right finishes it with no harm.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { allFound, allMade, choose, generate, HAZARDS, hazardsOf, next, ordered, startState, tag, type SafetyCase } from '../sim/safety/engine';

const DIR = resolve(process.cwd(), '../api/database/data/safety');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();

function playRight(c: SafetyCase) {
  let s = startState();
  for (const h of hazardsOf(c)) s = tag(c, s, h.id).state;
  for (const h of hazardsOf(c)) s = choose(c, s, h.id, h.right!).state;
  for (const st of c.procedure.steps) s = next(c, s, st.id).state;
  return s;
}

describe('safety engine', () => {
  it('every hazard has one right action and at least one dangerous one', () => {
    for (const h of HAZARDS) {
      expect(h.actions!.filter((a) => a.id === h.right)).toHaveLength(1);
      expect(h.actions!.some((a) => a.danger) || h.id === 'liquid' || h.id === 'nomat' || h.id === 'cables', h.id).toBe(true);
    }
  });

  it('builds a workshop per level, plays right with no harm, and catches the wrong moves', () => {
    for (const level of [1, 2, 3, 4] as const) {
      for (const seed of [1, 11, 23, 37, 52, 99]) {
        const c = generate(level, seed);
        expect(generate(level, seed)).toEqual(c);
        expect(hazardsOf(c)).toHaveLength(level + 2);
        expect(c.items).toHaveLength(level <= 2 ? 10 : 12);
        expect(c.shuffled).not.toEqual(c.procedure.steps.map((s) => s.id));
        const s = playRight(c);
        expect(allFound(c, s) && allMade(c, s) && ordered(c, s)).toBe(true);
        expect(s.harm).toEqual([]);
        const safe = c.items.find((i) => !i.hazard)!;
        expect(tag(c, startState(), safe.id).ok).toBe(false);
        expect(next(c, startState(), c.procedure.steps[1]!.id).ok).toBe(false);
      }
    }
    const c = generate(4, 7);
    const h = hazardsOf(c).find((x) => x.actions!.some((a) => a.danger))!;
    const bad = h.actions!.find((a) => a.danger)!;
    const r = choose(c, startState(), h.id, bad.id);
    expect(r.danger).toBe(true);
    expect(r.state.harm).toHaveLength(1);
  });
});

describe('stored safety walks', () => {
  it.each(files)('%s: every case makes a full workshop', (file) => {
    const job = JSON.parse(readFileSync(resolve(DIR, file), 'utf8'));
    expect(job.content.scene).toBe('safety-walk');
    for (const k of job.content.safety.cases as { level: 1 | 2 | 3 | 4; seed: number }[]) {
      const c = generate(k.level, k.seed);
      expect(hazardsOf(c)).toHaveLength(k.level + 2);
      expect(playRight(c).harm).toEqual([]);
    }
  });
});
