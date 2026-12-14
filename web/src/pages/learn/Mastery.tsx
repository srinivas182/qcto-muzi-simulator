/**
 * P5-1: my mastery. P5-2: the Ready badge once every outcome is proven, and the confidence meter (how sure I feel,
 * against what I proved). Every outcome of my programme, unit by unit: proven (a mastery quiz at 80% or more for knowledge,
 * two clean passes without hints for practical work) or still to prove, with the step that proves it.
 */
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ArrowLeft, Award, Box, CheckCircle2, CircleDashed, ClipboardCheck } from 'lucide-react';
import enCode from 'virtual:locale/en/code';
import { Card, Skeleton, cx } from '../../components/ui';
import { api } from '../../lib/api';
import { registerEnglish, useI18n } from '../../lib/i18n';

registerEnglish(enCode);

export interface MasteryRow {
  code: string; unit: number; area: string; title: string; met: boolean;
  quiz: { questions: number; ready: boolean; best: number | null; met: boolean } | null;
  jobs: { passes: number; needed: number; simulators: { id: string; title: string }[]; met: boolean } | null;
  confidence: number | null; flag: 'confident_not_able' | 'able_unsure' | null;
}
export interface MasteryView {
  badge: { id: string; title: string; url: string | null; shared: boolean } | null;
  outcomes: MasteryRow[]; summary: { outcomes: number; met: number; percent: number; flags: number }; ready: boolean;
}

const LEVELS = [1, 2, 3] as const;

/** P5-2: "How sure are you?" Three taps; the answer is compared with what the learner proved. */
function Confidence({ eid, o }: { eid: string; o: MasteryRow }) {
  const { t } = useI18n();
  const qc = useQueryClient();
  const rate = useMutation({
    mutationFn: (level: number) => api<{ data: MasteryView }>(`/learn/enrolments/${eid}/mastery/${encodeURIComponent(o.code)}/confidence`, { method: 'PUT', body: { level } }),
    onSuccess: (res) => qc.setQueryData(['learn-mastery', eid], res),
  });
  return (
    <div className="pl-[30px]">
      <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label={t('code.mas.sure')}>
        <span className="mr-1 text-[12px] text-muted">{t('code.mas.sure')}</span>
        {LEVELS.map((l) => (
          <button key={l} type="button" aria-pressed={o.confidence === l} disabled={rate.isPending} onClick={() => rate.mutate(l)}
            className={cx('h-7 rounded-full px-2.5 text-[12px] font-semibold transition-colors', o.confidence === l ? 'bg-ink text-surface' : 'bg-surface-2 text-muted hover:text-ink')}>
            {t(`code.mas.c${l}`)}
          </button>
        ))}
      </div>
      {o.flag && <p className={cx('mt-1.5 text-[12.5px]', o.flag === 'confident_not_able' ? 'text-[#B25E00]' : 'text-[#0B7A5C]')}>{t(o.flag === 'confident_not_able' ? 'code.mas.fSure' : 'code.mas.fUnsure')}</p>}
    </div>
  );
}

/** P5-2: the Ready badge, earned when every outcome is proven. */
function ReadyBadge({ badge }: { badge: NonNullable<MasteryView['badge']> }) {
  const { t } = useI18n();
  const [copied, setCopied] = useState(false);
  return (
    <Card className="sw-pop mt-4 flex items-center gap-4 border-[#C9A24B] p-5">
      <span className="grid size-14 shrink-0 place-items-center rounded-full bg-gradient-to-b from-brand to-nav ring-4 ring-[#C9A24B]"><Award className="size-7 text-[#F2D27A]" /></span>
      <div className="min-w-0 flex-1">
        <p className="text-[16px] font-bold text-ink">{t('code.mas.badge')}</p>
        <p className="text-[13px] text-muted">{t('code.mas.badgeLead')}</p>
      </div>
      {badge.url && badge.shared && (
        <button type="button" className="h-9 shrink-0 rounded-lg bg-brand px-3 text-[13px] font-semibold text-white"
          onClick={() => { void navigator.clipboard?.writeText(badge.url!).then(() => setCopied(true), () => undefined); }}>
          {copied ? t('code.mas.copied') : t('code.mas.copy')}
        </button>
      )}
    </Card>
  );
}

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
          {m.badge && <ReadyBadge badge={m.badge} />}
          {units.map((u) => {
            const rows = m.outcomes.filter((o) => o.unit === u);
            return (
              <section key={u} className="mt-5" aria-labelledby={`mu${u}`}>
                <h2 id={`mu${u}`} className="text-[15px] font-bold text-ink">{rows[0]!.area}</h2>
                <ul className="mt-2 divide-y divide-line rounded-2xl border border-line bg-surface">
                  {rows.map((o) => (
                    <li key={o.code} className="px-4 py-3"><div className="flex flex-col gap-2 sm:flex-row sm:items-center">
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
                    </div><Confidence eid={eid} o={o} /></li>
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
