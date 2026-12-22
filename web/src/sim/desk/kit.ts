/**
 * The desktop kit (Sprint 6.2): look-alike workplace software built from data, so a new screen simulation is a
 * short file, not code, and never breaks when the real software changes. Windows (apps) are made of blocks:
 * list, detail, buttons, field, grid (spreadsheet) and console (terminal). Elements carry the scenario object id
 * they stand for; rules change them with the scenario state. Pure helpers here are tested without a browser.
 */
import { commandAdvice } from '@simuwork/core';
import type { CodeTest } from './code';
import type { FlightMap } from './flight';

export type Tone = 'neutral' | 'good' | 'warn' | 'bad' | 'info';
export interface DeskRule { o: string; is: string | string[]; badge?: string; tone?: Tone; hidden?: boolean; text?: string }
interface El { id?: string; when?: DeskRule[]; hidden?: boolean }
export interface Row extends El { cells: string[]; badge?: string; tone?: Tone }
export type Block =
  | ({ kind: 'list'; title?: string; head?: string[]; rows: Row[] } & El)
  | ({ kind: 'detail'; title?: string; lines: string[] } & El)
  | ({ kind: 'buttons'; items: ({ id: string; label: string; tone?: Tone } & El)[] } & El)
  | ({ kind: 'field'; id: string; label: string; placeholder?: string; multiline?: boolean } & El)
  | ({ kind: 'grid'; cols: string[]; rows: (string | { id: string; value?: string })[][] } & El)
  | ({ kind: 'console'; id: string; banner?: string; prompt?: string; commands: Record<string, string> } & El)
  /** Sprint 11.1: write code until the tests pass; Submit sends "pass" or "fail:k/n" and also runs the `extra` (hidden) tests. */
  | ({ kind: 'code'; id: string; file: string; starter: string; tests: CodeTest[]; extra?: CodeTest[] } & El)
  /** Sprint 11.2: plan a drone flight on a map; Submit sends "ok" or "fail:<rule>". */
  | ({ kind: 'flight'; id: string; map: FlightMap } & El);
export type AppIcon = 'mail' | 'sheet' | 'ticket' | 'terminal' | 'shield' | 'user' | 'book' | 'folder' | 'code' | 'map' | 'chart';
export interface DeskApp { id: string; title: string; icon: AppIcon; blocks: Block[] }
export interface DeskScene { id: string; apps: DeskApp[] }

/** An element's look in a scenario state: later matching rules win. */
export function resolve(el: El & { badge?: string; tone?: Tone }, state: Record<string, string>): { hidden: boolean; badge?: string; tone?: Tone; text?: string } {
  const out: { hidden: boolean; badge?: string; tone?: Tone; text?: string } = { hidden: el.hidden ?? false, badge: el.badge, tone: el.tone };
  for (const r of el.when ?? []) {
    if (!(Array.isArray(r.is) ? r.is : [r.is]).includes(state[r.o] ?? '')) continue;
    if (r.hidden !== undefined) out.hidden = r.hidden;
    if (r.badge !== undefined) out.badge = r.badge;
    if (r.tone !== undefined) out.tone = r.tone;
    if (r.text !== undefined) out.text = r.text;
  }
  return out;
}

/** Every object id a desk scene uses. */
export function deskIds(scene: DeskScene): Set<string> {
  const ids = new Set<string>();
  const add = (x?: string) => { if (x) ids.add(x); };
  for (const app of scene.apps) {
    for (const b of app.blocks) {
      add(b.id);
      if (b.kind === 'list') b.rows.forEach((r) => add(r.id));
      if (b.kind === 'buttons') b.items.forEach((i) => add(i.id));
      if (b.kind === 'grid') b.rows.flat().forEach((c) => typeof c === 'object' && add(c.id));
    }
  }
  return ids;
}

/**
 * What the terminal prints for a command (exact command after tidying spaces and case). SL-1: an unknown command
 * says what to type instead: the right command when the command word is missing or mistyped, else how to start.
 */
export function runCommand(commands: Record<string, string>, typed: string, words?: { didYouMean: string; notCommand: string }): string {
  const key = typed.trim().replace(/\s+/g, ' ').toLowerCase();
  const hit = Object.entries(commands).find(([k]) => k.toLowerCase() === key);
  if (hit) return hit[1];
  const close = commandAdvice(Object.keys(commands), typed);
  const word = typed.trim().split(' ')[0] ?? '';
  if (close) return (words?.didYouMean ?? 'Not a command. Did you mean: {cmd}').replace('{cmd}', close);
  return (words?.notCommand ?? "'{word}' is not a command here. Start with the command word from the step.").replace('{word}', word);
}

/**
 * A tiny, safe spreadsheet evaluator for the display (never used for scoring): numbers, cell references,
 * + - * / and brackets, and SUM/AVERAGE/MIN/MAX/COUNT over ranges like B2:B5. Anything else shows #ERROR.
 */
export function evaluate(formula: string, cell: (ref: string) => number): string {
  if (!formula.startsWith('=')) return formula;
  const src = formula.slice(1).toUpperCase().replace(/\s+/g, '');
  let i = 0;
  const range = (a: string, b: string): number[] => {
    const [ca, ra] = [a.charCodeAt(0), Number(a.slice(1))];
    const [cb, rb] = [b.charCodeAt(0), Number(b.slice(1))];
    const out: number[] = [];
    for (let c = Math.min(ca, cb); c <= Math.max(ca, cb); c++) for (let r = Math.min(ra, rb); r <= Math.max(ra, rb); r++) out.push(cell(String.fromCharCode(c) + r));
    return out;
  };
  const fns: Record<string, (xs: number[]) => number> = {
    SUM: (x) => x.reduce((a, b) => a + b, 0), AVERAGE: (x) => (x.length ? x.reduce((a, b) => a + b, 0) / x.length : 0),
    MIN: (x) => Math.min(...x), MAX: (x) => Math.max(...x), COUNT: (x) => x.length,
  };
  const ref = /^[A-Z][0-9]{1,3}/;
  const args = (): number[] => {
    const xs: number[] = [];
    for (;;) {
      const m = ref.exec(src.slice(i));
      if (m && src[i + m[0].length] === ':') {
        i += m[0].length + 1;
        const m2 = ref.exec(src.slice(i));
        if (!m2) throw new Error('range');
        i += m2[0].length;
        xs.push(...range(m[0], m2[0]));
      } else xs.push(expr());
      if (src[i] === ',') { i++; continue; }
      if (src[i] === ')') { i++; return xs; }
      throw new Error('args');
    }
  };
  const atom = (): number => {
    if (src[i] === '(') { i++; const v = expr(); if (src[i++] !== ')') throw new Error(')'); return v; }
    if (src[i] === '-') { i++; return -atom(); }
    const fn = /^[A-Z]+\(/.exec(src.slice(i));
    if (fn && fns[fn[0].slice(0, -1)]) { i += fn[0].length; return fns[fn[0].slice(0, -1)]!(args()); }
    const m = ref.exec(src.slice(i));
    if (m) { i += m[0].length; return cell(m[0]); }
    const n = /^[0-9]+(\.[0-9]+)?/.exec(src.slice(i));
    if (n) { i += n[0].length; return Number(n[0]); }
    throw new Error('atom');
  };
  const term = (): number => { let v = atom(); while (src[i] === '*' || src[i] === '/') { const op = src[i++]; const r = atom(); v = op === '*' ? v * r : v / r; } return v; };
  const expr = (): number => { let v = term(); while (src[i] === '+' || src[i] === '-') { const op = src[i++]; const r = term(); v = op === '+' ? v + r : v - r; } return v; };
  try {
    const v = expr();
    if (i !== src.length || !Number.isFinite(v)) return '#ERROR';
    return String(Math.round(v * 100) / 100);
  } catch { return '#ERROR'; }
}
