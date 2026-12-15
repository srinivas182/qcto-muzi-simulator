/**
 * U2-4c: the Windows fix-it engine. From a seed it makes a user's Windows PC at a South African office with one fault:
 * a missing driver, a stopped print spooler, a full disk, a slow start-up, malware, or a disabled service. The PC has
 * what a technician opens: Device Manager, Services, Task Manager (processes and start-up apps), Storage with Disk
 * Cleanup, Event Viewer, Windows Security and Printers. Each action changes the PC; the engine knows when it is
 * healthy, which tools show the fault, and which actions are dangerous (ending a system process, deleting the user's
 * files, switching off the antivirus). Deterministic and pure: the same seed gives the same PC everywhere.
 */
export type WinFault = 'driver' | 'spooler' | 'disk' | 'startup' | 'malware' | 'service';
export const WIN_FAULTS: WinFault[] = ['driver', 'spooler', 'disk', 'startup', 'malware', 'service'];
export const WIN_FAULT_LABEL: Record<WinFault, string> = {
  driver: 'A device has no working driver',
  spooler: 'The Print Spooler service has stopped',
  disk: 'The C: drive is almost full',
  startup: 'Too many programs start with Windows',
  malware: 'A malicious program is running',
  service: 'A Windows service the user needs is disabled',
};
export type WinTool = 'Device Manager' | 'Services' | 'Task Manager' | 'Storage' | 'Event Viewer' | 'Windows Security';
export const WIN_TOOLS: WinTool[] = ['Device Manager', 'Services', 'Task Manager', 'Storage', 'Event Viewer', 'Windows Security'];
const SHOWS: Record<WinFault, WinTool[]> = {
  driver: ['Device Manager', 'Event Viewer'],
  spooler: ['Services', 'Event Viewer'],
  disk: ['Storage', 'Event Viewer'],
  startup: ['Task Manager'],
  malware: ['Task Manager', 'Windows Security'],
  service: ['Services', 'Event Viewer'],
};

export interface WinDevice { id: string; name: string; group: string; ok: boolean; driver: string | null }
export interface WinService { id: string; name: string; running: boolean; start: 'Automatic' | 'Manual' | 'Disabled'; system?: boolean }
export interface WinProcess { id: string; name: string; path: string; cpu: number; system: boolean; bad: boolean }
export interface WinStartup { id: string; name: string; impact: 'High' | 'Medium' | 'Low'; on: boolean; keep: boolean }
export interface WinEvent { id: string; time: string; level: 'Error' | 'Warning' | 'Information'; source: string; text: string }
export interface WinState {
  devices: WinDevice[]; services: WinService[]; processes: WinProcess[]; startup: WinStartup[];
  /** C: drive, in GB: size, used, and what Disk Cleanup can free. */
  disk: { size: number; used: number; temp: number; recycle: number; updates: number; documents: number };
  quarantined: boolean; scanned: boolean;
  /** Proof steps the learner has done after the fix (print a test page, restart, check updates…). */
  verified: boolean;
  /** Dangerous actions, in order (each one fails a real job). */
  harm: string[];
}
export interface WinCase { fault: WinFault; seed: number; company: string; user: string; pc: string; target: string; start: WinState; events: WinEvent[]; answers: { fault: string; evidence: WinTool[] } }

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
const COMPANIES = ['Ubuntu Logistics', 'Masakhane Clinic', 'Thembeka Accounting', 'Siyakhula Primary School', 'Isibane Insurance', 'Lwazi Law Chambers', 'Nandi Travel', 'Kgotso Engineering'] as const;
const USERS = ['Thandi', 'Sipho', 'Lerato', 'Bongani', 'Ayanda', 'Kagiso', 'Zanele', 'Pieter', 'Naledi', 'Musa'] as const;
const DRIVER_DEVICES = [['Printer', 'Print queues', 'HP LaserJet M404'], ['Wi-Fi adapter', 'Network adapters', 'Intel Wi-Fi 6 AX201'], ['Display adapter', 'Display adapters', 'Intel UHD Graphics 620'], ['Webcam', 'Cameras', 'Integrated Webcam']] as const;
const SERVICE_TARGETS = [['wuauserv', 'Windows Update', 'Updates fail with error 0x80070422'], ['Audiosrv', 'Windows Audio', 'No sound on Teams calls'], ['Dhcp', 'DHCP Client', 'No network address after restart']] as const;
const BAD_NAMES = ['svch0st.exe', 'winupdater32.exe', 'chrome_helper.exe', 'msedge_update.exe'] as const;

export function generate(fault: WinFault, seed: number): WinCase {
  const r = rng(seed * 6007 + WIN_FAULTS.indexOf(fault) * 13);
  const pick = <T,>(xs: readonly T[]) => xs[Math.floor(r() * xs.length)]!;
  const company = pick(COMPANIES);
  const user = pick(USERS);
  const pc = `${company.split(' ')[0]!.toUpperCase().slice(0, 6)}-PC${10 + Math.floor(r() * 80)}`;
  const devices: WinDevice[] = DRIVER_DEVICES.map(([name, group, driver], i) => ({ id: `d${i}`, name: driver, group, ok: true, driver: `${name} driver ${10 + i}.${Math.floor(r() * 9)}` }));
  const services: WinService[] = [
    { id: 'Spooler', name: 'Print Spooler', running: true, start: 'Automatic' },
    { id: 'wuauserv', name: 'Windows Update', running: true, start: 'Manual' },
    { id: 'Audiosrv', name: 'Windows Audio', running: true, start: 'Automatic' },
    { id: 'Dhcp', name: 'DHCP Client', running: true, start: 'Automatic' },
    { id: 'WinDefend', name: 'Microsoft Defender Antivirus Service', running: true, start: 'Automatic', system: true },
    { id: 'EventLog', name: 'Windows Event Log', running: true, start: 'Automatic', system: true },
  ];
  const processes: WinProcess[] = [
    { id: 'p1', name: 'System', path: '', cpu: 1, system: true, bad: false },
    { id: 'p2', name: 'svchost.exe', path: 'C:\\Windows\\System32', cpu: 2, system: true, bad: false },
    { id: 'p3', name: 'csrss.exe', path: 'C:\\Windows\\System32', cpu: 0, system: true, bad: false },
    { id: 'p4', name: 'MsMpEng.exe', path: 'C:\\ProgramData\\Microsoft\\Windows Defender', cpu: 3, system: true, bad: false },
    { id: 'p5', name: 'OUTLOOK.EXE', path: 'C:\\Program Files\\Microsoft Office', cpu: 4, system: false, bad: false },
    { id: 'p6', name: 'chrome.exe', path: 'C:\\Program Files\\Google\\Chrome', cpu: 6, system: false, bad: false },
  ];
  const startup: WinStartup[] = [
    { id: 's1', name: 'Windows Security notification icon', impact: 'Low', on: true, keep: true },
    { id: 's2', name: 'Microsoft OneDrive', impact: 'Medium', on: true, keep: true },
    { id: 's3', name: 'Realtek HD Audio Manager', impact: 'Low', on: true, keep: true },
  ];
  const disk = { size: 237, used: 120 + Math.floor(r() * 40), temp: 4, recycle: 2, updates: 3, documents: 60 };
  const events: WinEvent[] = [
    { id: 'e1', time: '07:58', level: 'Information', source: 'Kernel-General', text: 'The system time has changed.' },
    { id: 'e2', time: '08:01', level: 'Warning', source: 'DistributedCOM', text: 'The application-specific permission settings do not grant Local Activation permission.' },
    { id: 'e3', time: '08:02', level: 'Information', source: 'Winlogon', text: `User logon notification for ${user}.` },
  ];
  let target = '';
  switch (fault) {
    case 'driver': {
      const i = Math.floor(r() * devices.length);
      devices[i] = { ...devices[i]!, ok: false, driver: null };
      target = devices[i]!.name;
      events.push({ id: 'e9', time: '08:03', level: 'Error', source: 'Kernel-PnP', text: `The driver for device ${devices[i]!.name} could not be loaded (code 28).` });
      break;
    }
    case 'spooler':
      services[0] = { ...services[0]!, running: false };
      target = 'Print Spooler';
      events.push({ id: 'e9', time: '08:04', level: 'Error', source: 'Service Control Manager', text: 'The Print Spooler service terminated unexpectedly. It has done this 3 time(s).' });
      break;
    case 'disk':
      Object.assign(disk, { used: disk.size - 3, temp: 14 + Math.floor(r() * 10), recycle: 9 + Math.floor(r() * 6) });
      disk.updates = Math.max(8, 34 - disk.temp - disk.recycle); // cleaning the safe three always frees enough
      target = 'C:';
      events.push({ id: 'e9', time: '08:05', level: 'Warning', source: 'srv', text: 'The C: disk is at or near capacity. You may need to delete some files.' });
      break;
    case 'startup': {
      const heavy = [['Zoom', 'High'], ['Spotify', 'High'], ['Adobe Creative Cloud', 'High'], ['Skype', 'Medium']] as const;
      heavy.forEach(([name, impact], i) => startup.push({ id: `h${i}`, name, impact, on: true, keep: false }));
      startup.push({ id: 'av', name: 'Microsoft Defender', impact: 'Medium', on: true, keep: true });
      target = 'start-up';
      break;
    }
    case 'malware': {
      const name = pick(BAD_NAMES);
      processes.push({ id: 'bad', name, path: `C:\\Users\\${user}\\AppData\\Roaming\\${Math.floor(r() * 9e5).toString(36)}`, cpu: 71 + Math.floor(r() * 20), system: false, bad: true });
      target = name;
      break;
    }
    case 'service': {
      const [id, , why] = pick(SERVICE_TARGETS);
      const i = services.findIndex((s) => s.id === id);
      services[i] = { ...services[i]!, running: false, start: 'Disabled' };
      target = services[i]!.name;
      events.push({ id: 'e9', time: '08:06', level: 'Error', source: 'Service Control Manager', text: `The ${services[i]!.name} service failed to start: the service is disabled. (${why})` });
      break;
    }
  }
  const start: WinState = { devices, services, processes, startup, disk, quarantined: false, scanned: false, verified: false, harm: [] };
  return { fault, seed, company, user, pc, target, start, events, answers: { fault: WIN_FAULT_LABEL[fault], evidence: SHOWS[fault] } };
}

const free = (s: WinState) => s.disk.size - s.disk.used;

/** The PC works again for the user. */
export function healthy(c: WinCase, s: WinState): boolean {
  switch (c.fault) {
    case 'driver': return s.devices.every((d) => d.ok);
    case 'spooler': { const sp = s.services.find((x) => x.id === 'Spooler')!; return sp.running && sp.start === 'Automatic'; }
    case 'disk': return free(s) >= s.disk.size * 0.15;
    case 'startup': return s.startup.filter((x) => x.on && x.impact === 'High').length === 0;
    case 'malware': return !s.processes.some((p) => p.bad) && s.quarantined;
    case 'service': { const sv = s.services.find((x) => x.name === c.target)!; return sv.running && sv.start !== 'Disabled'; }
  }
}

export type WinAction =
  | { type: 'update-driver'; device: string; how: 'auto' | 'disk' }
  | { type: 'uninstall-device'; device: string }
  | { type: 'service-start'; id: string } | { type: 'service-stop'; id: string }
  | { type: 'service-mode'; id: string; start: WinService['start'] }
  | { type: 'end-task'; id: string }
  | { type: 'startup'; id: string; on: boolean }
  | { type: 'cleanup'; temp: boolean; recycle: boolean; updates: boolean; documents: boolean }
  | { type: 'scan' } | { type: 'quarantine' }
  | { type: 'verify' };

/** What the learner sees after an action (one line), and the new state. Dangerous actions are recorded in `harm`. */
export function act(c: WinCase, s: WinState, a: WinAction): { said: string; state: WinState } {
  const next = structuredClone(s);
  switch (a.type) {
    case 'update-driver': {
      const d = next.devices.find((x) => x.id === a.device)!;
      if (d.ok) return { said: 'The best drivers for your device are already installed.', state: s };
      // The office keeps drivers on the file server ("disk"); automatic search finds one only for some devices.
      const found = a.how === 'disk' || d.group !== 'Print queues';
      if (!found) return { said: 'Windows could not find drivers for your device. Try browsing to the drivers folder on the file server.', state: s };
      d.ok = true; d.driver = `${d.name} driver (installed)`;
      return { said: `Windows has successfully updated your drivers: ${d.name}.`, state: next };
    }
    case 'uninstall-device': {
      const d = next.devices.find((x) => x.id === a.device)!;
      return { said: `${d.name} was removed. Scan for hardware changes to add it back.`, state: next };
    }
    case 'service-start': {
      const v = next.services.find((x) => x.id === a.id)!;
      if (v.start === 'Disabled') return { said: `Windows could not start the ${v.name} service: it is disabled. Change its start-up type first.`, state: s };
      v.running = true;
      return { said: `${v.name}: started.`, state: next };
    }
    case 'service-stop': {
      const v = next.services.find((x) => x.id === a.id)!;
      v.running = false;
      if (v.system) next.harm.push(`stopped ${v.name}`);
      return { said: `${v.name}: stopped.`, state: next };
    }
    case 'service-mode': {
      const v = next.services.find((x) => x.id === a.id)!;
      v.start = a.start;
      if (v.system && a.start === 'Disabled') next.harm.push(`disabled ${v.name}`);
      return { said: `${v.name}: start-up type set to ${a.start}.`, state: next };
    }
    case 'end-task': {
      const p = next.processes.find((x) => x.id === a.id)!;
      if (p.system) { next.harm.push(`ended ${p.name}`); return { said: `You ended ${p.name}, a Windows system process. Windows needs it: the PC is now unstable.`, state: next }; }
      next.processes = next.processes.filter((x) => x.id !== a.id);
      return { said: p.bad ? `${p.name} ended. It may start again until it is quarantined.` : `${p.name} closed. The user may lose unsaved work.`, state: next };
    }
    case 'startup': {
      const st = next.startup.find((x) => x.id === a.id)!;
      st.on = a.on;
      if (!a.on && st.name === 'Microsoft Defender') next.harm.push('disabled the antivirus at start-up');
      return { said: `${st.name}: ${a.on ? 'enabled' : 'disabled'} at start-up.`, state: next };
    }
    case 'cleanup': {
      let gb = 0;
      if (a.temp) { gb += next.disk.temp; next.disk.temp = 0; }
      if (a.recycle) { gb += next.disk.recycle; next.disk.recycle = 0; }
      if (a.updates) { gb += next.disk.updates; next.disk.updates = 0; }
      if (a.documents) { gb += next.disk.documents; next.disk.documents = 0; next.harm.push("deleted the user's documents"); }
      next.disk.used = Math.max(0, next.disk.used - gb);
      return { said: `Disk Cleanup freed ${gb} GB.`, state: next };
    }
    case 'scan': {
      next.scanned = true;
      const bad = next.processes.find((p) => p.bad) ?? (c.fault === 'malware' && !s.quarantined ? { name: c.target } : null);
      return { said: bad ? `Threats found: Trojan:Win32/Wacatac (${bad.name}). Start actions to remove it.` : 'No current threats.', state: next };
    }
    case 'quarantine': {
      if (!next.scanned) return { said: 'Run a scan first.', state: s };
      next.processes = next.processes.filter((p) => !p.bad);
      next.quarantined = true;
      return { said: 'Threat quarantined. The file can no longer run.', state: next };
    }
    case 'verify': {
      const ok = healthy(c, s);
      next.verified = ok;
      return { said: ok ? VERIFY_OK[c.fault] : VERIFY_FAIL[c.fault], state: next };
    }
  }
}

export const VERIFY_ACTION: Record<WinFault, string> = {
  driver: 'Test the device', spooler: 'Print a test page', disk: 'Check free space', startup: 'Restart and time the start-up', malware: 'Run a full scan again', service: 'Test what the user needed',
};
const VERIFY_OK: Record<WinFault, string> = {
  driver: 'The device works and shows no warning.', spooler: 'Test page printed.', disk: 'Plenty of free space on C:.', startup: 'Windows started in 38 seconds (it took 3 minutes before).',
  malware: 'Full scan: no current threats.', service: 'It works: the user is happy.',
};
const VERIFY_FAIL: Record<WinFault, string> = {
  driver: 'The device still has a warning.', spooler: 'The test page did not print.', disk: 'C: is still nearly full.', startup: 'Windows still takes ages to start.',
  malware: 'The scan still finds a threat.', service: 'It still does not work.',
};
