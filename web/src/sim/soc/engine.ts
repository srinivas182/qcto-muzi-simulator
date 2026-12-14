/**
 * P4-1: the security-log engine. From a seed it makes a morning of logs at a small South African company (logins,
 * web requests, the firewall, the web proxy and mail) with one real attack trail hidden in the noise, and works out
 * the answers: the attacker's IP, the technique, the first line of the attack, one detail and the right response.
 * Deterministic: the same seed gives the same logs on every device, in CI and in the stored jobs, so the answers
 * are proven, never written by hand or by AI. Pure, so it is unit-tested directly.
 */
export type Attack = 'bruteforce' | 'sqli' | 'portscan' | 'phishing';
export type LogSource = 'auth' | 'web' | 'firewall' | 'proxy' | 'mail';

export interface LogLine { id: string; t: string; src: LogSource; ip: string; text: string }
export interface SocAnswers { ip: string; technique: string; first: string; detail: string; action: string }
export interface SocCase { attack: Attack; seed: number; logs: LogLine[]; answers: SocAnswers }

export const ATTACKS: Attack[] = ['bruteforce', 'sqli', 'portscan', 'phishing'];

/** The technique choices, in this order on every screen. */
export const TECHNIQUES: Record<Attack, string> = {
  bruteforce: 'Password guessing (brute force)',
  sqli: 'SQL injection on the website',
  portscan: 'Port scan',
  phishing: 'Phishing link',
};

/** The response choices. */
export const ACTIONS = [
  'Block the IP address at the firewall',
  'Reset the password and end the sessions',
  'Isolate the computer from the network',
  'Close the alert: no threat',
] as const;

const RIGHT_ACTION: Record<Attack, (typeof ACTIONS)[number]> = {
  bruteforce: 'Reset the password and end the sessions',
  sqli: 'Block the IP address at the firewall',
  portscan: 'Block the IP address at the firewall',
  phishing: 'Isolate the computer from the network',
};

/** What the detail question asks, per attack. */
export const DETAIL: Record<Attack, string> = {
  bruteforce: 'Which account did the attacker get into?',
  sqli: 'Which page was attacked? (for example /search.php)',
  portscan: 'How many different ports were probed?',
  phishing: 'Who clicked the link? (the user name)',
};

const USERS = ['thabo.m', 'lerato.k', 'sipho.d', 'naledi.z', 'pieter.v', 'ayesha.p', 'kagiso.t', 'zanele.n'];
const SITES = ['sars.gov.za', 'takealot.com', 'news24.com', 'office.com', 'fnb.co.za', 'gov.za', 'capitec.co.za'];
const PAGES = ['index.html', 'about.html', 'contact.php', 'products.php', 'search.php', 'login.php', 'track.php'];
const EXTERNAL = ['41.13', '102.65', '196.25', '105.224', '197.80', '154.0'];
const SPOOFS = ['sars-gov-refunds.co', 'fnb-secure-login.net', 'capitec-verify.info', 'gov-za-payments.com'];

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

const clock = (s: number) => [Math.floor(s / 3600), Math.floor(s / 60) % 60, s % 60].map((n) => String(n).padStart(2, '0')).join(':');

export function generate(attack: Attack, seed: number): SocCase {
  const r = rng(seed * 7919 + ATTACKS.indexOf(attack) * 104729);
  const int = (lo: number, hi: number) => lo + Math.floor(r() * (hi - lo + 1));
  const pick = <T,>(xs: readonly T[]): T => xs[Math.floor(r() * xs.length)]!;
  const office = () => `10.0.1.${int(10, 60)}`;
  const external = () => `${pick(EXTERNAL)}.${int(1, 254)}.${int(1, 254)}`;
  const attacker = external();
  const victim = pick(USERS);
  const raw: { s: number; src: LogSource; ip: string; text: string; mark?: 'first' }[] = [];

  // A normal morning: 70 ordinary lines from 08:00.
  let s = 8 * 3600;
  for (let i = 0; i < 70; i++) {
    s += int(5, 75);
    const kind = pick(['auth', 'auth', 'web', 'web', 'firewall', 'proxy', 'proxy', 'mail'] as const);
    const user = pick(USERS);
    const ip = kind === 'web' || kind === 'firewall' ? external() : office();
    if (ip === attacker) continue;
    const text = kind === 'auth'
      ? pick([`Accepted password for ${user} from ${ip} port ${int(40000, 60000)} ssh2`, `session closed for user ${user}`, `Failed password for ${user} from ${ip} port ${int(40000, 60000)} ssh2`, `Accepted password for ${user} from ${ip} port ${int(40000, 60000)} ssh2`])
      : kind === 'web' ? `GET /${pick(PAGES)} 200 ${int(900, 9000)}`
        : kind === 'firewall' ? pick([`ALLOW TCP ${ip}:${int(40000, 60000)} -> 10.0.0.5:443`, `ALLOW TCP ${ip}:${int(40000, 60000)} -> 10.0.0.5:443`, `DENY TCP ${ip}:${int(40000, 60000)} -> 10.0.0.5:23`])
          : kind === 'proxy' ? `${user} GET https://${pick(SITES)}/ 200`
            : `from=<noreply@${pick(SITES)}> to=<${user}@company.co.za> status=delivered`;
    raw.push({ s, src: kind, ip, text });
  }

  // The attack starts somewhere in the morning and runs over a few minutes.
  let a = 8 * 3600 + int(900, 2400);
  let detail = '';
  if (attack === 'bruteforce') {
    const tries = int(8, 14);
    for (let i = 0; i < tries; i++) {
      a += int(1, 3);
      raw.push({ s: a, src: 'auth', ip: attacker, text: `Failed password for ${victim} from ${attacker} port ${int(40000, 60000)} ssh2`, ...(i === 0 ? { mark: 'first' as const } : {}) });
    }
    a += int(1, 3);
    raw.push({ s: a, src: 'auth', ip: attacker, text: `Accepted password for ${victim} from ${attacker} port ${int(40000, 60000)} ssh2` });
    detail = victim;
  } else if (attack === 'sqli') {
    const page = pick(['search.php', 'login.php', 'products.php', 'track.php']);
    // The attacker looks around like a customer first: the first line from this IP is not the attack.
    for (let i = 0; i < 3; i++) {
      a += int(5, 20);
      raw.push({ s: a, src: 'web', ip: attacker, text: `GET /${pick(PAGES)} 200 ${int(900, 9000)}` });
    }
    const payloads = ["id=1'%20OR%20'1'='1", 'id=1%20UNION%20SELECT%20username,password%20FROM%20users--', "id=1';%20DROP%20TABLE%20orders--", 'id=1%20AND%20SLEEP(5)--'];
    const n = int(3, 4);
    for (let i = 0; i < n; i++) {
      a += int(2, 9);
      raw.push({ s: a, src: 'web', ip: attacker, text: `GET /${page}?${payloads[i]} 200 ${int(40000, 250000)}`, ...(i === 0 ? { mark: 'first' as const } : {}) });
    }
    detail = `/${page}`;
  } else if (attack === 'portscan') {
    const ports = [21, 22, 23, 25, 53, 80, 110, 135, 139, 143, 445, 993, 1433, 3306, 3389, 5432, 5900, 8080, 8443, 9200];
    const n = int(10, ports.length);
    // A Fisher-Yates shuffle: the same order on every browser (a random sort comparator is not).
    const shuffled = [...ports];
    for (let i = shuffled.length - 1; i > 0; i--) {
      const j = Math.floor(r() * (i + 1));
      [shuffled[i], shuffled[j]] = [shuffled[j]!, shuffled[i]!];
    }
    const chosen = shuffled.slice(0, n);
    chosen.forEach((p, i) => {
      a += int(0, 1);
      raw.push({ s: a, src: 'firewall', ip: attacker, text: `DENY TCP ${attacker}:${int(40000, 60000)} -> 10.0.0.5:${p}`, ...(i === 0 ? { mark: 'first' as const } : {}) });
    });
    detail = String(n);
  } else {
    const spoof = pick(SPOOFS);
    raw.push({ s: a, src: 'mail', ip: attacker, text: `from=<refunds@${spoof}> to=<${victim}@company.co.za> subject="Your refund is waiting" status=delivered`, mark: 'first' });
    a += int(60, 600);
    raw.push({ s: a, src: 'proxy', ip: attacker, text: `${victim} GET http://${spoof}/claim 200` });
    a += int(5, 40);
    raw.push({ s: a, src: 'proxy', ip: attacker, text: `${victim} GET http://${spoof}/refund-form.exe 200` });
    detail = victim;
  }

  // In time order; a line at the same second keeps the order it was written in.
  const sorted = raw.map((x, i) => ({ ...x, i })).sort((x, y) => x.s - y.s || x.i - y.i);
  const logs: LogLine[] = sorted.map((x, i) => ({ id: `L${String(i + 1).padStart(3, '0')}`, t: clock(x.s), src: x.src, ip: x.ip, text: x.text }));
  const first = logs[sorted.findIndex((x) => x.mark === 'first')]!.id;
  return { attack, seed, logs, answers: { ip: attacker, technique: TECHNIQUES[attack], first, detail, action: RIGHT_ACTION[attack] } };
}
