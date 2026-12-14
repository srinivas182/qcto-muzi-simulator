/**
 * P5-1: my mastery. Every outcome of my programme, unit by unit: proven (a mastery quiz at 80% or more for knowledge,
 * two clean passes without hints for practical work) or still to prove, with the step that proves it.
 */
import { Link, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Box, CheckCircle2, CircleDashed, ClipboardCheck } from 'lucide-react';
import enCode from 'virtual:locale/en/code';
import { Card, Skeleton, cx } from '../../components/ui';
import { api } from '../../lib/api';
import { registerEnglish, useI18n } from '../../lib/i18n';

registerEnglish(enCode);

export interface MasteryRow {
  code: string; unit: number; area: string; title: string; met: boolean;
  quiz: { questions: number; ready: boolean; best: number | null; met: boolean } | null;
  jobs: { passes: number; needed: number; simulators: { id: string; title: string }[]; met: boolean } | null;
}
export interface MasteryView { outcomes: MasteryRow[]; summary: { outcomes: number; met: number; percent: number }; ready: boolean }

export default function Mastery() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-mastery', eid], queryFn: () => api<{ data: MasteryView }>(`/learn/enrolments/${eid}/mastery`) });
  const m = q.data?.data;
  const units = m ? [...new Set(m.outcomes.map((o) => o.unit))] : [];
  return (
    <div className="sw-in mx-auto max-w-3xl">
      <Link to={`/learn/enrolments/${eid}`} className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('pth.back')}</Link>
      <h1 className="text-[24px] font-bold tracking-tight text-ink">{t('pth.mastery')}</h1>
      <p className="mt-1 text-[14px] text-muted">{t('code.mas.lead')}</p>
      {!m ? <Skeleton className="mt-5 h-72 rounded-2xl" /> : (
        <>
          <Card className="mt-5 flex items-center gap-4 p-5">
            <div className="relative grid size-20 shrink-0 place-items-center rounded-full" style={{ background: `conic-gradient(var(--brand-primary) ${m.summary.percent * 3.6}deg, var(--color-surface-2, #eef0f5) 0)` }} role="meter" aria-label={t('pth.mastery')} aria-valuenow={m.summary.percent} aria-valuemin={0} aria-valuemax={100}>
              <span className="grid size-16 place-items-center rounded-full bg-surface text-[18px] font-bold tabular-nums text-ink">{m.summary.percent}%</span>
            </div>
            <div>
              <p className="text-[16px] font-bold text-ink">{t('code.mas.count', { met: m.summary.met, n: m.summary.outcomes })}</p>
              <p className="text-[13px] text-muted">{m.ready ? t('code.mas.ready') : t('code.mas.notYet')}</p>
            </div>
          </Card>
          {units.map((u) => {
            const rows = m.outcomes.filter((o) => o.unit === u);
            return (
              <section key={u} className="mt-5" aria-labelledby={`mu${u}`}>
                <h2 id={`mu${u}`} className="text-[15px] font-bold text-ink">{rows[0]!.area}</h2>
                <ul className="mt-2 divide-y divide-line rounded-2xl border border-line bg-surface">
                  {rows.map((o) => (
                    <li key={o.code} className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center">
                      <span className="flex min-w-0 flex-1 items-start gap-2.5">
                        {o.met ? <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-[#0B7A5C]" aria-label={t('code.mas.met')} /> : <CircleDashed className="mt-0.5 size-5 shrink-0 text-muted" aria-label={t('code.mas.todo')} />}
                        <span className="min-w-0"><span className="block font-mono text-[11px] font-bold text-muted">{o.code}</span><span className="block text-[14px] text-ink">{o.title}</span></span>
                      </span>
                      <span className="flex shrink-0 flex-wrap gap-2 sm:justify-end">
                        {o.quiz && (o.quiz.ready
                          ? <Link to={`/learn/enrolments/${eid}/practice/mastery/${encodeURIComponent(o.code)}`} className={cx('inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-[13px] font-semibold', o.quiz.met ? 'bg-[#E7F6F0] text-[#0B7A5C]' : 'bg-brand text-white')}>
                            <ClipboardCheck className="size-4" />{o.quiz.met ? t('code.mas.quizMet', { n: o.quiz.best ?? 0 }) : o.quiz.best === null ? t('code.mas.quiz') : t('code.mas.quizBest', { n: o.quiz.best })}</Link>
                          : <span className="inline-flex h-9 items-center rounded-lg bg-surface-2 px-3 text-[12.5px] text-muted">{t('code.mas.quizSoon')}</span>)}
                        {o.jobs && (o.jobs.simulators[0]
                          ? <Link to={`/learn/enrolments/${eid}/simulators/${o.jobs.simulators[0].id}?run=job`} className={cx('inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-[13px] font-semibold', o.jobs.met ? 'bg-[#E7F6F0] text-[#0B7A5C]' : 'border-[1.5px] border-line text-ink hover:border-brand')}>
                            <Box className="size-4" />{t('code.mas.jobs', { n: Math.min(o.jobs.passes, o.jobs.needed), of: o.jobs.needed })}</Link>
                          : <span className="inline-flex h-9 items-center rounded-lg bg-surface-2 px-3 text-[12.5px] text-muted">{t('code.mas.jobsSoon')}</span>)}
                      </span>
                    </li>
                  ))}
                </ul>
              </section>
            );
          })}
        </>
      )}
    </div>
  );
}
