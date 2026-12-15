/**
 * U2-4e: the workshop safety walk and preventive maintenance desk (US 114636). A workshop (made by the safety engine
 * from a seed) as cards by place: the learner taps every hazard (tapping something that is fine is a mistake), makes
 * each hazard safe (a dangerous choice fails a real job), does a maintenance job by tapping its steps in order, and
 * writes the log.
 */
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, ClipboardList, HardHat, Lightbulb, RefreshCw, X } from 'lucide-react';
import type { SafetyJob, ScenarioContent, ScenarioStep, SimMode } from '@simuwork/core';
import { Button, cx, inputClass } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { allFound, allMade, choose, generate, hazardsOf, next, ordered, startState, tag, type SafetyState } from './engine';
import { practiceContent } from './practice';

export default function SafetyDesk({ job, variant, step, stepIndex, steps, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, practiceRun }: {
  job: SafetyJob; variant: string | null; step: ScenarioStep; stepIndex: number; steps: ScenarioStep[]; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
  practiceRun?: (content: ScenarioContent, onDone: () => void, onQuit: () => void) => ReactNode;
}) {
  const { t } = useI18n();
  const k = job.cases.find((x) => x.id === variant) ?? job.cases[0]!;
  const c = useMemo(() => generate(k.level, k.seed), [k.level, k.seed]);
  const [s, setS] = useState<SafetyState>(startState);
  const [said, setSaid] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [fresh, setFresh] = useState<{ content: ScenarioContent; n: number } | null>(null);
  const sent = useRef<Set<string>>(new Set());
  const target = 'target' in step ? step.target : '';
  const hints = step.hints.slice(0, hintsUsed);
  const once = (key: string, value: string) => { if (!sent.current.has(key)) { sent.current.add(key); onType(target, value); } };

  useEffect(() => {
    if (target === 'spot' && allFound(c, s)) once('spot', 'found');
    if (target === 'act' && allMade(c, s)) once('act', 'safe');
    if (target === 'maint' && ordered(c, s)) once('maint', 'done');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [target, s, c]);

  if (fresh && practiceRun) return <div key={fresh.n}>{practiceRun(fresh.content, () => setFresh(null), () => setFresh(null))}</div>;

  const tapItem = (id: string) => {
    if (target !== 'spot') return;
    const r = tag(c, s, id);
    setS(r.state);
    if (!r.ok) { setSaid(t('tsd.sf.isFine')); onType('spot', `fine:${id}`); } else setSaid(null);
  };
  const pick = (hazard: string, action: string) => {
    const r = choose(c, s, hazard, action);
    setS(r.state);
    setSaid(r.ok ? t('tsd.sf.madeSafe') : r.danger ? t('tsd.sf.danger') : t('tsd.sf.notBest'));
    if (r.danger) onType('act', `harm:${hazard}`); // a dangerous choice is a critical mistake; a weak one just asks again
  };
  const tapStep = (id: string) => {
    const r = next(c, s, id);
    setS(r.state);
    setSaid(r.ok ? null : t('tsd.sf.notNext'));
    if (!r.ok) onType('maint', `order:${id}`);
  };
  const found = hazardsOf(c).filter((h) => s.tagged.includes(h.id)).length;
  const byPlace = c.items.reduce<Record<string, typeof c.items>>((acc, i) => ({ ...acc, [i.where]: [...(acc[i.where] ?? []), i] }), {});

  return (
    <div className="flex flex-col gap-3">
      <div className="rounded-2xl border border-line bg-surface p-4">
        <div className="flex flex-wrap items-center gap-2">
          <HardHat className="size-5 shrink-0 text-brand" />
          <p className="min-w-0 flex-1 text-[14px] font-semibold text-ink">{job.ticket?.text ?? t('tsd.sf.title', { workshop: c.workshop })}</p>
          {timer}
          <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
        </div>
        <div className="mt-3 rounded-xl bg-brand-soft p-3">
          <p className="text-[12px] font-bold text-brand">{t('tsd.net.step', { n: stepIndex + 1, total: steps.length })}</p>
          <p className="mt-0.5 text-[15px] font-semibold text-ink">{step.prompt}</p>
          {target === 'spot' && <p className="mt-1 text-[13px] text-ink">{t('tsd.sf.found', { n: found })}</p>}
          {mistakes > 0 && <p className="mt-1 text-[13px] font-semibold text-[#B45309]">{t('tsd.sf.notYet')}</p>}
          {hints.map((h) => <p key={h} className="mt-1 flex gap-1.5 text-[13px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B45309]" />{h}</p>)}
          {target === 'log' && (
            <form className="mt-2 flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim().length >= 10) onType('log', text.trim()); }}>
              <textarea value={text} onChange={(e) => setText(e.target.value)} rows={3} maxLength={800} aria-label={step.prompt} className={cx(inputClass, 'h-auto py-2')} placeholder={t('tsd.sf.logPh')} />
              <Button size="sm" type="submit" disabled={text.trim().length < 10}>{t('tsd.sf.signLog')}</Button>
            </form>
          )}
          {mode === 'practice' && step.hints.length > hintsUsed && <button type="button" onClick={onHint} className="mt-2 text-[13px] font-semibold text-brand hover:underline">{t('tsd.net.hint')}</button>}
        </div>
        {said && <p role="status" className="mt-2 rounded-lg bg-[#FFF8E6] px-3 py-2 text-[13px] font-semibold text-ink">{said}</p>}
      </div>

      {(target === 'spot' || target === 'act') && (
        <div className="grid gap-3 md:grid-cols-2">
          {Object.entries(byPlace).map(([place, items]) => (
            <section key={place} aria-label={place} className="rounded-2xl border border-line bg-surface p-3">
              <p className="text-[12px] font-bold text-muted">{place}</p>
              {items.map((i) => {
                const tagged = s.tagged.includes(i.id);
                const fine = s.wrongTags.includes(i.id);
                if (target === 'act' && !i.hazard) return null;
                return (
                  <div key={i.id} className="mt-2">
                    <button type="button" onClick={() => tapItem(i.id)} aria-pressed={tagged} disabled={target !== 'spot'}
                      className={cx('flex w-full items-start gap-2 rounded-xl border-[1.5px] p-2.5 text-left text-[13px] text-ink', tagged ? 'border-[#B45309] bg-[#FFF8E6]' : fine ? 'border-line bg-surface-2' : 'border-line hover:border-brand')}>
                      {tagged ? <AlertTriangle className="mt-0.5 size-4 shrink-0 text-[#B45309]" /> : fine ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#0B7A5C]" /> : <span className="mt-0.5 size-4 shrink-0 rounded-full border border-line" />}
                      <span>{i.text}</span>
                    </button>
                    {target === 'act' && i.hazard && (
                      <div role="radiogroup" aria-label={i.text} className="mt-1.5 flex flex-col gap-1 pl-6">
                        {i.actions!.map((a) => {
                          const chosen = s.actions[i.id] === a.id;
                          return <button key={a.id} type="button" role="radio" aria-checked={chosen} onClick={() => pick(i.id, a.id)} disabled={!!s.actions[i.id]}
                            className={cx('rounded-lg border px-2.5 py-1.5 text-left text-[12.5px]', chosen ? 'border-[#0B7A5C] bg-[#E7F6F0] font-semibold text-ink' : 'border-line text-ink hover:border-brand')}>{a.text}</button>;
                        })}
                      </div>
                    )}
                  </div>
                );
              })}
            </section>
          ))}
        </div>
      )}

      {(target === 'maint' || target === 'log') && (
        <div className="grid gap-3 md:grid-cols-2">
          <section aria-label={t('tsd.sf.stepsLeft')} className="rounded-2xl border border-line bg-surface p-3">
            <p className="flex items-center gap-1.5 text-[13px] font-bold text-ink"><ClipboardList className="size-4" />{c.procedure.title}</p>
            <div className="mt-2 flex flex-col gap-1.5">
              {c.shuffled.filter((id) => !s.order.includes(id)).map((id) => {
                const st = c.procedure.steps.find((x) => x.id === id)!;
                return <button key={id} type="button" onClick={() => tapStep(id)} disabled={target !== 'maint'} className="rounded-lg border-[1.5px] border-line px-3 py-2 text-left text-[13px] text-ink hover:border-brand">{st.text}</button>;
              })}
            </div>
          </section>
          <section aria-label={t('tsd.sf.done')} className="rounded-2xl border border-line bg-surface p-3">
            <p className="text-[13px] font-bold text-ink">{t('tsd.sf.done')}</p>
            <ol className="mt-2 list-decimal pl-5 text-[13px] text-ink">{s.order.map((id) => <li key={id}>{c.procedure.steps.find((x) => x.id === id)!.text}</li>)}</ol>
          </section>
        </div>
      )}
      {mode === 'practice' && practiceRun && <Button size="sm" variant="ghost" className="self-start" icon={<RefreshCw className="size-4" />} onClick={() => setFresh({ content: practiceContent(job, k.level), n: 1 })}>{t('tsd.sf.newWorkshop')}</Button>}
    </div>
  );
}
