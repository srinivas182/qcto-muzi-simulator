import { useState, type ReactNode } from 'react';
import { BarChart3, BookOpen, Code2, CornerDownLeft, FileSpreadsheet, Folder, Mail, Map as MapIcon, ShieldAlert, SquareTerminal, Ticket, User } from 'lucide-react';
import { cx } from '../../components/ui/cx';
import { evaluate, resolve, runCommand, type AppIcon, type Block, type Tone } from './kit';
import { DESK_SCENES } from './scenes';
import type { DeskText } from '@simuwork/core';
import { DeskTextCtx, useDeskText } from './text';
import { CodeBlock, FlightBlock } from './blocks';

const ICONS: Record<AppIcon, ReactNode> = {
  mail: <Mail className="size-4" />, sheet: <FileSpreadsheet className="size-4" />, ticket: <Ticket className="size-4" />, terminal: <SquareTerminal className="size-4" />,
  shield: <ShieldAlert className="size-4" />, user: <User className="size-4" />, book: <BookOpen className="size-4" />, folder: <Folder className="size-4" />,
  code: <Code2 className="size-4" />, map: <MapIcon className="size-4" />, chart: <BarChart3 className="size-4" />,
};
const TONES: Record<Tone, string> = { neutral: 'bg-surface-2 text-muted', good: 'bg-[#E6F4F0] text-[#0E7C66]', warn: 'bg-[#FDF4E1] text-[#8A5A00]', bad: 'bg-[#FCEBEB] text-[#C92A2F]', info: 'bg-brand-soft text-brand' };
export type { DeskText };
const TextCtx = DeskTextCtx;
const useText = useDeskText;

const Badge = ({ text, tone = 'neutral' }: { text?: string; tone?: Tone }) => (text ? <span className={cx('rounded-full px-2 py-0.5 text-[11px] font-semibold', TONES[tone])}>{text}</span> : null);

/**
 * The desktop simulator (Sprint 6.2): look-alike workplace apps drawn from data. Tapping a row or button and
 * typing into a field, a cell or the terminal go to the same reducer as the 3D bench, so scoring is shared.
 */
export default function Desk({ sceneId, state, holding, onTap, onType, text, guide = null }: {
  sceneId: string; state: Record<string, string>; holding: string | null; onTap: (id: string) => void; onType: (id: string, text: string) => void; text?: DeskText;
  /** Guided mode (W8): the thing to use next is outlined, and its app opens by itself. */
  guide?: string | null;
}) {
  const fallback = useText();
  const words = text ?? fallback;
  const scene = DESK_SCENES[sceneId];
  const [app, setApp] = useState(scene?.apps[0]?.id ?? '');
  const [typed, setTyped] = useState<Record<string, string>>({});
  // Guided mode: follow the step into the app that holds it, once per step (the learner can still switch tabs).
  const [followed, setFollowed] = useState<string | null>(null);
  if (scene && guide && guide !== followed) {
    setFollowed(guide);
    const home = scene.apps.find((a) => JSON.stringify(a.blocks).includes(`"id":"${guide}"`));
    if (home && home.id !== app) setApp(home.id);
  }
  if (!scene) return null;
  const open = scene.apps.find((a) => a.id === app) ?? scene.apps[0]!;
  const send = (id: string, text: string) => { if (text.trim() === '') return; setTyped((x) => ({ ...x, [id]: text })); onType(id, text); };
  const cell = (ref: string): number => {
    for (const b of scene.apps.flatMap((a) => a.blocks)) {
      if (b.kind !== 'grid') continue;
      const row = b.rows[Number(ref.slice(1)) - 1];
      const c = row?.[ref.charCodeAt(0) - 65];
      if (c === undefined) continue;
      const v = typeof c === 'string' ? c : typed[c.id] ?? c.value ?? '';
      return Number(v.startsWith('=') ? evaluate(v, () => 0) : v) || 0;
    }
    return 0;
  };

  return (
    <TextCtx.Provider value={words}>
    <div className="overflow-hidden rounded-2xl border border-line bg-surface">
      {guide && <style>{`[data-obj="${CSS.escape(guide)}"]{outline:3px solid #F59E0B;outline-offset:2px;border-radius:12px;box-shadow:0 0 0 6px rgba(245,158,11,.25)}@media(prefers-reduced-motion:no-preference){[data-obj="${CSS.escape(guide)}"]{animation:sw-guide 1.4s ease-in-out infinite}}@keyframes sw-guide{50%{box-shadow:0 0 0 10px rgba(245,158,11,.08)}}`}</style>}
      <div role="tablist" aria-label={words.apps} className="flex gap-1 overflow-x-auto border-b border-line bg-surface-2 p-1">
        {scene.apps.map((a) => (
          // 14 Dec 2026: on a phone the other apps show as icons only, so every tab fits without scrolling.
          <button key={a.id} role="tab" type="button" aria-selected={a.id === open.id} aria-label={a.title} title={a.title} onClick={() => setApp(a.id)}
            className={cx('flex h-9 shrink-0 items-center gap-1.5 rounded-lg px-3 text-[13px] font-semibold', a.id === open.id ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>
            {ICONS[a.icon]}<span className={cx(a.id !== open.id && 'hidden sm:inline')}>{a.title}</span>
          </button>
        ))}
      </div>
      <div role="tabpanel" aria-label={open.title} className="space-y-3 p-3">
        {open.blocks.map((b, i) => <BlockView key={i} b={b} state={state} holding={holding} typed={typed} cell={cell} onTap={onTap} send={send} />)}
      </div>
    </div>
    </TextCtx.Provider>
  );
}

function BlockView({ b, state, holding, typed, cell, onTap, send }: {
  b: Block; state: Record<string, string>; holding: string | null; typed: Record<string, string>; cell: (ref: string) => number;
  onTap: (id: string) => void; send: (id: string, text: string) => void;
}) {
  const t = useText();
  const r = resolve(b, state);
  if (r.hidden) return null;
  const pick = (id?: string) => id && onTap(id);
  switch (b.kind) {
    case 'list':
      return (
        <section>
          {b.title && <p className="mb-1 text-[12px] font-bold uppercase tracking-wide text-muted">{b.title}</p>}
          <ul className="divide-y divide-line rounded-xl border border-line">
            {b.rows.map((row, i) => {
              const x = resolve(row, state);
              if (x.hidden) return null;
              return (
                <li key={row.id ?? i}>
                  <button type="button" data-obj={row.id} disabled={!row.id} onClick={() => pick(row.id)} aria-pressed={row.id !== undefined && holding === row.id}
                    className={cx('flex w-full flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2.5 text-left text-[13px]', row.id && 'hover:bg-surface-2', holding === row.id && 'bg-brand-soft')}>
                    {/* 14 Dec 2026: the main text takes the room; with three or more cells the last one (who, where) goes
                        on its own line on a phone instead of being squeezed. */}
                    {row.cells.map((c, j) => {
                      const n = row.cells.length;
                      const main = n > 2 ? j === 1 : j === n - 1;
                      const aside = n > 2 && j === n - 1;
                      return <span key={j} className={cx(j === 0 ? 'shrink-0 font-semibold text-ink' : 'text-ink', main && 'min-w-0 flex-1', aside && 'basis-full text-[12px] text-muted sm:basis-auto sm:text-[13px]')}>{c}</span>;
                    })}
                    <Badge text={x.badge} tone={x.tone} />
                  </button>
                </li>
              );
            })}
          </ul>
        </section>
      );
    case 'detail':
      return (
        <section className="rounded-xl border border-line p-3">
          {b.title && <p className="font-semibold text-ink">{b.title}</p>}
          {b.lines.map((l, i) => <p key={i} className="text-[13px] text-ink">{i === 1 && r.text ? r.text : l}</p>)}
        </section>
      );
    case 'buttons':
      return (
        <div className="flex flex-wrap gap-2">
          {b.items.map((it) => {
            const x = resolve(it, state);
            if (x.hidden) return null;
            return (
              <button key={it.id} type="button" data-obj={it.id} onClick={() => pick(it.id)} aria-pressed={holding === it.id}
                className={cx('inline-flex min-h-10 items-center gap-2 rounded-xl border-[1.5px] px-3 text-[13px] font-semibold', holding === it.id ? 'border-brand bg-brand-soft' : 'border-line hover:border-brand',
                  it.tone === 'bad' ? 'text-[#C92A2F]' : it.tone === 'warn' ? 'text-[#8A5A00]' : 'text-ink')}>
                {it.label}<Badge text={x.badge} tone={x.tone} />
              </button>
            );
          })}
        </div>
      );
    case 'field':
      return <Field key={b.id} id={b.id} label={b.label} placeholder={b.placeholder} multiline={b.multiline} sent={typed[b.id]} send={send} />;
    case 'grid':
      return (
        <div className="overflow-x-auto rounded-xl border border-line">
          <table className="w-full border-collapse font-mono text-[13px]">
            <thead><tr><th className="w-8 bg-surface-2" />{b.cols.map((c) => <th key={c} className="border-l border-line bg-surface-2 px-2 py-1 text-[11px] text-muted">{c}</th>)}</tr></thead>
            <tbody>
              {b.rows.map((row, i) => (
                <tr key={i} className="border-t border-line">
                  <td className="bg-surface-2 px-2 text-center text-[11px] text-muted">{i + 1}</td>
                  {row.map((c, j) => typeof c === 'string'
                    ? <td key={j} className="border-l border-line px-2 py-1 text-ink">{c}</td>
                    : <td key={j} data-obj={c.id} className="border-l border-line p-0"><Cell id={c.id} label={`${b.cols[j]}${i + 1}`} value={typed[c.id] ?? c.value ?? ''} cell={cell} send={send} /></td>)}
                </tr>
              ))}
            </tbody>
          </table>
          <p className="px-2 py-1 text-[11px] text-muted">{t.cellHelp}</p>
        </div>
      );
    case 'console':
      return <div data-obj={b.id}><Console id={b.id} banner={b.banner} prompt={b.prompt ?? '$'} commands={b.commands} send={send} /></div>;
    case 'code':
      return <div data-obj={b.id}><CodeBlock key={b.id} b={b} send={send} /></div>;
    case 'flight':
      return <div data-obj={b.id}><FlightBlock key={b.id} b={b} send={send} /></div>;
  }
}

function Field({ id, label, placeholder, multiline, sent, send }: { id: string; label: string; placeholder?: string; multiline?: boolean; sent?: string; send: (id: string, text: string) => void }) {
  const t = useText();
  const [v, setV] = useState('');
  const cls = 'mt-1 w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink outline-none focus:border-brand';
  return (
    <form className="block" data-obj={id} onSubmit={(e) => { e.preventDefault(); send(id, v); }}>
      <label className="block text-[13px] font-semibold text-ink">{label}
        {multiline ? <textarea className={cx(cls, 'min-h-20')} placeholder={placeholder} value={v} onChange={(e) => setV(e.target.value)} />
          : <input className={cls} placeholder={placeholder} value={v} onChange={(e) => setV(e.target.value)} />}
      </label>
      <div className="mt-1 flex items-center gap-2">
        <button type="submit" disabled={v.trim() === ''} className="inline-flex h-9 items-center gap-1 rounded-lg bg-brand px-3 text-[13px] font-semibold text-white disabled:opacity-50"><CornerDownLeft className="size-4" />{t.enter}</button>
        {sent !== undefined && <span className="text-[12px] text-muted">{t.sent}</span>}
      </div>
    </form>
  );
}

function Cell({ id, label, value, cell, send }: { id: string; label: string; value: string; cell: (ref: string) => number; send: (id: string, text: string) => void }) {
  const [edit, setEdit] = useState<string | null>(null);
  if (edit !== null) {
    return (
      <form onSubmit={(e) => { e.preventDefault(); send(id, edit); setEdit(null); }}>
        <input autoFocus aria-label={label} className="w-full bg-brand-soft px-2 py-1 font-mono text-[13px] text-ink outline-none" value={edit} onChange={(e) => setEdit(e.target.value)} onBlur={() => setEdit(null)} />
      </form>
    );
  }
  return (
    <button type="button" aria-label={label} onClick={() => setEdit(value)} className="block min-h-7 w-full px-2 py-1 text-left text-ink outline-2 outline-brand hover:outline">
      {value.startsWith('=') ? evaluate(value, cell) : value}
    </button>
  );
}

function Console({ id, banner, prompt, commands, send }: { id: string; banner?: string; prompt: string; commands: Record<string, string>; send: (id: string, text: string) => void }) {
  const t = useText();
  const [lines, setLines] = useState<string[]>(banner ? [banner] : []);
  const [v, setV] = useState('');
  return (
    <div className="rounded-xl bg-[#0F172A] p-3 font-mono text-[12.5px] text-[#E2E8F0]">
      <div role="log" aria-live="polite" className="max-h-56 overflow-y-auto whitespace-pre-wrap">{lines.join('\n')}</div>
      <form className="mt-2 flex items-center gap-2" onSubmit={(e) => {
        e.preventDefault();
        if (v.trim() === '') return;
        setLines((l) => [...l, `${prompt} ${v}`, runCommand(commands, v, t)].slice(-60));
        send(id, v);
        setV('');
      }}>
        <span className="text-[#7DD3FC]">{prompt}</span>
        <input aria-label={t.command} autoCapitalize="off" autoCorrect="off" spellCheck={false} className="min-w-0 flex-1 bg-transparent text-[#E2E8F0] outline-none" value={v} onChange={(e) => setV(e.target.value)} />
      </form>
    </div>
  );
}
