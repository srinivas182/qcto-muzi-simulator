/**
 * U2-4d: the help-desk shift. A morning queue of tickets (made by the shift engine from a seed): the learner sets each
 * ticket's priority from the impact × urgency matrix, chooses what to work on first, then fixes the tickets in order,
 * each at the desk its fault needs (the command prompt, the Windows fix-it desk or the network builder), and hands
 * the shift over. Shift time runs four times faster than the clock; a ticket fixed after its service level counts a
 * mistake on that ticket. The customer's lines are written by the engine (no AI and no learner data leave the PC).
 */
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, Clock, Headphones, Lightbulb, Mail, MonitorSmartphone, PersonStanding, Ticket as TicketIcon, Wrench, X } from 'lucide-react';
import { scoreRun, type ScenarioContent, type ScenarioStep, type ShiftJob, type SimMode, type SimState } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { generate, MATRIX, PRIORITIES, SHIFT_SPEED, withinSla, type Level3, type Priority, type Ticket } from './engine';
import { practiceContent, ticketContent } from './practice';

const CHANNEL_ICON = { phone: Headphones, email: Mail, 'walk-in': PersonStanding, portal: MonitorSmartphone } as const;
const PRIO_TONE: Record<Priority, string> = { P1: 'bg-[#FDE8E7] text-[#B42318]', P2: 'bg-[#FFF1DB] text-[#B45309]', P3: 'bg-brand-soft text-brand', P4: 'bg-surface-2 text-muted' };
const clock = (m: number) => { const t = 8 * 60 + Math.floor(m); return `${String(Math.floor(t / 60)).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}`; };

export default function ShiftDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, deskRun, practiceRun }: {
  job: ShiftJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
  /** Runs one ticket's desk; `done` gets the finished run. */
  deskRun: (content: ScenarioContent, done: (s: SimState) => void, quit: () => void) => ReactNode;
  practiceRun?: (content: ScenarioContent, onDone: () => void, onQuit: () => void) => ReactNode;
}) {
  const { t } = useI18n();
  const k = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const shift = useMemo(() => generate(k.level, k.seed), [k.level, k.seed]);
  const [set, setSet] = useState<Record<string, Priority>>({});
  const [fixedAt, setFixedAt] = useState<Record<string, number>>({});
  const [open, setOpen] = useState<Ticket | null>(null);
  const [said, setSaid] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [fresh, setFresh] = useState<{ content: ScenarioContent; n: number } | null>(null);
  const [minute, setMinute] = useState(0);
  const started = useRef(Date.now());
  const target = 'target' in step ? step.target : '';
  const hints = step.hints.slice(0, hintsUsed);

  useEffect(() => {
    const id = window.setInterval(() => setMinute(((Date.now() - started.current) / 1000) * SHIFT_SPEED), 1000);
    return () => window.clearInterval(id);
  }, []);

  const prioIndex = target.startsWith('prio') ? Number(target.slice(4)) - 1 : -1;
  const fixIndex = target.startsWith('fix') ? Number(target.slice(3)) - 1 : -1;
  const current = prioIndex >= 0 ? shift.tickets[prioIndex] : fixIndex >= 0 ? shift.tickets.find((x) => x.id === shift.order[fixIndex]) : undefined;

  const prioritise = (p: Priority) => {
    if (!current) return;
    if (p === current.priority) setSet((x) => ({ ...x, [current.id]: p }));
    onType(target, p);
  };
  const finished = (tk: Ticket, run: SimState) => {
    setOpen(null);
    const desk = ticketContent(tk);
    if (!scoreRun(desk, run.events, mode, 'c1').passed) { setSaid(t('tsd.sh.notFixed', { id: tk.id })); onType(target, 'not-fixed'); return; }
    const now = ((Date.now() - started.current) / 1000) * SHIFT_SPEED;
    setFixedAt((x) => ({ ...x, [tk.id]: now }));
    setSaid(withinSla(tk, now) ? t('tsd.sh.fixedInTime', { id: tk.id, reply: tk.reply }) : t('tsd.sh.fixedLate', { id: tk.id }));
    if (!withinSla(tk, now)) onType(target, 'late');
    onType(target, 'fixed');
  };

  if (fresh && practiceRun) {
    return <div key={fresh.n}>{practiceRun(fresh.content, () => setFresh(null), () => setFresh(null))}</div>;
  }
  if (open) {
    return (
      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface-2 px-4 py-3">
          <TicketIcon className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{t('tsd.sh.working', { id: open.id, user: open.user, team: open.team })}</p>
          <span className="inline-flex items-center gap-1 text-[13px] font-semibold text-ink"><Clock className="size-4" />{clock(minute)}</span>
          <Button size="sm" variant="ghost" onClick={() => setOpen(null)}>{t('tsd.sh.backToQueue')}</Button>
        </div>
        {deskRun(ticketContent(open), (run) => finished(open, run), () => setOpen(null))}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-3">
      <div className="rounded-2xl border border-line bg-surface p-4">
        <div className="flex flex-wrap items-center gap-2">
          <Headphones className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{t('tsd.sh.title', { company: shift.company, n: shift.tickets.length })}</p>
          <span className="inline-flex items-center gap-1 rounded-full bg-surface-2 px-2.5 py-1 text-[13px] font-bold text-ink" aria-label={t('tsd.sh.shiftClock')}><Clock className="size-4" />{clock(minute)}</span>
          {timer}
          <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
        </div>
        <div className="mt-3 rounded-xl bg-brand-soft p-3">
          <p className="text-[12px] font-bold text-brand">{t('tsd.net.step', { n: stepIndex + 1, total: steps.length })}</p>
          <p className="mt-0.5 text-[15px] font-semibold text-ink">{step.prompt}</p>
          {current && <p className="mt-1 text-[13px] font-semibold text-ink">{current.id} · {current.user}, {current.team}</p>}
          {mistakes > 0 && <p className="mt-1 text-[13px] font-semibold text-[#B45309]">{t('tsd.sh.notYet')}</p>}
          {hints.map((h) => <p key={h} className="mt-1 flex gap-1.5 text-[13px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B45309]" />{h}</p>)}
          {prioIndex >= 0 && (
            <div className="mt-2 flex flex-wrap gap-1.5">
              {PRIORITIES.map((p) => <button key={p} type="button" onClick={() => prioritise(p)} className="rounded-lg border-[1.5px] border-line bg-surface px-3.5 py-1.5 text-[13px] font-bold text-ink hover:border-brand">{p}</button>)}
            </div>
          )}
          {target === 'first' && (
            <div className="mt-2 flex flex-wrap gap-1.5">
              {shift.tickets.map((x) => <button key={x.id} type="button" onClick={() => onType('first', x.id)} className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-1.5 text-[13px] font-semibold text-ink hover:border-brand">{t('tsd.sh.workOn', { id: x.id })}</button>)}
            </div>
          )}
          {fixIndex >= 0 && current && <Button size="sm" className="mt-2" icon={<Wrench className="size-4" />} onClick={() => { setSaid(null); setOpen(current); }}>{t('tsd.sh.open', { id: current.id })}</Button>}
          {target === 'handover' && (
            <form className="mt-2 flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim().length >= 10) onType('handover', text.trim()); }}>
              <textarea value={text} onChange={(e) => setText(e.target.value)} rows={3} maxLength={800} aria-label={step.prompt} className={cx(inputClass, 'h-auto py-2')} placeholder={t('tsd.sh.handoverPh')} />
              <Button size="sm" type="submit" disabled={text.trim().length < 10}>{t('tsd.sh.endShift')}</Button>
            </form>
          )}
          {mode === 'practice' && step.hints.length > hintsUsed && <button type="button" onClick={onHint} className="mt-2 text-[13px] font-semibold text-brand hover:underline">{t('tsd.net.hint')}</button>}
        </div>
        {said && <p role="status" className="mt-2 rounded-lg bg-[#FFF8E6] px-3 py-2 text-[13px] font-semibold text-ink">{said}</p>}
      </div>

      <div className="grid gap-3 lg:grid-cols-[1fr_260px]">
        <ul aria-label={t('tsd.sh.queue')} className="flex flex-col gap-2">
          {shift.tickets.map((x) => {
            const Icon = CHANNEL_ICON[x.channel];
            const p = set[x.id];
            const done = x.id in fixedAt;
            const left = p ? x.sla - minute : null;
            return (
              <li key={x.id} className={cx('rounded-2xl border bg-surface p-3', current?.id === x.id ? 'border-brand ring-2 ring-brand/20' : 'border-line')}>
                <div className="flex flex-wrap items-center gap-2 text-[12.5px]">
                  <Icon className="size-4 text-muted" aria-label={x.channel} />
                  <b className="text-ink">{x.id}</b>
                  <span className="text-muted">{x.user} · {x.team}</span>
                  {p && <span className={cx('rounded-full px-2 py-0.5 text-[11.5px] font-bold', PRIO_TONE[p])}>{p}</span>}
                  <span className="ml-auto">
                    {done ? <span className="inline-flex items-center gap-1 font-semibold text-[#0B7A5C]"><CheckCircle2 className="size-4" />{t('tsd.sh.fixed')}</span>
                      : left !== null ? <span className={cx('inline-flex items-center gap-1 font-semibold', left < 0 ? 'text-[#B42318]' : 'text-ink')}>{left < 0 ? <AlertTriangle className="size-4" /> : <Clock className="size-4" />}{left < 0 ? t('tsd.sh.overdue') : t('tsd.sh.left', { min: Math.ceil(left) })}</span> : null}
                  </span>
                </div>
                <p className="mt-1 text-[13px] text-ink">{x.text}</p>
              </li>
            );
          })}
        </ul>
        <aside className="h-fit rounded-2xl border border-line bg-surface p-3 text-[12px]">
          <p className="font-bold text-ink">{t('tsd.sh.matrix')}</p>
          <table className="mt-2 w-full border-collapse text-center">
            <thead><tr><th className="p-1 text-left text-muted">{t('tsd.sh.impactUrgency')}</th>{(['high', 'medium', 'low'] as Level3[]).map((u) => <th key={u} className="p-1 text-muted">{t(`tsd.sh.lv.${u}`)}</th>)}</tr></thead>
            <tbody>{(['high', 'medium', 'low'] as Level3[]).map((i) => (
              <tr key={i}><th className="p-1 text-left font-semibold text-muted">{t(`tsd.sh.lv.${i}`)}</th>{(['high', 'medium', 'low'] as Level3[]).map((u) => <td key={u} className="p-1"><span className={cx('rounded px-1.5 py-0.5 font-bold', PRIO_TONE[MATRIX[i][u]])}>{MATRIX[i][u]}</span></td>)}</tr>
            ))}</tbody>
          </table>
          <p className="mt-2 text-muted">{t('tsd.sh.slaNote')}</p>
          {mode === 'practice' && practiceRun && <Button size="sm" variant="ghost" className="mt-2" onClick={() => setFresh({ content: practiceContent(job, k.level), n: 1 })}>{t('tsd.sh.newShift')}</Button>}
        </aside>
      </div>
    </div>
  );
}
