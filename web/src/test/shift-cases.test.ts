/**
 * U2-4d: the checking engine for help-desk shifts. Every stored case's answers (each ticket's priority and the right
 * order) are worked out again by the engine; UPDATE_SHIFT=1 writes them. The engine is checked too: the matrix, one
 * priority 1 a shift, no fault twice, and every ticket's desk starts broken.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { generate as netCase, healthy as netHealthy, startState } from '../sim/net/engine';
import { done as buildDone, generate as buildCase } from '../sim/netbuild/engine';
import { generate, MATRIX, PRIORITIES, SLA, withinSla } from '../sim/shift/engine';
import { shiftSteps, ticketContent } from '../sim/shift/practice';
import { generate as winCase, healthy as winHealthy } from '../sim/win/engine';
import type { NetFault } from '../sim/net/engine';
import type { BuildFault } from '../sim/netbuild/engine';
import type { WinFault } from '../sim/win/engine';

const DIR = resolve(process.cwd(), '../api/database/data/shift');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();
const answers = (level: 1 | 2 | 3 | 4, seed: number) => { const s = generate(level, seed); return { priorities: s.tickets.map((t) => t.priority), order: s.order }; };

describe('shift engine', () => {
  it('builds a queue with one priority 1 or more, no fault twice, the right order, and broken desks behind each ticket', () => {
    expect(MATRIX.high.high).toBe('P1');
    expect(MATRIX.low.low).toBe('P4');
    for (const level of [1, 2, 3, 4] as const) {
      for (const seed of [1, 5, 11, 23, 37, 52, 99]) {
        const s = generate(level, seed);
        expect(generate(level, seed)).toEqual(s);
        expect(s.tickets).toHaveLength(level + 2);
        expect(new Set(s.tickets.map((t) => t.id)).size).toBe(s.tickets.length);
        expect(new Set(s.tickets.map((t) => `${t.desk}:${t.fault}`)).size).toBe(s.tickets.length);
        expect(s.tickets.some((t) => t.priority === 'P1')).toBe(true);
        expect(s.tickets.find((t) => t.id === s.order[0])!.priority).toBe('P1');
        const ranks = s.order.map((id) => PRIORITIES.indexOf(s.tickets.find((t) => t.id === id)!.priority));
        expect([...ranks].sort((a, b) => a - b)).toEqual(ranks);
        if (level >= 3) expect(s.tickets.some((t) => t.desk === 'build')).toBe(true);
        for (const t of s.tickets) {
          expect(t.sla).toBe(SLA[t.priority]);
          if (t.desk === 'net') { const c = netCase(t.fault as NetFault, t.seed); expect(netHealthy(c, startState(c))).toBe(false); }
          if (t.desk === 'win') { const c = winCase(t.fault as WinFault, t.seed); expect(winHealthy(c, c.start)).toBe(false); }
          if (t.desk === 'build') { const c = buildCase('fix', 3, t.seed, t.fault as BuildFault); expect(buildDone(c, c.start)).toBe(false); }
          expect(ticketContent(t).steps.length).toBeGreaterThan(3);
        }
      }
    }
    const t = generate(1, 1).tickets[0]!;
    expect(withinSla(t, t.sla)).toBe(true);
    expect(withinSla(t, t.sla + 1)).toBe(false);
  });

  it('the steps: a priority per ticket, the first ticket, a fix per ticket in order, the handover', () => {
    const steps = shiftSteps('c1', 2, 11);
    expect(steps.map((s) => ('target' in s ? s.target : ''))).toEqual(['prio1', 'prio2', 'prio3', 'prio4', 'first', 'fix1', 'fix2', 'fix3', 'fix4', 'handover']);
  });
});

describe('stored help-desk shifts', () => {
  it.each(files)('%s: every case is proven by the engine', (file) => {
    const path = resolve(DIR, file);
    const job = JSON.parse(readFileSync(path, 'utf8'));
    expect(job.content.scene).toBe('helpdesk-shift');
    let changed = false;
    job.content.shift.cases.forEach((k: { level: 1 | 2 | 3 | 4; seed: number; answers: unknown }, i: number) => {
      if (process.env.UPDATE_SHIFT) { k.answers = answers(k.level, k.seed); changed = true; }
      expect(k.answers, `${file} case ${i + 1}`).toEqual(answers(k.level, k.seed));
    });
    if (changed) writeFileSync(path, `${JSON.stringify(job, null, 1)}\n`);
  });
});
