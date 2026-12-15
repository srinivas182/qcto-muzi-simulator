/**
 * U2-4d: the help-desk shift engine. From a seed and a level, a morning queue of tickets at a South African office's
 * IT help desk. Each ticket says who is affected (impact) and how soon they need it (urgency), so the learner can set
 * its priority from the matrix the service desk uses; each priority has a service level (time to fix). Behind every
 * ticket is a real fault for one of the Technical Support desks: the command prompt (network), the Windows fix-it
 * desk, or the network builder (fix). The customer's lines are written here (no AI, no learner data leaves the PC).
 * Shift time runs four times faster than the clock, so a priority 1 ticket has about 7 real minutes.
 */
import { FAULTS as NET_FAULTS, type NetFault } from '../net/engine';
import { BUILD_FAULTS, type BuildFault } from '../netbuild/engine';
import { WIN_FAULTS, type WinFault } from '../win/engine';

export type Level3 = 'high' | 'medium' | 'low';
export type Priority = 'P1' | 'P2' | 'P3' | 'P4';
export const PRIORITIES: Priority[] = ['P1', 'P2', 'P3', 'P4'];
/** Impact × urgency → priority (the matrix on the desk's wall). */
export const MATRIX: Record<Level3, Record<Level3, Priority>> = {
  high: { high: 'P1', medium: 'P2', low: 'P3' },
  medium: { high: 'P2', medium: 'P3', low: 'P4' },
  low: { high: 'P3', medium: 'P4', low: 'P4' },
};
/** Time to fix, in shift minutes. */
export const SLA: Record<Priority, number> = { P1: 30, P2: 60, P3: 120, P4: 240 };
/** Shift minutes per real second (four times faster than the clock). */
export const SHIFT_SPEED = 4 / 60;

export type Desk = 'net' | 'win' | 'build';
export interface Ticket {
  id: string; user: string; team: string; channel: 'phone' | 'email' | 'walk-in' | 'portal';
  impact: Level3; urgency: Level3; priority: Priority; sla: number;
  text: string; reply: string;
  desk: Desk; fault: NetFault | WinFault | BuildFault; seed: number;
}
export interface Shift { seed: number; level: 1 | 2 | 3 | 4; company: string; tickets: Ticket[]; order: string[] }

function rng(seed: number) {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const COMPANIES = ['Ubuntu Logistics', 'Masakhane Clinic', 'Thembeka Accounting', 'Isibane Insurance', 'Kgotso Engineering', 'Nandi Travel'] as const;
const USERS = ['Thandi', 'Sipho', 'Lerato', 'Bongani', 'Ayanda', 'Kagiso', 'Zanele', 'Pieter', 'Naledi', 'Musa', 'Fatima', 'Johan'] as const;
const TEAMS = ['Finance', 'Sales', 'Reception', 'Payroll', 'Dispatch', 'Claims'] as const;
const CHANNELS = ['phone', 'email', 'walk-in', 'portal'] as const;
const WHO: Record<Level3, (team: string) => string> = {
  high: (team) => `The whole ${team} team (9 people) is affected.`,
  medium: (team) => `Two of us in ${team} have it.`,
  low: () => 'Only me.',
};
const WHEN: Record<Level3, string> = {
  high: 'We must have it working before 12:00 today, or the payments go out late.',
  medium: 'I need it by the end of the day.',
  low: 'There is no rush, whenever you get a chance.',
};
const SYMPTOM: Record<string, string> = {
  'net:cable': 'Nothing on the network works on my PC: no email, no shared files.',
  'net:apipa': 'My PC says "No internet" after I restarted it this morning.',
  'net:gateway': 'I can open the shared drive, but no websites at all.',
  'net:dns': 'Websites don\'t open, but Teams says it is connected. Strange.',
  'net:clash': 'My connection keeps dropping every few minutes, ever since the new printer came.',
  'net:wifi': 'My laptop can\'t see the shared drive on the Wi-Fi.',
  'win:driver': 'Since the update, one of my devices just doesn\'t work.',
  'win:spooler': 'I print and nothing comes out; the document disappears from the queue.',
  'win:disk': 'Windows says my disk is full and I can\'t save my spreadsheet.',
  'win:startup': 'My PC takes three minutes to start every morning.',
  'win:malware': 'My PC is very slow and the fan never stops. I opened an invoice attachment yesterday.',
  'win:service': 'After someone ran a "speed-up" tool on my PC, something stopped working.',
  'build:uplink': 'Half the office lost the network after the cleaner moved the cabinet.',
  'build:dhcp-off': 'Nobody who restarted their PC today can get on the network.',
  'build:printer-in-pool': 'The office printer disappears every few days, and then a PC loses its network.',
  'build:loop': 'The whole network became unusable after someone plugged in a "spare" cable.',
  'build:guest-open': 'A visitor on the guest Wi-Fi could see our shared files. That is a problem.',
  'build:wrong-gateway': 'The file server can\'t send its backup to the cloud since last week.',
};
const REPLY: Record<Priority, string> = {
  P1: 'Please hurry, my manager is standing here.',
  P2: 'Thank you, please let me know when it is done.',
  P3: 'OK, thanks.',
  P4: 'No problem, thanks for helping.',
};

/** Tickets per level: L1 three (network and Windows), L2 four, L3 five (adds the network builder), L4 six. */
export function generate(level: 1 | 2 | 3 | 4, seed: number): Shift {
  const r = rng(seed * 7919 + level * 31);
  const pick = <T,>(xs: readonly T[]) => xs[Math.floor(r() * xs.length)]!;
  const n = level + 2;
  const desks: Desk[] = level >= 3 ? ['net', 'win', 'build'] : ['net', 'win'];
  const tickets: Ticket[] = [];
  const used = new Set<string>();
  const levels: Level3[] = ['high', 'medium', 'low'];
  for (let i = 0; i < n; i++) {
    let desk: Desk; let fault: string;
    do {
      desk = desks[i % desks.length]!;
      fault = desk === 'net' ? pick(NET_FAULTS) : desk === 'win' ? pick(WIN_FAULTS) : pick(BUILD_FAULTS);
    } while (used.has(`${desk}:${fault}`));
    used.add(`${desk}:${fault}`);
    // Every shift has one priority 1, so the order always matters.
    const impact: Level3 = i === 1 ? 'high' : pick(levels);
    const urgency: Level3 = i === 1 ? 'high' : pick(levels);
    const team = pick(TEAMS);
    const priority = MATRIX[impact][urgency];
    tickets.push({
      id: `T-${1040 + i * 3 + Math.floor(r() * 3)}`, user: pick(USERS), team, channel: pick(CHANNELS), impact, urgency, priority, sla: SLA[priority],
      text: `${SYMPTOM[`${desk}:${fault}`]} ${WHO[impact](team)} ${WHEN[urgency]}`, reply: REPLY[priority],
      desk, fault: fault as Ticket['fault'], seed: 100 + Math.floor(r() * 9000),
    });
  }
  // The right order: priority first, then the shorter time left, then the order they came in.
  const order = [...tickets].sort((a, b) => PRIORITIES.indexOf(a.priority) - PRIORITIES.indexOf(b.priority) || a.sla - b.sla || tickets.indexOf(a) - tickets.indexOf(b)).map((t) => t.id);
  return { seed, level, company: pick(COMPANIES), tickets, order };
}

/** Whether a ticket was fixed within its service level, given the shift minutes when it was fixed. */
export const withinSla = (t: Ticket, minute: number) => minute <= t.sla;

