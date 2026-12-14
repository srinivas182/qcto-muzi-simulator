import { lazy, Suspense } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Flame } from 'lucide-react';
import type { LearnActivity } from '@simuwork/core';
import { SimulatorSections } from '../../../components/course/SimulatorSections';
import { Skeleton } from '../../../components/ui';
import { api } from '../../../lib/api';
import { useI18n } from '../../../lib/i18n';
import { SectionPage } from './useEnrolment';

// P2d-2: coding mistakes met most, practised with AI (its own chunk; shows only when there are some).
const WeakSpots = lazy(() => import('../../../sim/workbench/WeakSpots'));

/** Learner menu "Simulate" (13 Dec 2026): every simulator of my programme, guided, practice and real job. */
export default function Simulate() {
  const { t } = useI18n();
  return <SectionPage title={t('lsec.simulate')} lead={t('lsec.simulateLead')}>{(e) => <Sims eid={e.id} />}</SectionPage>;
}

function Sims({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const list = q.data?.data.activities;
  if (!list) return <Skeleton className="h-72 rounded-2xl" />;
  return (
    <>
      <Suspense fallback={null}><WeakSpots eid={eid} /></Suspense>
      <SimulatorSections eid={eid} activities={list} />
      {list.filter((a) => a.kind === 'scenario').length >= 2 && (
        <Link to={`/learn/enrolments/${eid}/rush`} className="mt-4 flex items-center gap-3 rounded-2xl border border-[#F97316]/40 bg-[#FFF4EC] px-4 py-3 hover:border-[#F97316] dark:bg-[#F97316]/10">
          <Flame className="size-5 text-[#F97316]" />
          <span className="flex-1"><span className="block font-semibold text-ink">{t('rush.title')}</span><span className="block text-[13px] text-muted">{t('rush.lead')}</span></span>
        </Link>
      )}
    </>
  );
}
