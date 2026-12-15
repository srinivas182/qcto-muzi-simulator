/**
 * U2-4a: the checking engine for network troubleshooting jobs. Every stored case's answers are worked out again by
 * the network engine from its seed and must match; UPDATE_NET=1 writes them. The engine itself is checked here too:
 * the same seed gives the same office; every fault is visible with the commands named as evidence; the expected fix
 * makes the PC healthy, and the proof (ping by name and the file server) only counts once it is.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { FAULT_LABEL, FAULTS, generate, healthy, plugIn, run, startState, type NetCase, type NetFault, type NetState } from '../sim/net/engine';
import { netSteps } from '../sim/net/practice';

const DIR = resolve(process.cwd(), '../api/database/data/net');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();

const go = (c: NetCase, s: NetState, ...cmds: string[]) => cmds.reduce((st, cmd) => run(c, st, cmd).state, s);
const out = (c: NetCase, s: NetState, cmd: string) => run(c, s, cmd).out.join('\n');

/** The usual fix for each fault, as a technician would type it. */
function fix(c: NetCase): NetState {
  const s = startState(c);
  const a = c.pc.wifi ? 'Wi-Fi' : 'Ethernet';
  switch (c.fault) {
    case 'cable': return go(c, plugIn(s), 'ipconfig /renew');
    case 'apipa': return go(c, s, 'ipconfig /release', 'ipconfig /renew');
    case 'gateway': return go(c, s, `netsh interface ip set address "${a}" dhcp`);
    case 'dns': return go(c, s, `netsh interface ip set dns "${a}" static ${c.office.dns}`);
    case 'clash': return go(c, s, `netsh interface ip set address "${a}" dhcp`);
    case 'wifi': return go(c, s, `netsh wlan connect name=${c.office.staffSsid}`);
  }
}

describe('network engine', () => {
  it('is deterministic, each fault shows with its evidence commands, and the usual fix makes the PC healthy', () => {
    for (const fault of FAULTS) {
      for (const seed of [1, 2, 3, 11, 99]) {
        const c = generate(fault, seed);
        expect(generate(fault, seed)).toEqual(c);
        const s = startState(c);
        expect(healthy(c, s), `${fault}/${seed} starts broken`).toBe(false);
        const all = out(c, s, 'ipconfig /all');
        const name = out(c, s, `ping ${c.office.fileName}`);
        if (fault === 'cable') expect(all).toContain('Media disconnected');
        if (fault === 'apipa') expect(all).toMatch(/Autoconfiguration IPv4 Address[ .]*: 169\.254\./);
        if (fault === 'gateway') { expect(all).toContain(`Default Gateway . . . . . . . . . : 10.0.${c.office.net}.254`); expect(out(c, s, 'ping 163.195.1.225')).toContain('Request timed out'); }
        if (fault === 'dns') { expect(out(c, s, 'nslookup www.gov.za')).toContain('timed out'); expect(out(c, s, `ping ${c.office.fileServer}`)).toContain('Reply from'); expect(name).toContain('could not find host'); }
        if (fault === 'clash') { expect(all).toContain('(Duplicate)'); expect(out(c, s, 'arp -a')).toContain(c.office.printer); }
        if (fault === 'wifi') { expect(out(c, s, 'netsh wlan show interfaces')).toContain(c.office.guestSsid); expect(name).toContain('could not find host'); }
        // Proving before fixing doesn't count.
        expect(run(c, s, 'ping www.gov.za').state.proved.name).toBe(false);
        const after = fix(c);
        expect(healthy(c, after), `${fault}/${seed} fixed`).toBe(true);
        const proved = go(c, after, `ping ${c.office.fileName}`, 'ping www.gov.za');
        expect(proved.proved).toEqual({ name: true, server: true });
      }
    }
  });

  it('answers like Windows: unknown commands, help and the wrong adapter name', () => {
    const c = generate('dns', 5);
    const s = startState(c);
    expect(out(c, s, 'ifconfig')).toContain("'ifconfig' is not recognized as an internal or external command");
    expect(out(c, s, 'help')).toContain('ipconfig /renew');
    expect(out(c, s, 'netsh interface ip set dns "LAN9" static 10.0.0.1')).toContain('syntax is incorrect');
  });
});

describe('stored network jobs', () => {
  it.each(files)('%s: every case is proven by the engine', (file) => {
    const path = resolve(DIR, file);
    const job = JSON.parse(readFileSync(path, 'utf8'));
    expect(job.content.scene).toBe('net-cli');
    let changed = false;
    job.content.net.cases.forEach((k: { fault: NetFault; seed: number; answers?: unknown }, i: number) => {
      const want = generate(k.fault, k.seed).answers;
      expect(FAULT_LABEL[k.fault]).toBe(want.fault);
      if (process.env.UPDATE_NET) { k.answers = want; changed = true; }
      expect(k.answers, `${file} case ${i + 1}`).toEqual(want);
      expect(netSteps(`c${i + 1}`, k.fault, k.seed).map((s) => 'answers' in s ? s.answers : [])).toEqual([[want.fault], want.evidence, ['fixed'], ['ok'], ['*']]);
    });
    if (changed) writeFileSync(path, `${JSON.stringify(job, null, 1)}\n`);
  });
});
