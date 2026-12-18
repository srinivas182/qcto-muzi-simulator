/**
 * U6-1b (Srini, 18 Dec 2026: "every time unique"): the build makes network, Windows and network-building jobs from the
 * class practicals with fresh random seeds, so it needs each fault's answers without running the engine on the server.
 * This proves the answers depend only on the fault (never on the seed or level) across many seeds, and keeps the table
 * the server reads (api/database/data/engine-answers.json) in step with the engines; UPDATE_ENGINE=1 writes it.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { FAULTS as NET_FAULTS, generate as net } from '../sim/net/engine';
import { generate as win, WIN_FAULTS } from '../sim/win/engine';
import { BUILD_FAULTS, generate as netbuild } from '../sim/netbuild/engine';

const FILE = resolve(process.cwd(), '../api/database/data/engine-answers.json');
const SEEDS = Array.from({ length: 40 }, (_, i) => 101 + i * 2477); // spread across the range the build draws from

describe('engine answers table', () => {
  it('each fault has the same answers for every seed and level, and the server table matches', () => {
    const table = { net: {} as Record<string, unknown>, win: {} as Record<string, unknown>, netbuild: {} as Record<string, unknown> };
    for (const f of NET_FAULTS) {
      table.net[f] = net(f, SEEDS[0]!).answers;
      for (const s of SEEDS) expect(net(f, s).answers, `net ${f}/${s}`).toEqual(table.net[f]);
    }
    for (const f of WIN_FAULTS) {
      table.win[f] = win(f, SEEDS[0]!).answers;
      for (const s of SEEDS) expect(win(f, s).answers, `win ${f}/${s}`).toEqual(table.win[f]);
    }
    for (const f of BUILD_FAULTS) {
      table.netbuild[f] = { fault: netbuild('fix', 1, SEEDS[0]!, f).answers.fault };
      for (const level of [1, 2, 3, 4] as const) {
        for (const s of SEEDS.slice(0, 15)) expect({ fault: netbuild('fix', level, s, f).answers.fault }, `netbuild ${f}/L${level}/${s}`).toEqual(table.netbuild[f]);
      }
    }
    if (process.env.UPDATE_ENGINE) writeFileSync(FILE, `${JSON.stringify(table, null, 1)}\n`);
    expect(JSON.parse(readFileSync(FILE, 'utf8'))).toEqual(table);
  });
});
