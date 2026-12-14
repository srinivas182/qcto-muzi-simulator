/**
 * P4-1: the security log desk. A morning of logs (made by the log engine from the case's seed) with one attack
 * hidden in it. The learner filters and searches the logs, then answers step by step: the attacker's IP (a click on
 * an IP fills it in), the technique, the first line of the attack (click it, then confirm), one detail, the first
 * response and an incident note. Scored through the same steps and events as every simulator. Practice adds hints
 * and "New logs": a fresh seed, practised on the spot and never reported.
 */
import { useMemo, useState, type ReactNode } from 'react';
import { CheckCircle2, Lightbulb, RefreshCw, Search, ShieldAlert, Ticket, X } from 'lucide-react';
import type { ScenarioContent, ScenarioStep, SimMode, SocJob } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { registerEnglish, useI18n } from '../../lib/i18n';
import enCode from 'virtual:locale/en/code';
import type { MessageKey } from '@simuwork/core/locales/en';
import { ACTIONS, generate, TECHNIQUES, type LogSource } from './engine';
import { practiceContent } from './practice';

registerEnglish(enCode);

const SOURCES: (LogSource | 'all')[] = ['all', 'auth', 'web', 'firewall', 'proxy', 'mail'];
const TONE: Record<LogSource, string> = { auth: 'bg-[#E8EEFF] text-[#2948B8]', web: 'bg-[#E7F6F0] text-[#0B7A5C]', firewall: 'bg-[#FDECEA] text-[#B42318]', proxy: 'bg-[#FFF1D6] text-[#9A5B00]', mail: 'bg-[#F3E8FF] text-[#7E22CE]' };

export default function LogDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, practiceRun }: {
  job: SocJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
  /** Practice only: plays fresh logs as their own run (never reported). */
  practiceRun?: (content: ScenarioContent, onDone: () => void, onQuit: () => void) => ReactNode;
}) {
  const { t } = useI18n();
  const c = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const logs = useMemo(() => generate(c.attack, c.seed).logs, [c.attack, c.seed]);
  const [src, setSrc] = useState<LogSource | 'all'>('all');
  const [q, setQ] = useState('');
  const [picked, setPicked] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [answered, setAnswered] = useState<Record<string, string>>({});
  const [pending, setPending] = useState<{ id: string; value: string } | null>(null);
  const [fresh, setFresh] = useState<{ content: ScenarioContent; n: number } | null>(null);
  const [freshDone, setFreshDone] = useState(false);
  // A step that moved on was answered right: keep what was given, for the summary.
  if (pending && pending.id !== step.id) {
    setAnswered((a) => ({ ...a, [pending.id]: pending.value }));
    setPending(null);
    setText('');
  }
  const practice = mode === 'practice';
  const shown = logs.filter((l) => (src === 'all' || l.src === src) && (q === '' || `${l.t} ${l.ip} ${l.text}`.toLowerCase().includes(q.toLowerCase())));
  const target = 'target' in step ? step.target : '';
  const submit = (value: string) => {
    if (value.trim() === '') return;
    setPending({ id: step.id, value });
    onType(target, value);
  };
  const hints = step.hints.slice(0, hintsUsed);

  if (fresh && practiceRun) {
    return (
      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface-2 px-4 py-3">
          <RefreshCw className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[13.5px] text-ink">{freshDone ? <strong>{t('code.soc.freshDone')}</strong> : t('code.soc.freshLead')}</p>
          <Button size="sm" variant="secondary" onClick={() => { setFresh({ content: practiceContent(job), n: fresh.n + 1 }); setFreshDone(false); }}>{t('code.soc.newLogs')}</Button>
          <Button size="sm" variant="ghost" onClick={() => setFresh(null)}>{t('code.soc.backToJob')}</Button>
        </div>
        <div key={fresh.n}>{practiceRun(fresh.content, () => setFreshDone(true), () => setFresh(null))}</div>
      </div>
    );
  }

  const question = (
    <section className="rounded-2xl border border-line bg-surface p-4" aria-label={t('code.soc.question')}>
      <p className="text-[12px] font-semibold text-muted">{t('code.soc.stepN', { n: stepIndex + 1, total: steps.length })}</p>
      <p className="mt-1 text-[16px] font-bold leading-snug text-ink">{step.prompt}</p>
      {mistakes > 0 && <p role="status" className="mt-2 rounded-lg bg-[#FDECEA] px-3 py-2 text-[13px] text-[#B42318]">{t('code.soc.notYet')}</p>}
      <div className="mt-3 space-y-2">
        {target === 'technique' && Object.values(TECHNIQUES).map((o) => <Button key={o} variant="secondary" className="w-full justify-start" onClick={() => submit(o)}>{o}</Button>)}
        {target === 'action' && ACTIONS.map((o) => <Button key={o} variant="secondary" className="w-full justify-start" onClick={() => submit(o)}>{o}</Button>)}
        {target === 'first' && (
          <>
            <p className="text-[13px] text-muted">{picked ? t('code.soc.picked', { line: picked, time: logs.find((l) => l.id === picked)?.t ?? '' }) : t('code.soc.pickLine')}</p>
            <Button disabled={!picked} onClick={() => picked && submit(picked)}>{t('code.soc.confirmLine')}</Button>
          </>
        )}
        {(target === 'ip' || target === 'detail') && (
          <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); submit(text); }}>
            <input value={text} onChange={(e) => setText(e.target.value)} aria-label={step.prompt} placeholder={target === 'ip' ? t('code.soc.ipPh') : ''} className={cx(inputClass, 'font-mono')} />
            <Button type="submit" disabled={text.trim() === ''}>{t('code.soc.check')}</Button>
          </form>
        )}
        {target === 'why' && (
          <form onSubmit={(e) => { e.preventDefault(); submit(text); }}>
            <textarea value={text} onChange={(e) => setText(e.target.value)} aria-label={step.prompt} placeholder={t('code.soc.notePh')} className={cx(inputClass, 'h-auto min-h-24 py-2.5')} />
            <div className="mt-2 flex items-center gap-3">
              <Button type="submit" disabled={text.trim().length < 15}>{t('code.soc.sendNote')}</Button>
              {text.trim().length < 15 && <span className="text-[12.5px] text-muted">{t('code.why.short', { n: 15 })}</span>}
            </div>
          </form>
        )}
      </div>
      {practice && step.hints.length > 0 && (
        <div className="mt-3 space-y-1.5">
          {hints.map((h) => <p key={h} className="flex gap-2 rounded-lg bg-[#FFF8E6] px-3 py-2 text-[13px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B25E00]" />{h}</p>)}
          {step.hints.length > hintsUsed && <Button size="sm" variant="ghost" icon={<Lightbulb className="size-4" />} onClick={onHint}>{t('code.hint')}</Button>}
        </div>
      )}
      {Object.keys(answered).length > 0 && (
        <ul className="mt-4 space-y-1 border-t border-line pt-3 text-[13px]">
          {steps.filter((s) => answered[s.id] !== undefined).map((s) => (
            <li key={s.id} className="flex gap-2"><CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#0B7A5C]" /><span className="min-w-0"><span className="text-muted">{s.prompt}</span> <strong className="break-words text-ink">{answered[s.id]!.length > 80 ? `${answered[s.id]!.slice(0, 80)}…` : answered[s.id]}</strong></span></li>
          ))}
        </ul>
      )}
    </section>
  );

  return (
    <div className="@container flex min-w-0 flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="flex items-center gap-1.5 rounded-full bg-[#FDECEA] px-2.5 py-1 text-[12px] font-semibold text-[#B42318]"><ShieldAlert className="size-4" />{t('code.soc.badge')}</span>
        {timer}
        <span className="flex-1" />
        {practice && practiceRun && <Button size="sm" variant="ghost" icon={<RefreshCw className="size-4" />} title={t('code.soc.newLogsLead')} onClick={() => setFresh({ content: practiceContent(job), n: 1 })}>{t('code.soc.newLogs')}</Button>}
        <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
      </div>
      <div className="flex items-start gap-3 rounded-2xl border border-line bg-surface px-4 py-3">
        <Ticket className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="min-w-0">
          <p className="text-[15px] font-bold text-ink">{job.task.title}</p>
          {job.ticket && <p className="mt-0.5 text-[13.5px] text-ink">“{job.ticket.text}” <span className="text-muted">— {job.ticket.from}, {job.ticket.role}</span></p>}
          {job.task.detail && <p className="mt-0.5 text-[12.5px] text-muted">{job.task.detail}</p>}
        </div>
      </div>
      <div className="grid gap-3 @3xl:grid-cols-[minmax(0,1fr)_320px]">
        <div className="@3xl:order-2">{question}</div>
        <section className="min-w-0 rounded-2xl border border-line bg-[#0f1330] p-3 @3xl:order-1" aria-label={t('code.soc.logs')}>
          <div className="mb-2 flex flex-wrap items-center gap-1.5">
            {SOURCES.map((x) => (
              <button key={x} type="button" aria-pressed={src === x} onClick={() => setSrc(x)} className={cx('h-8 rounded-full px-3 text-[12px] font-semibold', src === x ? 'bg-white text-[#0f1330]' : 'bg-[#262b52] text-[#c8cdf0]')}>{t(`code.soc.src.${x}` as MessageKey)}</button>
            ))}
            <label className="ml-auto flex h-8 min-w-[10rem] flex-1 items-center gap-1.5 rounded-full bg-[#262b52] px-3 text-[#c8cdf0] @md:flex-none">
              <Search className="size-4 shrink-0" />
              <input value={q} onChange={(e) => setQ(e.target.value)} aria-label={t('code.soc.search')} placeholder={t('code.soc.search')} className="w-full bg-transparent text-[12.5px] text-white outline-none placeholder:text-[#8a90bd]" />
            </label>
          </div>
          <p className="mb-1 text-[11.5px] text-[#8a90bd]">{t('code.soc.count', { n: shown.length, total: logs.length })}</p>
          <ol className="max-h-[60vh] overflow-y-auto font-mono text-[12px] leading-relaxed">
            {shown.map((l) => (
              <li key={l.id}>
                <div role="button" tabIndex={0} aria-pressed={picked === l.id} aria-label={`${l.id} ${l.t} ${l.text}`}
                  onClick={() => setPicked(l.id)} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setPicked(l.id); } }}
                  className={cx('flex cursor-pointer flex-wrap items-baseline gap-x-2 rounded px-1.5 py-0.5 text-[#e6e8f5] hover:bg-[#262b52]', picked === l.id && 'bg-[#3a4070] ring-1 ring-[#a9a5ff]')}>
                  <span className="text-[#8a90bd]">{l.t}</span>
                  <span className={cx('rounded px-1 text-[10.5px] font-semibold', TONE[l.src])}>{l.src}</span>
                  <button type="button" title={t('code.soc.useIp')} onClick={(e) => { e.stopPropagation(); if (target === 'ip') setText(l.ip); setQ(l.ip); }} className="text-[#a9a5ff] underline-offset-2 hover:underline">{l.ip}</button>
                  <span className="min-w-0 break-all">{l.text}</span>
                </div>
              </li>
            ))}
          </ol>
        </section>
      </div>
    </div>
  );
}
