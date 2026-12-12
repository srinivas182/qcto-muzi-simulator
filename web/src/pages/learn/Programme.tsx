import { RecapCard } from '../../components/course/RecapCard';
import { SimulatorSections } from '../../components/course/SimulatorSections';
import { Link, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, ClipboardCheck, ListChecks, CalendarCheck, Flame, Trophy } from 'lucide-react';
import type { LearnActivity, LearnPath } from '@simuwork/core';
import { BadgeList } from '../../components/course/BadgeList';
import { LearningPathView } from '../../components/course/LearningPath';
import { Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * Learner: my programme as a learning path (J1): units in the same rhythm (watch, practise, check) with recap
 * checkpoints, the next step first, and credits towards the qualification. Everything else follows below.
 */
export default function Programme() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  const data = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const p = path.data?.data;
  const d = data.data?.data;

  return (
    <div className="sw-in mx-auto max-w-2xl">
      <Link to="/learn" className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('lh.back')}</Link>
      <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('lp.title')}</h1>
      {!p ? (path.isPending && <Skeleton className="mt-6 h-72 rounded-2xl" />) : (
        <>
          <div className="mt-4" aria-label={t('lh.progress')}>
            <div className="flex justify-between text-[13px]"><span className="font-semibold text-ink">{t('lh.progress')}</span><span className="text-muted">{p.progress}%</span></div>
            <div className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-surface-2"><div className="sw-grow h-full rounded-full bg-brand" style={{ width: `${p.progress}%` }} /></div>
            <p className="mt-1.5 flex flex-wrap gap-x-4 text-[13px] text-muted">
              {p.units > 0 && <span>{t('pth.units', { done: p.units_done, total: p.units })}</span>}
              {p.credits.total > 0 && <span className="font-semibold text-ink">{t('pth.credits', { earned: p.credits.earned, total: p.credits.total })}</span>}
            </p>
          </div>
          <LearningPathView eid={eid} path={p} />
          <BadgeList eid={eid} />
        </>
      )}
      <>
          <RecapCard eid={eid} />
          <h2 className="mt-6 text-[16px] font-bold text-ink">{t('pth.other')}</h2>
          {d && <SimulatorSections eid={eid} activities={d.activities} />}
          <Link to={`/learn/enrolments/${eid}/report`} className="mt-4 flex items-center gap-3 rounded-2xl border border-brand/30 bg-brand-soft px-4 py-3 hover:border-brand">
            <Trophy className="size-5 text-brand" />
            <span className="flex-1"><span className="block font-semibold text-ink">{t('rep.title')}</span><span className="block text-[13px] text-muted">{t('rep.cardLead')}</span></span>
          </Link>
          {d && d.activities.filter((a) => a.kind === 'scenario').length >= 2 && (
            <Link to={`/learn/enrolments/${eid}/rush`} className="mt-3 flex items-center gap-3 rounded-2xl border border-[#F97316]/40 bg-[#FFF4EC] px-4 py-3 hover:border-[#F97316] dark:bg-[#F97316]/10">
              <Flame className="size-5 text-[#F97316]" />
              <span className="flex-1"><span className="block font-semibold text-ink">{t('rush.title')}</span><span className="block text-[13px] text-muted">{t('rush.lead')}</span></span>
            </Link>
          )}
          <Link to={`/learn/enrolments/${eid}/attendance`} className="mt-3 flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 hover:border-brand">
            <CalendarCheck className="size-5 text-brand" />
            <span className="flex-1"><span className="block font-semibold text-ink">{t('ck.title')}</span><span className="block text-[13px] text-muted">{t('ck.cardLead')}</span></span>
          </Link>
          <Link to={`/learn/enrolments/${eid}/checklist`} className="mt-3 flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 hover:border-brand">
            <ListChecks className="size-5 text-brand" />
            <span className="flex-1"><span className="block font-semibold text-ink">{t('jr.title')}</span><span className="block text-[13px] text-muted">{t('jr.cardLead')}</span></span>
          </Link>
          <Link to={`/learn/enrolments/${eid}/assessments`} className="mt-3 flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 hover:border-brand">
            <ClipboardCheck className="size-5 text-brand" />
            <span className="flex-1"><span className="block font-semibold text-ink">{t('as.title')}</span><span className="block text-[13px] text-muted">{t('as.cardLead')}</span></span>
          </Link>
      </>
    </div>
  );
}
