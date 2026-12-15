/**
 * U2-4b: the network builder engine. From a seed it makes a small South African office (rooms, the devices on the
 * desks, the internet line) and a job: build the office network (cables, the router's DHCP, fixed addresses for the
 * printer and server, staff and guest Wi-Fi), or find and fix the fault in a network someone else built. It checks
 * the learner's network the way a technician would: what is plugged into what, who gets which address, what can
 * reach what. Deterministic and pure, so the checks are unit-tested and the stored jobs are proven in CI.
 */
export type DevKind = 'router' | 'switch' | 'ap' | 'pc' | 'laptop' | 'printer' | 'server';
export interface Dev { id: string; kind: DevKind; label: string; room: string }
export interface HostConf { auto: boolean; ip: string; gw: string }
export interface Conf {
  /** Router: its office address, and DHCP handing out .{pool[0]} to .{pool[1]}. */
  router: { lan: string; dhcp: boolean; pool: [number, number] };
  /** Access point: the staff network and a guest network kept apart from the office. */
  ap: { staff: string; guest: string; isolate: boolean };
  hosts: Record<string, HostConf>;
  /** Laptops: which Wi-Fi they join (empty = none). */
  wifi: Record<string, string>;
}
export interface Build { cables: [string, string][]; conf: Conf }

export type BuildFault = 'uplink' | 'dhcp-off' | 'printer-in-pool' | 'loop' | 'guest-open' | 'wrong-gateway';
export const BUILD_FAULTS: BuildFault[] = ['uplink', 'dhcp-off', 'printer-in-pool', 'loop', 'guest-open', 'wrong-gateway'];
export const BUILD_FAULT_LABEL: Record<BuildFault, string> = {
  uplink: 'A switch is not connected to the rest of the network',
  'dhcp-off': 'The router is not handing out addresses (DHCP is off)',
  'printer-in-pool': "The printer's fixed address is inside the DHCP range",
  loop: 'Two switches are cabled to each other twice (a loop)',
  'guest-open': 'Guests on the Wi-Fi can reach the office file server',
  'wrong-gateway': 'The server has the wrong default gateway',
};

export type JobKind = 'build' | 'fix';
export interface BuildCase {
  kind: JobKind; level: 1 | 2 | 3 | 4; seed: number; fault: BuildFault | null;
  company: string; town: string; net: number; devices: Dev[];
  /** Where the learner starts: nothing cabled (build), or a network with one fault (fix). */
  start: Build;
  /** What the office needs (each is checked). */
  needs: Need[];
  answers: { fault: string | null };
}
export type Need = 'internet' | 'printer-fixed' | 'server-fixed' | 'unique' | 'no-loop' | 'wifi-staff' | 'guest-apart';
export const NEED_LABEL: Record<Need, string> = {
  internet: 'Every PC and laptop reaches the internet',
  'printer-fixed': 'The printer has a fixed address outside the DHCP range',
  'server-fixed': 'The file server has a fixed address outside the DHCP range',
  unique: 'No address is used twice',
  'no-loop': 'No cable loops between switches',
  'wifi-staff': 'Staff laptops are on the staff Wi-Fi',
  'guest-apart': 'Guests on the Wi-Fi reach the internet but not the office',
};

/** A small, well-known seeded random generator (mulberry32). */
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

const OFFICES = [['Ubuntu Logistics', 'Pinetown'], ['Masakhane Clinic', 'Soweto'], ['Thembeka Accounting', 'Polokwane'], ['Siyakhula Primary School', 'Mthatha'],
  ['Isibane Insurance', 'East London'], ['Lwazi Law Chambers', 'Durban'], ['Nandi Travel', 'Bloemfontein'], ['Kgotso Engineering', 'Rustenburg']] as const;

/** Ports per device (router LAN ports; the internet line is separate). Laptops have none: Wi-Fi only. */
export const PORTS: Record<DevKind, number> = { router: 4, switch: 8, ap: 1, pc: 1, laptop: 0, printer: 1, server: 1 };
export const INFRA: DevKind[] = ['router', 'switch', 'ap'];

export function generate(kind: JobKind, level: 1 | 2 | 3 | 4, seed: number, fault: BuildFault | null = null): BuildCase {
  const r = rng(seed * 104729 + level * 31 + (kind === 'fix' ? 7 : 0));
  const [company, town] = OFFICES[Math.floor(r() * OFFICES.length)]!;
  const net = 2 + Math.floor(r() * 200);
  const pcs = level === 1 ? 3 : level === 2 ? 4 : 5;
  const devices: Dev[] = [{ id: 'router', kind: 'router', label: 'Router (fibre line)', room: 'Server cupboard' }, { id: 'sw1', kind: 'switch', label: 'Switch 1', room: 'Server cupboard' }];
  if (level >= 3 || kind === 'fix') devices.push({ id: 'sw2', kind: 'switch', label: 'Switch 2', room: 'Open office' });
  const rooms = ['Reception', 'Open office', 'Manager', 'Open office', 'Boardroom'];
  for (let i = 1; i <= pcs; i++) devices.push({ id: `pc${i}`, kind: 'pc', label: `PC ${i}`, room: rooms[(i - 1) % rooms.length]! });
  devices.push({ id: 'printer', kind: 'printer', label: 'Printer', room: 'Open office' });
  if (level >= 2 || kind === 'fix') devices.push({ id: 'server', kind: 'server', label: 'File server', room: 'Server cupboard' });
  if (level >= 3 || kind === 'fix') devices.push({ id: 'ap', kind: 'ap', label: 'Wi-Fi access point', room: 'Boardroom' }, { id: 'lap1', kind: 'laptop', label: 'Staff laptop', room: 'Boardroom' }, { id: 'guest', kind: 'laptop', label: "Visitor's phone", room: 'Reception' });
  const short = company.split(' ')[0]!.toUpperCase();
  const conf: Conf = {
    router: { lan: `10.0.${net}.1`, dhcp: false, pool: [100, 199] },
    ap: { staff: `${short}-STAFF`, guest: `${short}-GUEST`, isolate: false },
    hosts: Object.fromEntries(devices.filter((d) => d.kind === 'pc' || d.kind === 'printer' || d.kind === 'server').map((d) => [d.id, { auto: true, ip: '', gw: '' }])),
    wifi: Object.fromEntries(devices.filter((d) => d.kind === 'laptop').map((d) => [d.id, ''])),
  };
  const needs: Need[] = ['internet', 'printer-fixed', 'unique'];
  if (devices.some((d) => d.id === 'server')) needs.push('server-fixed');
  if (devices.some((d) => d.id === 'sw2')) needs.push('no-loop');
  if (devices.some((d) => d.id === 'ap')) needs.push('wifi-staff', 'guest-apart');

  let start: Build = { cables: [], conf };
  if (kind === 'fix') {
    const good = solve({ kind, level, seed, fault: null, company, town, net, devices, start, needs, answers: { fault: null } });
    const f = fault ?? BUILD_FAULTS[Math.floor(r() * BUILD_FAULTS.length)]!;
    start = breakIt(good, f, net);
    fault = f;
  }
  return { kind, level, seed, fault: kind === 'fix' ? fault : null, company, town, net, devices, start, needs, answers: { fault: kind === 'fix' && fault ? BUILD_FAULT_LABEL[fault] : null } };
}

/** A correct network for the office: what an expert would build (used for "fix" jobs and in tests). */
export function solve(c: BuildCase): Build {
  const has = (id: string) => c.devices.some((d) => d.id === id);
  const cables: [string, string][] = [['router', 'sw1']];
  if (has('sw2')) cables.push(['sw1', 'sw2']);
  for (const d of c.devices) {
    if (d.kind === 'pc') cables.push([has('sw2') && Number(d.id.slice(2)) > 2 ? 'sw2' : 'sw1', d.id]);
    if (d.kind === 'printer') cables.push([has('sw2') ? 'sw2' : 'sw1', d.id]);
    if (d.kind === 'server') cables.push(['sw1', d.id]);
    if (d.kind === 'ap') cables.push([has('sw2') ? 'sw2' : 'sw1', d.id]);
  }
  const base = `10.0.${c.net}.`;
  const hosts: Record<string, HostConf> = {};
  for (const [id] of Object.entries(c.start.conf.hosts)) hosts[id] = { auto: true, ip: '', gw: '' };
  hosts.printer = { auto: false, ip: `${base}20`, gw: `${base}1` };
  if (has('server')) hosts.server = { auto: false, ip: `${base}10`, gw: `${base}1` };
  const wifi: Record<string, string> = {};
  for (const id of Object.keys(c.start.conf.wifi)) wifi[id] = id === 'guest' ? c.start.conf.ap.guest : c.start.conf.ap.staff;
  return { cables, conf: { ...c.start.conf, router: { ...c.start.conf.router, dhcp: true }, ap: { ...c.start.conf.ap, isolate: true }, hosts, wifi } };
}

function breakIt(b: Build, f: BuildFault, net: number): Build {
  const conf = structuredClone(b.conf);
  let cables = b.cables.map((x) => [...x] as [string, string]);
  switch (f) {
    case 'uplink': cables = cables.filter(([a, z]) => !(a === 'sw1' && z === 'sw2')); break;
    case 'dhcp-off': conf.router.dhcp = false; break;
    case 'printer-in-pool': conf.hosts.printer = { auto: false, ip: `10.0.${net}.120`, gw: `10.0.${net}.1` }; break;
    case 'loop': cables.push(['sw2', 'sw1']); break;
    case 'guest-open': conf.ap.isolate = false; break;
    case 'wrong-gateway': conf.hosts.server = { auto: false, ip: `10.0.${net}.10`, gw: `10.0.${net}.254` }; break;
  }
  return { cables, conf };
}

const key = (a: string, z: string) => (a < z ? `${a}|${z}` : `${z}|${a}`);

/** Why a cable can't go in (or null): no host-to-host cables, ports run out, laptops are Wi-Fi only, no duplicates. */
export function cableProblem(c: BuildCase, b: Build, a: string, z: string): string | null {
  const da = c.devices.find((d) => d.id === a);
  const dz = c.devices.find((d) => d.id === z);
  if (!da || !dz || a === z) return 'Pick two different devices.';
  if (da.kind === 'laptop' || dz.kind === 'laptop') return 'Laptops and phones join the Wi-Fi: they have no network port.';
  if (!INFRA.includes(da.kind) && !INFRA.includes(dz.kind)) return 'Connect devices to a switch or the router, not to each other.';
  if (da.kind === 'ap' && dz.kind === 'ap') return 'Connect the access point to a switch.';
  const used = (id: string) => b.cables.filter(([x, y]) => x === id || y === id).length;
  if (!INFRA.includes(da.kind) || !INFRA.includes(dz.kind)) {
    const host = INFRA.includes(da.kind) ? z : a;
    if (used(host) >= 1) return 'That device is already plugged in.';
  }
  if (used(a) >= PORTS[da.kind] || used(z) >= PORTS[dz.kind]) return 'No free port left on that device.';
  if (b.cables.some(([x, y]) => key(x, y) === key(a, z)) && !(da.kind === 'switch' && dz.kind === 'switch')) return 'Those two are already connected.';
  return null;
}

/** Devices wired to the router (through switches and the access point). */
function wired(b: Build): Set<string> {
  const seen = new Set(['router']);
  const todo = ['router'];
  while (todo.length) {
    const n = todo.pop()!;
    for (const [a, z] of b.cables) {
      const o = a === n ? z : z === n ? a : null;
      if (o && !seen.has(o)) { seen.add(o); todo.push(o); }
    }
  }
  return seen;
}

export interface Addr { ip: string | null; gw: string | null; how: 'dhcp' | 'fixed' | 'none' | 'apipa' }

/** Who has which address: fixed ones as typed; DHCP leases from the pool in device order, if the router hands them out. */
export function addresses(c: BuildCase, b: Build): Record<string, Addr> {
  const w = wired(b);
  const base = `10.0.${c.net}.`;
  const out: Record<string, Addr> = {};
  const fixed = new Set(Object.values(b.conf.hosts).filter((h) => !h.auto).map((h) => h.ip));
  let next = b.conf.router.pool[0];
  const lease = () => {
    while (fixed.has(`${base}${next}`) && next <= b.conf.router.pool[1]) next++;
    return next <= b.conf.router.pool[1] ? `${base}${next++}` : null;
  };
  const apUp = w.has('ap');
  for (const d of c.devices) {
    if (d.kind === 'pc' || d.kind === 'printer' || d.kind === 'server') {
      const h = b.conf.hosts[d.id]!;
      if (!w.has(d.id)) out[d.id] = { ip: null, gw: null, how: 'none' };
      else if (!h.auto) out[d.id] = { ip: h.ip || null, gw: h.gw || null, how: 'fixed' };
      else if (b.conf.router.dhcp) { const ip = lease(); out[d.id] = ip ? { ip, gw: b.conf.router.lan, how: 'dhcp' } : { ip: null, gw: null, how: 'apipa' }; }
      else out[d.id] = { ip: null, gw: null, how: 'apipa' };
    }
    if (d.kind === 'laptop') {
      const ssid = b.conf.wifi[d.id] ?? '';
      if (!apUp || ssid === '') out[d.id] = { ip: null, gw: null, how: 'none' };
      else if (ssid === b.conf.ap.guest) out[d.id] = { ip: `192.168.50.${100 + Object.keys(out).length}`, gw: '192.168.50.1', how: 'dhcp' };
      else if (b.conf.router.dhcp) { const ip = lease(); out[d.id] = ip ? { ip, gw: b.conf.router.lan, how: 'dhcp' } : { ip: null, gw: null, how: 'apipa' }; }
      else out[d.id] = { ip: null, gw: null, how: 'apipa' };
    }
  }
  return out;
}

const loop = (b: Build) => {
  const seen = new Set<string>();
  for (const [a, z] of b.cables) {
    if (a.startsWith('sw') && z.startsWith('sw')) { const k = key(a, z); if (seen.has(k)) return true; seen.add(k); }
  }
  return false;
};

/** Can device `from` reach `to` ('internet' for the outside world)? A loop brings the whole network down. */
export function reaches(c: BuildCase, b: Build, from: string, to: string): boolean {
  if (loop(b)) return false;
  const ad = addresses(c, b);
  const a = ad[from];
  if (!a?.ip) return false;
  const guest = c.devices.some((d) => d.id === from && d.kind === 'laptop') && b.conf.wifi[from] === b.conf.ap.guest;
  const lan = (x: Addr | undefined) => !!x?.ip && x.ip.startsWith(`10.0.${c.net}.`) && x.ip !== b.conf.router.lan;
  const dup = (ip: string) => Object.values(ad).filter((x) => x.ip === ip).length > 1;
  if (dup(a.ip)) return false;
  if (to === 'internet') return guest || (lan(a) && a.gw === b.conf.router.lan);
  const t = ad[to];
  if (!t?.ip || dup(t.ip) || !lan(t)) return false;
  if (guest) return !b.conf.ap.isolate; // guests reach the office only if the access point lets them
  return lan(a);
}

/** Each need, met or not, for the network as it stands. */
export function check(c: BuildCase, b: Build): Record<Need, boolean> {
  const ad = addresses(c, b);
  const base = `10.0.${c.net}.`;
  const inPool = (ip: string) => { const n = Number(ip.split('.')[3]); return ip.startsWith(base) && n >= b.conf.router.pool[0] && n <= b.conf.router.pool[1]; };
  const fixedOk = (id: string) => { const h = b.conf.hosts[id]; const a = ad[id]; return !!h && !h.auto && !!a?.ip && a.ip.startsWith(base) && !inPool(a.ip) && a.ip !== b.conf.router.lan && a.gw === b.conf.router.lan; };
  const ips = Object.values(ad).map((x) => x.ip).filter((x): x is string => !!x);
  const users = c.devices.filter((d) => d.kind === 'pc' || (d.kind === 'laptop' && d.id !== 'guest'));
  const out = {
    internet: users.every((d) => reaches(c, b, d.id, 'internet')),
    'printer-fixed': fixedOk('printer'),
    'server-fixed': fixedOk('server'),
    unique: new Set(ips).size === ips.length && !ips.includes(b.conf.router.lan),
    'no-loop': !loop(b),
    'wifi-staff': c.devices.filter((d) => d.kind === 'laptop' && d.id !== 'guest').every((d) => b.conf.wifi[d.id] === b.conf.ap.staff && !!ad[d.id]?.ip),
    'guest-apart': !c.devices.some((d) => d.id === 'guest') || (reaches(c, b, 'guest', 'internet') && !reaches(c, b, 'guest', c.devices.some((d) => d.id === 'server') ? 'server' : 'printer')),
  } satisfies Record<Need, boolean>;
  return out;
}

/** Every need of this job is met. */
export const done = (c: BuildCase, b: Build) => { const r = check(c, b); return c.needs.every((n) => r[n]); };

/** Everything that needs a cable is plugged into the network, with no loop (the "connect" step of a build job). */
export function wiredUp(c: BuildCase, b: Build): boolean {
  const w = wired(b);
  return !loop(b) && c.devices.filter((d) => d.kind !== 'laptop' && d.kind !== 'router').every((d) => w.has(d.id));
}
