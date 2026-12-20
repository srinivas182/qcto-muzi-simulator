import { lazy, Suspense } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Flame, Lock } from 'lucide-react';
import { challenges, levelOf, type LearnActivity, type LearnPath, intlLocale } from '@simuwork/core';
import { ChallengeCard } from '../../../components/course/ChallengeCard';
import { SimulatorSections } from '../../../components/course/SimulatorSections';
import { Skeleton } from '../../../components/ui';
import { api } from '../../../lib/api';
import { useI18n } from '../../../lib/i18n';
import { SectionPage } from './useEnrolment';

// P2d-2: coding mistakes met most, practised with AI (its own chunk; shows only when there are some).
const WeakSpots = lazy(() => import('../../../sim/workbench/WeakSpots'));

/** Learner menu "Challenges" (13 Dec 2026 "Simulate"; U1-3): new challenges, then every simulator, guided, practice and real job. */
export default function Simulate() {
  const { t } = useI18n();
  return <SectionPage title={t('lsec.simulate')} lead={t('lsec.simulateLead')}>{(e) => <Sims eid={e.id} />}</SectionPage>;
}

function Sims({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  const list = q.data?.data.activities;
  if (!list) return <Skeleton className="h-72 rounded-2xl" />;
  return (
    <>
      {/* U1-3: Challenges opens with the new challenge (a harder real job three days after passing one). */}
      {path.data && <div className="-mt-4 mb-4"><ChallengeCard eid={eid} path={path.data.data} /><Ladder path={path.data.data} /></div>}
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

/**
 * U5-1b (preview L2 "Challenges"): the real jobs passed, highest level first, with the mark and when; then the next
 * challenge, locked until it opens.
 */
function Ladder({ path }: { path: LearnPath }) {
  const { t, locale } = useI18n();
  const sims = path.stops.flatMap((s) => (s.type === 'unit' ? s.simulators : []));
  const passed = sims.filter((a) => a.job?.passed && a.job.passed_at).sort((a, b) => levelOf(b) - levelOf(a) || Date.parse(b.job!.passed_at!) - Date.parse(a.job!.passed_at!)).slice(0, 6);
  // The card above already says when the next one opens unless one is open now; then the ladder shows the one after.
  const all = challenges(sims);
  const locked = all.some((c) => c.open) ? all.filter((c) => !c.open).slice(0, 1) : [];
  if (passed.length === 0 && locked.length === 0) return null;
  const when = (d: string) => new Date(d).toLocaleString(intlLocale(locale), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  return (
    <ul aria-label={t('lh4.ladder')} className="mt-3 grid gap-2">
      {passed.map((a) => (
        <li key={a.id} className="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3">
          <span className="min-w-0 flex-1"><span className="block truncate text-[14px] font-semibold text-ink">{t('lh4.level', { n: levelOf(a), title: a.title })}</span>
            <span className="block text-[12px] text-muted">{t('lh4.passedOn', { when: when(a.job!.passed_at!) })}</span></span>
          <span className="rounded-full bg-[#E7F6F0] px-2.5 py-0.5 text-[13px] font-bold text-[#0B7A5C]">{a.job!.best}</span>
        </li>
      ))}
      {locked.map((c) => (
        <li key={c.activity.id} className="flex items-center gap-3 rounded-2xl border border-dashed border-line bg-surface/60 px-4 py-3 text-muted">
          <Lock className="size-4 shrink-0" aria-hidden />
          <span className="min-w-0 flex-1"><span className="block truncate text-[14px] font-semibold">{t('lh4.level', { n: c.level, title: c.activity.title })}</span>
            <span className="block text-[12px]">{t('lh4.unlocksIn', { n: Math.max(1, Math.ceil((Date.parse(c.opens_at) - Date.now()) / 86_400_000)) })}</span></span>
        </li>
      ))}
    </ul>
  );
}
