/**
 * U2-4c: the checking engine for Windows fix-it jobs. Every stored case's answers (the fault and the tools that show it)
 * are worked out again by the engine; UPDATE_WIN=1 writes them. The engine is checked too: every PC starts broken, the
 * expert fix makes it healthy, and the dangerous moves are caught.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { act, generate, healthy, WIN_FAULTS, type WinAction, type WinCase, type WinFault, type WinState } from '../sim/win/engine';
import { winSteps } from '../sim/win/practice';

const DIR = resolve(process.cwd(), '../api/database/data/win');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();

/** What an expert technician does for each fault. */
function expertFix(c: WinCase): WinAction[] {
  const s = c.start;
  switch (c.fault) {
    case 'driver': return [{ type: 'update-driver', device: s.devices.find((d) => !d.ok)!.id, how: 'disk' }];
    case 'spooler': return [{ type: 'service-start', id: 'Spooler' }];
    case 'disk': return [{ type: 'cleanup', temp: true, recycle: true, updates: true, documents: false }];
    case 'startup': return s.startup.filter((x) => !x.keep).map((x) => ({ type: 'startup', id: x.id, on: false }) as WinAction);
    case 'malware': return [{ type: 'scan' }, { type: 'quarantine' }];
    case 'service': { const v = s.services.find((x) => x.start === 'Disabled')!; return [{ type: 'service-mode', id: v.id, start: 'Automatic' }, { type: 'service-start', id: v.id }]; }
  }
}
const play = (c: WinCase, actions: WinAction[], from: WinState = c.start) => actions.reduce((s, a) => act(c, s, a).state, from);

describe('Windows engine', () => {
  it('every PC starts broken, and the expert fix makes it healthy without harm', () => {
    for (const f of WIN_FAULTS) {
      for (const seed of [1, 7, 11, 23, 37, 52, 99]) {
        const c = generate(f, seed);
        expect(generate(f, seed)).toEqual(c);
        expect(healthy(c, c.start), `${f}/${seed}`).toBe(false);
        const s = play(c, expertFix(c));
        expect(healthy(c, s), `${f}/${seed}`).toBe(true);
        expect(s.harm).toEqual([]);
        expect(act(c, s, { type: 'verify' }).state.verified).toBe(true);
        expect(act(c, c.start, { type: 'verify' }).state.verified).toBe(false);
      }
    }
  });

  it('catches the dangerous moves and the half fixes', () => {
    const m = generate('malware', 3);
    expect(play(m, [{ type: 'end-task', id: 'p3' }]).harm).toEqual(['ended csrss.exe']);
    expect(healthy(m, play(m, [{ type: 'end-task', id: 'bad' }]))).toBe(false); // ending it is not enough: quarantine it
    expect(act(m, m.start, { type: 'quarantine' }).said).toMatch(/scan first/i);
    const d = generate('disk', 3);
    expect(play(d, [{ type: 'cleanup', temp: false, recycle: false, updates: false, documents: true }]).harm).toEqual(["deleted the user's documents"]);
    const sv = generate('service', 5);
    const id = sv.start.services.find((x) => x.start === 'Disabled')!.id;
    expect(act(sv, sv.start, { type: 'service-start', id }).said).toMatch(/disabled/);
    const st = generate('startup', 2);
    expect(play(st, [{ type: 'startup', id: 'av', on: false }]).harm).toEqual(['disabled the antivirus at start-up']);
    const p = generate('spooler', 2);
    expect(play(p, [{ type: 'service-mode', id: 'WinDefend', start: 'Disabled' }]).harm).toHaveLength(1);
  });

  it('the practice steps carry the engine answers', () => {
    const steps = winSteps('c1', 'spooler', 4);
    expect(steps.map((s) => ('target' in s ? s.target : ''))).toEqual(['fault', 'evidence', 'fix', 'verify', 'note']);
    expect((steps[1] as { answers: string[] }).answers).toEqual(['Services', 'Event Viewer']);
  });
});

describe('stored Windows jobs', () => {
  it.each(files)('%s: every case is proven by the engine', (file) => {
    const path = resolve(DIR, file);
    const job = JSON.parse(readFileSync(path, 'utf8'));
    expect(job.content.scene).toBe('win-desk');
    let changed = false;
    job.content.win.cases.forEach((k: { fault: WinFault; seed: number; answers: unknown }, i: number) => {
      const c = generate(k.fault, k.seed);
      expect(healthy(c, c.start)).toBe(false);
      if (process.env.UPDATE_WIN) { k.answers = c.answers; changed = true; }
      expect(k.answers, `${file} case ${i + 1}`).toEqual(c.answers);
    });
    if (changed) writeFileSync(path, `${JSON.stringify(job, null, 1)}\n`);
  });
});
