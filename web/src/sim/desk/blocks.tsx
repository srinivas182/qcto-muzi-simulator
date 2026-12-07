import { useMemo, useRef, useState, type KeyboardEvent, type PointerEvent as RPointerEvent } from 'react';
import { Check as CheckIcon, Play, RotateCcw, Send, Trash2, X } from 'lucide-react';
import { cx } from '../../components/ui/cx';
import { MAX_CODE, newlineIndent, PAIRS, runInWorker, verdict, type RunResult } from './code';
import { batteryUsed, checkPlan, flightVerdict, RULES, type Waypoint } from './flight';
import type { Block } from './kit';
import { useDeskText } from './text';

const SYMBOLS = ['(', ')', '{', '}', '[', ']', ';', '=', '<', '>', '"', "'", '+', '-', '*', '/', '.', ',', '&&', '||', '=>', 'return '];

/**
 * Code editor (Sprint 11.1). Run tests as often as you like; Submit is the scored move and also runs any hidden
 * tests. Only "pass" or "fail:k/n" leaves the device, never the code.
 */
export function CodeBlock({ b, send }: { b: Extract<Block, { kind: 'code' }>; send: (id: string, text: string) => void }) {
  const t = useDeskText();
  const [code, setCode] = useState(b.starter);
  const [run, setRun] = useState<RunResult | null>(null);
  const [busy, setBusy] = useState(false);
  const [burst, setBurst] = useState(false);
  const area = useRef<HTMLTextAreaElement>(null);
  const lines = code.split('\n').length;

  const insert = (text: string, close = '') => {
    const el = area.current;
    if (!el) return;
    const [a, z] = [el.selectionStart, el.selectionEnd];
    const next = (code.slice(0, a) + text + code.slice(a, z) + close + code.slice(z)).slice(0, MAX_CODE);
    setCode(next);
    requestAnimationFrame(() => { el.focus(); el.selectionStart = el.selectionEnd = a + text.length + (z - a); });
  };
  const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Tab') { e.preventDefault(); insert('  '); }
    else if (e.key === 'Enter') { e.preventDefault(); insert(newlineIndent(code.slice(0, e.currentTarget.selectionStart))); }
    else if (PAIRS[e.key] && e.currentTarget.selectionStart !== e.currentTarget.selectionEnd) { e.preventDefault(); insert(e.key, PAIRS[e.key]); }
  };
  const go = async (submit: boolean) => {
    setBusy(true);
    const r = await runInWorker(code, submit ? [...b.tests, ...(b.extra ?? [])] : b.tests);
    setBusy(false);
    setRun(r);
    const all = r.results.length > 0 && r.results.every((x) => x.ok) && !r.timedOut && r.error === null;
    if (all) { setBurst(true); setTimeout(() => setBurst(false), 900); }
    if (submit) send(b.id, verdict(r));
  };
  const passed = run ? run.results.filter((x) => x.ok).length : 0;

  return (
    <section className="space-y-2" aria-label={b.file}>
      <div className="overflow-hidden rounded-xl border border-line bg-[#0F172A]">
        <div className="flex items-center justify-between border-b border-white/10 px-3 py-1.5 font-mono text-[12px] text-[#94A3B8]">
          <span>{b.file}</span><span>{code.length}/{MAX_CODE}</span>
        </div>
        <div className="flex max-h-80 overflow-auto font-mono text-[13px] leading-[20px]">
          <pre aria-hidden="true" className="select-none px-2 py-2 text-right text-[#475569]">{Array.from({ length: lines }, (_, i) => i + 1).join('\n')}</pre>
          <textarea ref={area} aria-label={b.file} value={code} spellCheck={false} autoCapitalize="off" autoCorrect="off" maxLength={MAX_CODE} wrap="off"
            onChange={(e) => setCode(e.target.value)} onKeyDown={onKey} rows={Math.max(8, lines)}
            className="min-w-0 flex-1 resize-none bg-transparent py-2 pr-3 text-[#E2E8F0] caret-[#7DD3FC] outline-none" />
        </div>
        <div role="toolbar" aria-label={t.keys} className="flex gap-1 overflow-x-auto border-t border-white/10 p-1.5">
          {SYMBOLS.map((s) => (
            <button key={s} type="button" onClick={() => insert(s)} className="h-8 min-w-8 shrink-0 rounded-md bg-white/10 px-2 font-mono text-[13px] text-[#E2E8F0] hover:bg-white/20">{s.trim()}</button>
          ))}
        </div>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <button type="button" disabled={busy} onClick={() => go(false)} className="inline-flex h-10 items-center gap-1.5 rounded-xl border-[1.5px] border-line px-3 text-[13px] font-semibold text-ink hover:border-brand disabled:opacity-50"><Play className="size-4" />{t.run}</button>
        <button type="button" disabled={busy} onClick={() => go(true)} className="inline-flex h-10 items-center gap-1.5 rounded-xl bg-brand px-3 text-[13px] font-semibold text-white disabled:opacity-50"><Send className="size-4" />{t.submit}</button>
        <button type="button" onClick={() => { setCode(b.starter); setRun(null); }} className="inline-flex h-10 items-center gap-1.5 rounded-xl px-3 text-[13px] font-semibold text-muted hover:text-ink"><RotateCcw className="size-4" />{t.reset}</button>
        {b.extra?.length ? <span className="text-[12px] text-muted">{t.hidden}</span> : null}
      </div>
      {run && (
        <div className={cx('rounded-xl border border-line p-3 transition', burst && 'ring-2 ring-[#0E7C66]')} role="status" aria-live="polite">
          <p className={cx('mb-2 text-[14px] font-bold', passed === run.results.length && !run.timedOut && !run.error ? 'text-[#0E7C66]' : 'text-ink')}>
            {run.timedOut ? t.timedOut : t.passing.replace('{k}', String(passed)).replace('{n}', String(run.results.length))}
          </p>
          {run.error && <p className="mb-2 rounded-lg bg-[#FCEBEB] px-2 py-1 font-mono text-[12px] text-[#C92A2F]">{run.error}</p>}
          <ul className="space-y-1">
            {run.results.map((r, i) => (
              <li key={i} className="flex items-start gap-2 text-[13px]" style={{ animation: `sw-caption-in .25s ${i * 0.08}s both` }}>
                {r.ok ? <CheckIcon className="mt-0.5 size-4 shrink-0 text-[#0E7C66]" /> : <X className="mt-0.5 size-4 shrink-0 text-[#C92A2F]" />}
                <span><span className="font-semibold">{r.name}</span>{!r.ok && <span className="text-muted"> · {t.expected} <code>{r.expected}</code>, {t.got} <code>{r.got}</code></span>}</span>
              </li>
            ))}
          </ul>
          {run.logs.length > 0 && <pre className="mt-2 max-h-28 overflow-auto rounded-lg bg-surface-2 p-2 font-mono text-[12px]" aria-label={t.output}>{run.logs.join('\n')}</pre>}
        </div>
      )}
    </section>
  );
}

const W = 320; // drawing units; the SVG scales to the screen

/**
 * Flight planner (Sprint 11.2). Tap to add waypoints, drag to move them, set each one's height. The checklist
 * ticks itself as the plan changes; Submit is the scored move.
 */
export function FlightBlock({ b, send }: { b: Extract<Block, { kind: 'flight' }>; send: (id: string, text: string) => void }) {
  const t = useDeskText();
  const map = b.map;
  const k = W / map.size;
  const [wps, setWps] = useState<Waypoint[]>([]);
  const [sel, setSel] = useState<number | null>(null);
  const drag = useRef<number | null>(null);
  const svg = useRef<SVGSVGElement>(null);
  const checks = useMemo(() => checkPlan(map, wps), [map, wps]);
  const left = 100 - batteryUsed(map, wps);
  const allOk = checks.every((c) => c.ok);

  const toMap = (e: RPointerEvent): [number, number] => {
    const r = svg.current!.getBoundingClientRect();
    const clamp = (v: number) => Math.max(0, Math.min(map.size, Math.round(v)));
    return [clamp(((e.clientX - r.left) / r.width) * map.size), clamp(((e.clientY - r.top) / r.height) * map.size)];
  };
  const down = (e: RPointerEvent<SVGSVGElement>) => {
    if (drag.current !== null) return;
    const [x, y] = toMap(e);
    setWps((w) => [...w, { x, y, h: 60 }]);
    setSel(wps.length);
  };
  const move = (e: RPointerEvent<SVGSVGElement>) => {
    if (drag.current === null) return;
    const [x, y] = toMap(e);
    const i = drag.current;
    setWps((w) => w.map((p, j) => (j === i ? { ...p, x, y } : p)));
  };
  const pts = [map.home, ...wps.map((w) => [w.x, w.y] as [number, number]), map.home].map(([x, y]) => `${x * k},${y * k}`).join(' ');

  return (
    <section className="space-y-2">
      <p className="text-[12px] text-muted">{t.mapHelp}</p>
      <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_240px]">
        <svg ref={svg} viewBox={`0 0 ${W} ${W}`} role="application" aria-label={t.mapHelp} className="w-full touch-none rounded-xl border border-line bg-[#E8F0E3]"
          onPointerDown={down} onPointerMove={move} onPointerUp={() => { drag.current = null; }} onPointerLeave={() => { drag.current = null; }}>
          <circle cx={map.home[0] * k} cy={map.home[1] * k} r={RULES.vlos * k} fill="none" stroke="#64748B" strokeDasharray="4 4" />
          {map.zones.map((z, i) => (
            <g key={i}>
              {z.kind === 'people' && <polygon points={z.poly.map(([x, y]) => `${x * k},${y * k}`).join(' ')} fill="none" stroke="#F59E0B" strokeWidth={RULES.peopleBuffer * k * 2} strokeOpacity=".15" strokeLinejoin="round" />}
              <polygon points={z.poly.map(([x, y]) => `${x * k},${y * k}`).join(' ')} fill={z.kind === 'nofly' ? '#EF444433' : '#F59E0B55'} stroke={z.kind === 'nofly' ? '#DC2626' : '#D97706'} strokeDasharray={z.kind === 'nofly' ? '6 3' : undefined} />
              <text x={z.poly[0]![0] * k + 4} y={z.poly[0]![1] * k + 12} fontSize="9" fontWeight="700" fill={z.kind === 'nofly' ? '#B91C1C' : '#92400E'}>{z.label}</text>
            </g>
          ))}
          {map.targets.map((tg) => {
            const done = wps.some((w) => Math.hypot(w.x - tg.at[0], w.y - tg.at[1]) <= RULES.photoRadius);
            return (
              <g key={tg.id}>
                <rect x={tg.at[0] * k - 9} y={tg.at[1] * k - 7} width="18" height="14" rx="2" fill={done ? '#0E7C66' : '#475569'} />
                <text x={tg.at[0] * k} y={tg.at[1] * k + 20} fontSize="8" textAnchor="middle" fill="#1E293B">{tg.label}</text>
              </g>
            );
          })}
          <polyline points={pts} fill="none" stroke={allOk ? '#0E7C66' : 'var(--brand-primary, #4F46E5)'} strokeWidth="2" strokeLinejoin="round" />
          {wps.map((w, i) => (
            <g key={i} onPointerDown={(e) => { e.stopPropagation(); drag.current = i; setSel(i); }} style={{ cursor: 'grab' }}>
              <circle cx={w.x * k} cy={w.y * k} r="9" fill={sel === i ? '#1E293B' : '#FFFFFF'} stroke="#1E293B" strokeWidth="1.5" />
              <text x={w.x * k} y={w.y * k + 3} fontSize="9" fontWeight="700" textAnchor="middle" fill={sel === i ? '#FFFFFF' : '#1E293B'}>{i + 1}</text>
            </g>
          ))}
          <g>
            <circle cx={map.home[0] * k} cy={map.home[1] * k} r="7" fill="#1E293B" />
            <text x={map.home[0] * k} y={map.home[1] * k + 18} fontSize="8" textAnchor="middle" fill="#1E293B">{t.home}</text>
          </g>
          <g transform={`translate(${W - 28} 28) rotate(${map.wind.from})`} aria-label={`${t.wind} ${map.wind.kmh} km/h`}>
            <line x1="0" y1="-14" x2="0" y2="12" stroke="#0F172A" strokeWidth="2" /><path d="M-5 6 L0 14 L5 6" fill="#0F172A" />
          </g>
          <text x={W - 28} y="56" fontSize="8" textAnchor="middle" fill="#0F172A">{map.wind.kmh} km/h</text>
        </svg>

        <div className="space-y-2">
          <ul className="space-y-1" aria-live="polite">
            {checks.map((c) => (
              <li key={c.key} className={cx('flex items-start gap-2 rounded-lg px-2 py-1 text-[13px]', c.ok ? 'text-[#0E7C66]' : 'bg-[#FCEBEB] text-[#C92A2F]')}>
                {c.ok ? <CheckIcon className="mt-0.5 size-4 shrink-0" /> : <X className="mt-0.5 size-4 shrink-0" />}
                <span>{t[`rule.${c.key}`]}{!c.ok && c.detail ? `: ${c.detail}` : ''}</span>
              </li>
            ))}
          </ul>
          <div>
            <div className="flex justify-between text-[12px] font-semibold"><span>{t.battery}</span><span>{left}%</span></div>
            <div className="h-2 overflow-hidden rounded-full bg-surface-2"><div className={cx('h-full rounded-full', left >= RULES.reserve ? 'bg-[#0E7C66]' : 'bg-[#C92A2F]')} style={{ width: `${Math.max(0, left)}%` }} /></div>
          </div>
          {sel !== null && wps[sel] && (
            <div className="rounded-lg border border-line p-2">
              <label className="block text-[12px] font-semibold">{t.height} {sel + 1}: {wps[sel]!.h} m
                <input type="range" min={10} max={150} step={5} value={wps[sel]!.h} className="mt-1 w-full"
                  onChange={(e) => setWps((w) => w.map((p, j) => (j === sel ? { ...p, h: Number(e.target.value) } : p)))} />
              </label>
              <button type="button" onClick={() => { setWps((w) => w.filter((_, j) => j !== sel)); setSel(null); }} className="mt-1 inline-flex items-center gap-1 text-[12px] font-semibold text-[#C92A2F]"><Trash2 className="size-3.5" />{t.remove}</button>
            </div>
          )}
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => send(b.id, flightVerdict(checks))} disabled={wps.length === 0} className="inline-flex h-10 items-center gap-1.5 rounded-xl bg-brand px-3 text-[13px] font-semibold text-white disabled:opacity-50"><Send className="size-4" />{t.submitPlan}</button>
            <button type="button" onClick={() => { setWps([]); setSel(null); }} className="inline-flex h-10 items-center rounded-xl px-3 text-[13px] font-semibold text-muted hover:text-ink">{t.clear}</button>
          </div>
        </div>
      </div>
    </section>
  );
}
