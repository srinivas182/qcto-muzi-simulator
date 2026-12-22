/**
 * SL-2 (Srini, 22 Dec 2026: "what do students understand from this simulator?"): job words a learner may not know,
 * each with a one-line meaning in everyday words. Steps and lessons mark the first job word in a line with ⓘ; tapping
 * it shows the meaning. Terms are matched as whole words; all-capital terms (VPN, RAM) only in capitals.
 *
 * Meanings are English for now; af/xh/zu meanings are added with the first-language review (see the SL spec).
 */
export type GlossaryGroup = 'it' | 'code';

/** Per group, so a word means the right thing: "branch" is an office in IT support, a line of work in coding. */
export const GLOSSARY: Record<GlossaryGroup, Record<string, string>> = { it: {
  // Help desk and networks
  ticket: 'A record of one person’s problem. You write what you did on it.',
  'work note': 'A short note on the ticket: what you checked and what you did.',
  escalate: 'Pass the problem to a team that can fix it, with what you found.',
  priority: 'How urgent a problem is: how many people it stops, and how soon it matters.',
  ping: 'A quick test: does that computer or router answer?',
  ipconfig: 'A command that shows this computer’s network address and settings.',
  tracert: 'A command that shows each stop on the way to another computer.',
  nslookup: 'A command that checks if a website name turns into an address.',
  gateway: 'The router that connects the computers in a building to other networks.',
  router: 'A box that connects networks, like an office to the internet.',
  'network switch': 'A box that connects the computers in one office with cables.',
  'IP address': 'A computer’s number on the network, like 10.20.4.1.',
  DHCP: 'The service that gives each computer its network address by itself.',
  DNS: 'The service that turns a name like google.com into an address.',
  VPN: 'A safe private connection from a branch or home to the office network.',
  'command prompt': 'A black window where you type commands to the computer.',
  server: 'A computer that serves files, email or programs to many people.',
  backup: 'A copy of files kept safe, to bring back if the originals are lost.',
  MFA: 'Signing in with a password and a second check, like a code on your phone.',
  authenticator: 'A phone app that shows the sign-in codes for MFA.',
  phishing: 'A fake message that tries to trick you into giving a password or paying.',
  malware: 'A harmful program, like a virus.',
  driver: 'A small program that lets Windows use a device, like a printer.',
  firmware: 'The program built into a device, like a router or a phone.',
  // Hardware and safety
  RAM: 'The computer’s short-term memory. It is a small card that clicks into a slot.',
  SSD: 'A fast storage drive with no moving parts.',
  BIOS: 'The first program that runs when a PC starts, before Windows.',
  antistatic: 'Stops the static electricity on your body from damaging parts.',
  'wrist strap': 'A band on your wrist, clipped to the PC, that stops static electricity.',
  multimeter: 'A tool that measures electricity: volts, amps and resistance.',
  'power supply': 'The part inside a PC that turns wall power into power for the parts.',
}, code: {
  // Coding (JavaScript and others)
  function: 'A named set of steps in code that you can run again and again.',
  variable: 'A name that holds a value, like price = 100.',
  string: 'Text in code, written in quotes, like "hello".',
  array: 'A list of values in code, like [1, 2, 3].',
  loop: 'Code that repeats steps for each item in a list.',
  test: 'A small check that runs your code and says if the answer is right.',
  bug: 'A mistake in code that makes it give the wrong answer or stop.',
  repository: 'The folder that keeps a project’s code and its history.',
  commit: 'A saved step in the code’s history, with a short message.',
  branch: 'A separate line of work on the code, so the main code stays safe.',
  merge: 'Join the work on one branch into another.',
  console: 'Where code prints messages while it runs.',
} };

const escape = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const caps = (term: string) => term === term.toUpperCase() && /[A-Z]/.test(term);

/** A line split into plain text and job words (with their meaning). Each job word is marked once, the first time. */
export type GlossaryPart = { text: string; meaning?: string };

const compiled = (Object.keys(GLOSSARY) as GlossaryGroup[]).reduce((acc, g) => {
  const terms = Object.keys(GLOSSARY[g]).sort((a, b) => b.length - a.length);
  acc[g] = { terms, pattern: new RegExp(`(^|[^\\p{L}\\p{N}])(${terms.map(escape).join('|')})(?=$|[^\\p{L}\\p{N}])`, 'giu') };
  return acc;
}, {} as Record<GlossaryGroup, { terms: string[]; pattern: RegExp }>);

/** The glossary group for a scene kit: coding kits use the coding words, everything else the IT support words. */
export const glossaryGroup = (kit: string | undefined): GlossaryGroup => (kit === 'code' || kit === 'git' ? 'code' : 'it');

export function glossaryParts(text: string, group: GlossaryGroup = 'it'): GlossaryPart[] {
  const { terms, pattern } = compiled[group];
  const parts: GlossaryPart[] = [];
  const seen = new Set<string>();
  let at = 0;
  for (const m of text.matchAll(pattern)) {
    const word = m[2]!;
    const term = terms.find((t) => (caps(t) ? t === word : t.toLowerCase() === word.toLowerCase()));
    if (!term || seen.has(term)) continue;
    seen.add(term);
    const start = m.index! + m[1]!.length;
    if (start > at) parts.push({ text: text.slice(at, start) });
    parts.push({ text: word, meaning: GLOSSARY[group][term] });
    at = start + word.length;
  }
  if (at < text.length) parts.push({ text: text.slice(at) });
  return parts;
}

/**
 * SL-2 reading check, the same rules as api/app/Learning/PlainWords.php: a learner-facing line keeps each sentence
 * short. Returns the longest sentence's word count when it is over the limit, else null.
 */
export const PLAIN_LIMITS = { step: 18, line: 25 } as const;

export function sentenceTooLong(text: string, limit: number): number | null {
  const longest = text.split(/(?<=[.!?])\s+/u).map((s) => s.trim().split(/\s+/u).filter(Boolean).length).reduce((a, b) => Math.max(a, b), 0);
  return longest > limit ? longest : null;
}
