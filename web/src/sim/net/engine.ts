/**
 * U2-4a: the network troubleshooting engine. From a seed it makes a small South African office (its network, file
 * server, printer and a user's PC) with one fault on the PC's connection, and a Windows command prompt that answers
 * like the real one: ipconfig, ping, nslookup, tracert, arp and netsh show what is wrong, and ipconfig /renew,
 * netsh and the PC's own settings fix it. Deterministic: the same seed gives the same office on every device, in CI
 * and in the stored jobs; the answers are worked out here, never written by hand or by AI. Pure, so unit-tested.
 */
export type NetFault = 'cable' | 'apipa' | 'gateway' | 'dns' | 'clash' | 'wifi';
export const FAULTS: NetFault[] = ['cable', 'apipa', 'gateway', 'dns', 'clash', 'wifi'];

/** The diagnosis choices, in this order on every screen. */
export const FAULT_LABEL: Record<NetFault, string> = {
  cable: 'The network cable is unplugged',
  apipa: 'The PC did not get an address from DHCP',
  gateway: 'The default gateway is wrong',
  dns: 'The DNS server is wrong',
  clash: 'Another device has the same IP address',
  wifi: 'The PC is on the wrong Wi-Fi network',
};

/** The commands a learner can name as their evidence, in this order. */
export const EVIDENCE = ['ipconfig', 'ping', 'nslookup', 'tracert', 'arp', 'netsh wlan'] as const;
export type Evidence = (typeof EVIDENCE)[number];

/** Which commands show each fault (any one is right). */
const SHOWS: Record<NetFault, Evidence[]> = {
  cable: ['ipconfig'],
  apipa: ['ipconfig'],
  gateway: ['ipconfig', 'ping', 'tracert'],
  dns: ['nslookup', 'ipconfig'],
  clash: ['ipconfig', 'arp'],
  wifi: ['netsh wlan', 'ipconfig'],
};

export interface Office {
  company: string; town: string; user: string;
  /** Third octet of 10.0.x.0/24. */
  net: number;
  gateway: string; dns: string; fileServer: string; fileName: string; printer: string; staffSsid: string; guestSsid: string;
}
export interface PcNet {
  host: string; mac: string; wifi: boolean;
  /** Ethernet: cable in. Wi-Fi: connected to `ssid`. */
  link: boolean; ssid: string | null;
  dhcp: boolean; ip: string | null; mask: string; gateway: string | null; dns: string | null;
}
export interface NetAnswers { fault: string; evidence: Evidence[] }
export interface NetCase { fault: NetFault; seed: number; office: Office; pc: PcNet; answers: NetAnswers }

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

const COMPANIES = [['Ubuntu Logistics', 'Pinetown'], ['Masakhane Clinic', 'Soweto'], ['Thembeka Accounting', 'Polokwane'], ['Siyakhula Primary School', 'Mthatha'],
  ['Isibane Insurance', 'East London'], ['Kgotso Bank branch', 'Mahikeng'], ['Lwazi Law Chambers', 'Durban'], ['Nandi Travel', 'Bloemfontein']] as const;
const USERS = ['Thandi', 'Sipho', 'Lerato', 'Bongani', 'Ayanda', 'Kagiso', 'Zanele', 'Pieter', 'Naledi', 'Musa'] as const;

export function generate(fault: NetFault, seed: number): NetCase {
  const r = rng(seed * 7919 + FAULTS.indexOf(fault));
  const pick = <T,>(xs: readonly T[]) => xs[Math.floor(r() * xs.length)]!;
  const [company, town] = pick(COMPANIES);
  const net = 2 + Math.floor(r() * 200);
  const p = (h: number) => `10.0.${net}.${h}`;
  const short = company.split(' ')[0]!.toUpperCase();
  const office: Office = {
    company, town, user: pick(USERS), net, gateway: p(1), dns: p(10), fileServer: p(10), fileName: `${short.toLowerCase()}-files`,
    printer: p(20 + Math.floor(r() * 30)), staffSsid: `${short}-STAFF`, guestSsid: `${short}-GUEST`,
  };
  const host = `${short.slice(0, 6)}-PC${String(10 + Math.floor(r() * 80)).padStart(2, '0')}`;
  const mac = Array.from({ length: 6 }, () => Math.floor(r() * 256).toString(16).padStart(2, '0').toUpperCase()).join('-');
  const wifi = fault === 'wifi' || r() < 0.3;
  const lease = p(100 + Math.floor(r() * 90));
  const healthy: PcNet = { host, mac, wifi, link: true, ssid: wifi ? office.staffSsid : null, dhcp: true, ip: lease, mask: '255.255.255.0', gateway: office.gateway, dns: office.dns };
  const pc: PcNet = { ...healthy };
  switch (fault) {
    case 'cable': Object.assign(pc, { wifi: false, ssid: null, link: false, ip: null, gateway: null, dns: null }); break;
    case 'apipa': Object.assign(pc, { ip: `169.254.${1 + Math.floor(r() * 250)}.${1 + Math.floor(r() * 250)}`, mask: '255.255.0.0', gateway: null, dns: null }); break;
    case 'gateway': Object.assign(pc, { dhcp: false, ip: p(60 + Math.floor(r() * 30)), gateway: p(254) }); break;
    case 'dns': Object.assign(pc, { dhcp: false, ip: p(60 + Math.floor(r() * 30)), dns: p(11) }); break;
    case 'clash': Object.assign(pc, { dhcp: false, ip: office.printer }); break;
    case 'wifi': Object.assign(pc, { wifi: true, ssid: office.guestSsid, ip: `192.168.88.${100 + Math.floor(r() * 90)}`, gateway: '192.168.88.1', dns: '192.168.88.1' }); break;
  }
  return { fault, seed, office, pc, answers: { fault: FAULT_LABEL[fault], evidence: SHOWS[fault] } };
}

/** The PC as a learner changes it, plus what they have done (for the "prove it works" step). */
export interface NetState { pc: PcNet; leaseFixed: boolean; proved: { name: boolean; server: boolean } }
export const startState = (c: NetCase): NetState => ({ pc: { ...c.pc }, leaseFixed: false, proved: { name: false, server: false } });

const inOffice = (c: NetCase, ip: string | null) => ip !== null && ip.startsWith(`10.0.${c.office.net}.`);
/** The PC is back on the office network the right way. */
export function healthy(c: NetCase, s: NetState): boolean {
  const pc = s.pc;
  return pc.link && (!pc.wifi || pc.ssid === c.office.staffSsid) && inOffice(c, pc.ip) && pc.ip !== c.office.printer && pc.ip !== c.office.gateway && pc.ip !== c.office.fileServer
    && pc.gateway === c.office.gateway && pc.dns === c.office.dns;
}
/** Can the PC reach the office router (link up and a working address on the same network)? */
const local = (c: NetCase, s: NetState) => s.pc.link && s.pc.ip !== null && !s.pc.ip.startsWith('169.254.') && (inOffice(c, s.pc.ip) || (s.pc.wifi && s.pc.ssid === c.office.guestSsid));
const onGuest = (c: NetCase, s: NetState) => s.pc.wifi && s.pc.ssid === c.office.guestSsid;
const clashing = (c: NetCase, s: NetState) => s.pc.ip === c.office.printer;

/** The new state after a lease renewal: DHCP gives a proper office address once the link and network are right. */
function renew(c: NetCase, s: NetState): NetState {
  if (!s.pc.link || !s.pc.dhcp) return s;
  if (onGuest(c, s)) return { ...s, pc: { ...s.pc, ip: c.pc.ip, gateway: '192.168.88.1', dns: '192.168.88.1', mask: '255.255.255.0' } };
  const lease = generate(c.fault, c.seed + 1).pc.ip;
  const ip = lease && lease.startsWith('10.0.') ? `10.0.${c.office.net}.${lease.split('.')[3]}` : `10.0.${c.office.net}.150`;
  return { ...s, leaseFixed: true, pc: { ...s.pc, ip, mask: '255.255.255.0', gateway: c.office.gateway, dns: c.office.dns } };
}

const IP = /^\d{1,3}(\.\d{1,3}){3}$/;
const ADAPTER = /^"?(ethernet|wi-?fi)"?$/i;

/**
 * Run one command at the prompt. Returns what Windows would print and the state after it. Unknown commands get
 * Windows' own "is not recognized" line, so learners meet the real wording.
 */
export function run(c: NetCase, s: NetState, raw: string): { out: string[]; state: NetState } {
  const line = raw.trim().replace(/\s+/g, ' ');
  const cmd = line.toLowerCase();
  const o = c.office;
  const pc = s.pc;
  const adapterName = pc.wifi ? 'Wi-Fi' : 'Ethernet';
  if (cmd === '') return { out: [], state: s };
  if (cmd === 'cls' || cmd === 'clear') return { out: ['\f'], state: s };
  if (cmd === 'help' || cmd === '?') {
    return { out: ['Commands you can use:', '  ipconfig, ipconfig /all, ipconfig /release, ipconfig /renew, ipconfig /flushdns',
      '  ping <name or IP>, nslookup <name>, tracert <name or IP>, arp -a, netsh wlan show interfaces',
      '  netsh interface ip set address "Ethernet" dhcp', '  netsh interface ip set address "Ethernet" static <ip> <mask> <gateway>',
      '  netsh interface ip set dns "Ethernet" dhcp', '  netsh interface ip set dns "Ethernet" static <ip>'], state: s };
  }
  if (cmd === 'hostname') return { out: [pc.host], state: s };
  if (cmd === 'ipconfig' || cmd === 'ipconfig /all') {
    const all = cmd.endsWith('/all');
    const head = pc.wifi ? 'Wireless LAN adapter Wi-Fi:' : 'Ethernet adapter Ethernet:';
    const out = ['', 'Windows IP Configuration', ...(all ? ['', `   Host Name . . . . . . . . . . . . : ${pc.host}`] : []), '', head, ''];
    if (!pc.link) {
      out.push('   Media State . . . . . . . . . . . : Media disconnected', '   Connection-specific DNS Suffix  . : ');
      if (all) out.push(`   Physical Address. . . . . . . . . : ${pc.mac}`, `   DHCP Enabled. . . . . . . . . . . : ${pc.dhcp ? 'Yes' : 'No'}`);
      return { out, state: s };
    }
    out.push('   Connection-specific DNS Suffix  . : ' + (onGuest(c, s) ? '' : 'office.local'));
    if (all) out.push(`   Physical Address. . . . . . . . . : ${pc.mac}`, `   DHCP Enabled. . . . . . . . . . . : ${pc.dhcp ? 'Yes' : 'No'}`);
    const apipa = pc.ip?.startsWith('169.254.');
    out.push(`   ${apipa ? 'Autoconfiguration IPv4 Address' : 'IPv4 Address'}. . . . . . . . . . . : ${pc.ip}${clashing(c, s) ? '(Duplicate)' : all ? '(Preferred)' : ''}`,
      `   Subnet Mask . . . . . . . . . . . : ${pc.mask}`, `   Default Gateway . . . . . . . . . : ${pc.gateway ?? ''}`);
    if (all) out.push(`   DNS Servers . . . . . . . . . . . : ${pc.dns ?? ''}`, ...(pc.wifi ? [`   SSID. . . . . . . . . . . . . . . : ${pc.ssid}`] : []));
    return { out, state: s };
  }
  if (cmd === 'ipconfig /release') {
    if (!pc.link) return { out: ['', `An error occurred while releasing interface ${adapterName} : The media is disconnected.`], state: s };
    if (!pc.dhcp) return { out: ['', `The operation failed as no adapter is in the state permissible for this operation.`], state: s };
    return { out: ['', 'Windows IP Configuration', '', `${pc.wifi ? 'Wireless LAN adapter Wi-Fi' : 'Ethernet adapter Ethernet'}:`, '', '   IPv4 Address. . . . . . . . . . . : ', `   Default Gateway . . . . . . . . . : `],
      state: { ...s, pc: { ...pc, ip: null, gateway: null, dns: null } } };
  }
  if (cmd === 'ipconfig /renew') {
    if (!pc.link) return { out: ['', `An error occurred while renewing interface ${adapterName} : The media is disconnected.`], state: s };
    if (!pc.dhcp) return { out: ['', 'The operation failed as no adapter is in the state permissible for this operation.'], state: s };
    const next = renew(c, s);
    return { out: ['', 'Windows IP Configuration', '', `${pc.wifi ? 'Wireless LAN adapter Wi-Fi' : 'Ethernet adapter Ethernet'}:`, '', `   IPv4 Address. . . . . . . . . . . : ${next.pc.ip}`,
      `   Subnet Mask . . . . . . . . . . . : ${next.pc.mask}`, `   Default Gateway . . . . . . . . . : ${next.pc.gateway}`], state: next };
  }
  if (cmd === 'ipconfig /flushdns') return { out: ['', 'Windows IP Configuration', '', 'Successfully flushed the DNS Resolver Cache.'], state: s };
  if (cmd === 'arp -a') {
    if (!local(c, s)) return { out: ['No ARP Entries Found.'], state: s };
    const gw = onGuest(c, s) ? '192.168.88.1' : o.gateway;
    const rows = [`Interface: ${pc.ip} --- 0x${pc.wifi ? 'c' : '7'}`, '  Internet Address      Physical Address      Type', `  ${gw.padEnd(22)}00-1e-42-0a-${o.net.toString(16).padStart(2, '0')}-01     dynamic`];
    if (!onGuest(c, s)) rows.push(`  ${o.fileServer.padEnd(22)}00-15-5d-0a-${o.net.toString(16).padStart(2, '0')}-0a     dynamic`, `  ${o.printer.padEnd(22)}${clashing(c, s) ? 'b8-27-eb-44-1c-9f' : '3c-2a-f4-44-1c-9f'}     dynamic`);
    return { out: rows, state: s };
  }
  if (cmd === 'netsh wlan show interfaces' || cmd === 'netsh wlan show interface') {
    if (!pc.wifi) return { out: ['There is no wireless interface on the system.'], state: s };
    return { out: ['', 'There is 1 interface on the system:', '', '    Name                   : Wi-Fi', `    State                  : ${pc.link ? 'connected' : 'disconnected'}`,
      ...(pc.link ? [`    SSID                   : ${pc.ssid}`, '    Radio type             : 802.11ac', '    Signal                 : 86%'] : [])], state: s };
  }
  const connect = /^netsh wlan connect (?:name=)?"?([^"]+)"?$/i.exec(line);
  if (connect) {
    const ssid = connect[1]!.trim();
    if (!pc.wifi) return { out: ['There is no wireless interface on the system.'], state: s };
    if (ssid.toUpperCase() !== o.staffSsid && ssid.toUpperCase() !== o.guestSsid) return { out: [`There is no profile "${ssid}" assigned to the specified interface.`], state: s };
    const next = { ...s, pc: { ...pc, link: true, ssid: ssid.toUpperCase() } };
    return { out: ['Connection request was completed successfully.'], state: ssid.toUpperCase() === o.staffSsid ? renew(c, { ...next, pc: { ...next.pc, dhcp: true } }) : next };
  }
  const setAddr = /^netsh interface ip(?:v4)? set address (?:name=)?("?[\w-]+"?) (dhcp|static (\S+) (\S+) (\S+))$/i.exec(line);
  if (setAddr) {
    if (!ADAPTER.test(setAddr[1]!)) return { out: ['The filename, directory name, or volume label syntax is incorrect.'], state: s };
    if (setAddr[2]!.toLowerCase() === 'dhcp') {
      const next = renew(c, { ...s, pc: { ...pc, dhcp: true } });
      return { out: pc.dhcp ? ['DHCP is already enabled on this interface.'] : [''], state: { ...next, pc: { ...next.pc, dns: pc.dns !== null && pc.dns !== c.office.dns && !pc.dhcp ? pc.dns : next.pc.dns } } };
    }
    const [ip, mask, gw] = [setAddr[3]!, setAddr[4]!, setAddr[5]!];
    if (![ip, mask, gw].every((x) => IP.test(x))) return { out: ['The parameter is incorrect.'], state: s };
    return { out: [''], state: { ...s, pc: { ...pc, dhcp: false, ip, mask, gateway: gw } } };
  }
  const setDns = /^netsh interface ip(?:v4)? set dns(?:servers)? (?:name=)?("?[\w-]+"?) (dhcp|static (\S+))(?: primary)?$/i.exec(line);
  if (setDns) {
    if (!ADAPTER.test(setDns[1]!)) return { out: ['The filename, directory name, or volume label syntax is incorrect.'], state: s };
    if (setDns[2]!.toLowerCase() === 'dhcp') return { out: [''], state: { ...s, pc: { ...pc, dns: pc.dhcp && local(c, s) && !onGuest(c, s) ? o.dns : pc.dns === null ? null : o.dns } } };
    if (!IP.test(setDns[3]!)) return { out: ['The parameter is incorrect.'], state: s };
    return { out: [''], state: { ...s, pc: { ...pc, dns: setDns[3]! } } };
  }
  const ping = /^ping (?:-n \d+ )?(\S+)$/i.exec(line);
  if (ping) return pingOut(c, s, ping[1]!.toLowerCase());
  const look = /^nslookup (\S+)$/i.exec(line);
  if (look) return { out: lookup(c, s, look[1]!.toLowerCase()), state: s };
  const trace = /^tracert (?:-d )?(\S+)$/i.exec(line);
  if (trace) return { out: tracert(c, s, trace[1]!.toLowerCase()), state: s };
  const word = line.split(' ')[0]!;
  return { out: [`'${word}' is not recognized as an internal or external command,`, 'operable program or batch file.'], state: s };
}

/** What a name resolves to from this PC, or null (no DNS answer). */
function resolveName(c: NetCase, s: NetState, name: string): string | null {
  if (IP.test(name)) return name;
  const o = c.office;
  const known: Record<string, string> = { [o.fileName]: o.fileServer, [`${o.fileName}.office.local`]: o.fileServer, 'www.gov.za': '163.195.1.225', 'www.sars.gov.za': '196.15.230.4', 'google.com': '142.250.200.14', 'www.google.com': '142.250.200.4' };
  if (!local(c, s) || s.pc.dns === null) return null;
  if (onGuest(c, s)) return name.startsWith(o.fileName) ? null : known[name] ?? null; // the guest Wi-Fi knows the internet only
  if (s.pc.dns !== o.dns) return null; // the old DNS server is gone
  return known[name] ?? null;
}
/** Where an address is: on the office network, on the internet, or unreachable from here. */
function reach(c: NetCase, s: NetState, ip: string): 'ok' | 'timeout' | 'unreachable' | 'general' {
  const o = c.office;
  if (!s.pc.link) return 'general';
  if (s.pc.ip === null || s.pc.ip.startsWith('169.254.')) return 'unreachable';
  if (onGuest(c, s)) return ip.startsWith(`10.0.${o.net}.`) ? 'timeout' : 'ok';
  const office = ip.startsWith(`10.0.${o.net}.`);
  if (office) return ip === o.gateway || ip === o.fileServer || ip === o.printer || ip === s.pc.ip ? 'ok' : 'timeout';
  return s.pc.gateway === o.gateway ? 'ok' : 'timeout';
}

function pingOut(c: NetCase, s: NetState, target: string): { out: string[]; state: NetState } {
  const ip = resolveName(c, s, target);
  if (ip === null) return { out: [`Ping request could not find host ${target}. Please check the name and try again.`], state: s };
  const r = reach(c, s, ip);
  const head = ['', `Pinging ${IP.test(target) ? ip : `${target} [${ip}]`} with 32 bytes of data:`];
  if (r === 'general') return { out: [...head, ...Array(4).fill('PING: transmit failed. General failure.')], state: s };
  if (r === 'unreachable') return { out: [...head, ...Array(4).fill(`Reply from ${s.pc.ip}: Destination host unreachable.`)], state: s };
  if (r === 'timeout') return { out: [...head, ...Array(4).fill('Request timed out.'), '', `Ping statistics for ${ip}:`, '    Packets: Sent = 4, Received = 0, Lost = 4 (100% loss),'], state: s };
  const ms = ip.startsWith('10.') || ip.startsWith('192.168.') ? 1 : 18;
  const proved = healthy(c, s) ? { name: s.proved.name || !IP.test(target), server: s.proved.server || ip === c.office.fileServer } : s.proved;
  return { out: [...head, ...Array(4).fill(`Reply from ${ip}: bytes=32 time=${ms}ms TTL=${ms === 1 ? 128 : 56}`), '', `Ping statistics for ${ip}:`, '    Packets: Sent = 4, Received = 4, Lost = 0 (0% loss),'], state: { ...s, proved } };
}

function lookup(c: NetCase, s: NetState, name: string): string[] {
  const server = s.pc.dns ?? 'Unknown';
  if (!local(c, s) || s.pc.dns === null) return ['DNS request timed out.', '    timeout was 2 seconds.', `Server:  UnKnown`, `Address:  ${server}`, '', `*** UnKnown can't find ${name}: No response from server`];
  if (!onGuest(c, s) && s.pc.dns !== c.office.dns) return ['DNS request timed out.', '    timeout was 2 seconds.', 'Server:  UnKnown', `Address:  ${server}`, '', `*** Request to UnKnown timed-out`];
  const ip = resolveName(c, s, name);
  const head = [`Server:  ${onGuest(c, s) ? 'router.guest' : `dc1.office.local`}`, `Address:  ${server}`, ''];
  return ip === null ? [...head, `*** ${onGuest(c, s) ? 'router.guest' : 'dc1.office.local'} can't find ${name}: Non-existent domain`] : [...head, `Name:    ${name}`, `Address:  ${ip}`];
}

function tracert(c: NetCase, s: NetState, target: string): string[] {
  const ip = resolveName(c, s, target);
  if (ip === null) return [`Unable to resolve target system name ${target}.`];
  const head = ['', `Tracing route to ${IP.test(target) ? ip : `${target} [${ip}]`}`, 'over a maximum of 30 hops:', ''];
  const r = reach(c, s, ip);
  if (r === 'general') return [...head, 'Transmit error: code 1231.', '', 'Trace complete.'];
  if (r === 'unreachable') return [...head, `  1  ${s.pc.ip}  reports: Destination host unreachable.`, '', 'Trace complete.'];
  const gw = onGuest(c, s) ? '192.168.88.1' : s.pc.gateway ?? '';
  if (r === 'timeout') return [...head, '  1     *        *        *     Request timed out.', '  2     *        *        *     Request timed out.', '  3     *        *        *     Request timed out.', '', `(Gateway ${gw || 'none'} did not answer.)`];
  if (ip.startsWith('10.') || ip.startsWith('192.168.')) return [...head, `  1    <1 ms    <1 ms    <1 ms  ${ip}`, '', 'Trace complete.'];
  return [...head, `  1    <1 ms    <1 ms    <1 ms  ${gw}`, '  2     4 ms     3 ms     4 ms  41.0.0.1', '  3    17 ms    18 ms    17 ms  ' + ip, '', 'Trace complete.'];
}

/** The PC's own controls (not commands): plug the cable back in. */
export function plugIn(s: NetState): NetState {
  return s.pc.wifi ? s : { ...s, pc: { ...s.pc, link: true } };
}
