/**
 * P4-2: the business numbers desk. A township business case (made by the business engine from the case's seed): the
 * owner's price, the cost of each sale, the expected sales, the monthly fixed costs and the start-up items. The
 * learner works out the numbers step by step, gives advice and writes a note to the owner. Numbers are read as
 * whole rands ("R 12 500" is 12500). Practice adds hints and "New business": a fresh seed, never reported.
 */
import { useMemo, useState, type ReactNode } from 'react';
import { Calculator, CheckCircle2, Lightbulb, RefreshCw, Store, X } from 'lucide-react';
import type { BizJob, ScenarioContent, ScenarioStep, SimMode } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { registerEnglish, useI18n } from '../../lib/i18n';
import enCode from 'virtual:locale/en/code';
import { DECISIONS, digits, generate, rands } from './engine';
import { practiceContent } from './practice';

registerEnglish(enCode);

export default function BizDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, practiceRun }: {
  job: BizJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
  practiceRun?: (content: ScenarioContent, onDone: () => void, onQuit: () => void) => ReactNode;
}) {
  const { t } = useI18n();
  const c = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const biz = useMemo(() => generate(c.seed), [c.seed]);
  const [text, setText] = useState('');
  const [answered, setAnswered] = useState<Record<string, string>>({});
  const [pending, setPending] = useState<{ id: string; value: string } | null>(null);
  const [fresh, setFresh] = useState<{ content: ScenarioContent; n: number } | null>(null);
  const [freshDone, setFreshDone] = useState(false);
  if (pending && pending.id !== step.id) {
    setAnswered((a) => ({ ...a, [pending.id]: pending.value }));
    setPending(null);
    setText('');
  }
  const practice = mode === 'practice';
  const target = 'target' in step ? step.target : '';
  const numeric = target !== 'decision' && target !== 'why';
  const submit = (value: string) => {
    const v = numeric ? digits(value) : value;
    if (v.trim() === '' || v === '-') return;
    setPending({ id: step.id, value: numeric ? rands(Number(v)) : v });
    onType(target, v);
  };
  const hints = step.hints.slice(0, hintsUsed);
  const fixedTotal = biz.fixed.length;

  if (fresh && practiceRun) {
    return (
      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface-2 px-4 py-3">
          <RefreshCw className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[13.5px] text-ink">{freshDone ? <strong>{t('code.biz.freshDone')}</strong> : t('code.biz.freshLead')}</p>
          <Button size="sm" variant="secondary" onClick={() => { setFresh({ content: practiceContent(job), n: fresh.n + 1 }); setFreshDone(false); }}>{t('code.biz.newCase')}</Button>
          <Button size="sm" variant="ghost" onClick={() => setFresh(null)}>{t('code.soc.backToJob')}</Button>
        </div>
        <div key={fresh.n}>{practiceRun(fresh.content, () => setFreshDone(true), () => setFresh(null))}</div>
      </div>
    );
  }

  const row = (label: string, value: string, strong = false) => (
    <div className="flex items-baseline justify-between gap-3 border-b border-line/70 py-1.5 last:border-0"><span className="text-[13.5px] text-ink">{label}</span><span className={cx('font-mono text-[14px] tabular-nums text-ink', strong && 'font-bold')}>{value}</span></div>
  );

  return (
    <div className="@container flex min-w-0 flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="flex items-center gap-1.5 rounded-full bg-brand-soft px-2.5 py-1 text-[12px] font-semibold text-brand"><Calculator className="size-4" />{t('code.biz.badge')}</span>
        {timer}
        <span className="flex-1" />
        {practice && practiceRun && <Button size="sm" variant="ghost" icon={<RefreshCw className="size-4" />} title={t('code.biz.newCaseLead')} onClick={() => setFresh({ content: practiceContent(job), n: 1 })}>{t('code.biz.newCase')}</Button>}
        <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
      </div>
      <p className="rounded-2xl border border-line bg-surface px-4 py-3 text-[15px] font-bold text-ink">{job.task.title} <span className="block text-[12.5px] font-normal text-muted">{job.task.detail}</span></p>
      <div className="grid gap-3 @3xl:grid-cols-[minmax(0,1fr)_340px]">
        <section className="space-y-3 rounded-2xl border border-line bg-surface p-4" aria-label={t('code.biz.case')}>
          <p className="flex items-start gap-2 text-[16px] font-bold text-ink"><Store className="mt-0.5 size-5 shrink-0 text-brand" />{t('code.biz.title', { owner: biz.owner, business: biz.business, place: biz.place })}</p>
          <div>
            <p className="text-[12px] font-semibold text-muted">{t('code.biz.sales')}</p>
            {row(t('code.biz.price', { unit: biz.unit }), rands(biz.price))}
            {row(t('code.biz.variable', { unit: biz.unit }), rands(biz.variable))}
            {row(t('code.biz.expected'), t('code.biz.perMonth', { n: biz.expected }))}
          </div>
          <div>
            <p className="text-[12px] font-semibold text-muted">{t('code.biz.fixed', { n: fixedTotal })}</p>
            {biz.fixed.map((x) => <div key={x.item}>{row(x.item, rands(x.amount))}</div>)}
          </div>
          <div>
            <p className="text-[12px] font-semibold text-muted">{t('code.biz.startup')}</p>
            {biz.startup.map((x) => <div key={x.item}>{row(x.item, rands(x.amount))}</div>)}
          </div>
        </section>
        <section className="rounded-2xl border border-line bg-surface p-4" aria-label={t('code.soc.question')}>
          <p className="text-[12px] font-semibold text-muted">{t('code.soc.stepN', { n: stepIndex + 1, total: steps.length })}</p>
          <p className="mt-1 text-[16px] font-bold leading-snug text-ink">{step.prompt}</p>
          {mistakes > 0 && <p role="status" className="mt-2 rounded-lg bg-[#FDECEA] px-3 py-2 text-[13px] text-[#B42318]">{t('code.biz.notYet')}</p>}
          <div className="mt-3 space-y-2">
            {target === 'decision' && DECISIONS.map((o) => <Button key={o} variant="secondary" className="w-full justify-start text-left" onClick={() => submit(o)}>{o}</Button>)}
            {numeric && (
              <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); submit(text); }}>
                <input inputMode="numeric" value={text} onChange={(e) => setText(e.target.value)} aria-label={step.prompt} placeholder={t('code.biz.numberPh')} className={cx(inputClass, 'font-mono')} />
                <Button type="submit" disabled={digits(text) === ''}>{t('code.soc.check')}</Button>
              </form>
            )}
            {target === 'why' && (
              <form onSubmit={(e) => { e.preventDefault(); submit(text); }}>
                <textarea value={text} onChange={(e) => setText(e.target.value)} aria-label={step.prompt} placeholder={t('code.biz.notePh')} className={cx(inputClass, 'h-auto min-h-24 py-2.5')} />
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
                <li key={s.id} className="flex gap-2"><CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#0B7A5C]" /><span className="min-w-0"><span className="text-muted">{s.prompt}</span> <strong className="text-ink">{answered[s.id]}</strong></span></li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </div>
  );
}
