/**
 * P4-1: the checking engine for log investigations. Every stored case's answers are worked out again by the log
 * engine from its seed and must match; UPDATE_SOC=1 writes them. The engine itself is checked here too: the same seed
 * gives the same logs, the attack trail is in the logs, and the first line really is the attack's first.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { ACTIONS, ATTACKS, generate, TECHNIQUES } from '../sim/soc/engine';

const DIR = resolve(process.cwd(), '../api/database/data/soc');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();

describe('log engine', () => {
  it('is deterministic and hides one attack trail in the noise', () => {
    for (const attack of ATTACKS) {
      for (const seed of [1, 2, 3, 99]) {
        const a = generate(attack, seed);
        expect(generate(attack, seed)).toEqual(a);
        expect(a.logs.length).toBeGreaterThan(60);
        const mine = a.logs.filter((l) => l.ip === a.answers.ip);
        expect(mine.length, `${attack}/${seed}`).toBeGreaterThanOrEqual(attack === 'phishing' ? 3 : 4);
        const first = a.logs.find((l) => l.id === a.answers.first)!;
        expect(first.ip).toBe(a.answers.ip);
        // Nothing before the first line is harmful from the attacker.
        expect(a.logs.slice(0, a.logs.indexOf(first)).filter((l) => l.ip === a.answers.ip).every((l) => attack === 'sqli' && /^GET \/[a-z]+\.(html|php) 200/.test(l.text))).toBe(true);
        expect(Object.values(TECHNIQUES)).toContain(a.answers.technique);
        expect(ACTIONS as readonly string[]).toContain(a.answers.action);
        expect(a.logs.every((l, i) => i === 0 || l.t >= a.logs[i - 1]!.t)).toBe(true);
      }
    }
  });

  it('works out each detail from the logs themselves', () => {
    const scan = generate('portscan', 5);
    const ports = new Set(scan.logs.filter((l) => l.ip === scan.answers.ip).map((l) => l.text.split(':').pop()));
    expect(String(ports.size)).toBe(scan.answers.detail);
    const brute = generate('bruteforce', 5);
    expect(brute.logs.some((l) => l.text.startsWith(`Accepted password for ${brute.answers.detail} from ${brute.answers.ip}`))).toBe(true);
    const sqli = generate('sqli', 5);
    expect(sqli.logs.find((l) => l.id === sqli.answers.first)!.text).toContain(`GET ${sqli.answers.detail}?`);
    const phish = generate('phishing', 5);
    expect(phish.logs.some((l) => l.text.startsWith(`${phish.answers.detail} GET http://`))).toBe(true);
  });
});

describe('stored log investigations', () => {
  for (const f of files) {
    it(`${f}: every case's answers come from the engine`, () => {
      const job = JSON.parse(readFileSync(resolve(DIR, f), 'utf8'));
      const cases = job.content.soc.cases as { attack: (typeof ATTACKS)[number]; seed: number; answers: Record<string, string> }[];
      expect(cases.length).toBeGreaterThan(0);
      for (const c of cases) {
        const worked = generate(c.attack, c.seed).answers;
        if (process.env.UPDATE_SOC) c.answers = { ...worked };
        expect(c.answers).toEqual(worked);
      }
      if (process.env.UPDATE_SOC) writeFileSync(resolve(DIR, f), `${JSON.stringify(job, null, 1)}\n`);
    });
  }
});
