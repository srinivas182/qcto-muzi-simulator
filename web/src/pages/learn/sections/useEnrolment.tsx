import { Link, useSearchParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { GraduationCap } from 'lucide-react';
import type { LearnEnrolment, LearnHomeData } from '@simuwork/core';
import { Card, cx, EmptyState, Skeleton } from '../../../components/ui';
import { api } from '../../../lib/api';
import { useI18n } from '../../../lib/i18n';

/**
 * Simulate, Courses and Progress (13 Dec 2026): the learner's programmes, with the one shown chosen by ?e= (the first
 * one by default). A learner with one programme sees no picker.
 */
export function useEnrolment(): { enrolments: LearnEnrolment[] | null; current: LearnEnrolment | null } {
  const [params] = useSearchParams();
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const list = home.data?.data.enrolments ?? null;
  const current = list ? (list.find((e) => e.id === params.get('e')) ?? list[0] ?? null) : null;

  return { enrolments: list, current };
}

export function SectionPage({ title, lead, children }: { title: string; lead: string; children: (e: LearnEnrolment) => React.ReactNode }) {
  const { t } = useI18n();
  const { enrolments, current } = useEnrolment();
  const [, setParams] = useSearchParams();
  return (
    <div className="sw-in mx-auto max-w-3xl">
      <h1 className="text-[26px] font-bold tracking-tight text-ink">{title}</h1>
      <p className="mt-1 text-[14px] text-muted">{lead}</p>
      {enrolments && enrolments.length > 1 && (
        <div role="tablist" aria-label={t('lsec.programme')} className="mt-4 inline-flex flex-wrap rounded-xl bg-surface-2 p-1">
          {enrolments.map((e) => (
            <button key={e.id} type="button" role="tab" aria-selected={current?.id === e.id} onClick={() => setParams({ e: e.id })}
              className={cx('h-9 rounded-lg px-3.5 text-[13px] font-semibold transition', current?.id === e.id ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>{e.programme.title}</button>
          ))}
        </div>
      )}
      <div className="mt-5">
        {!enrolments ? <Skeleton className="h-72 rounded-2xl" /> : current === null
          ? <Card><EmptyState icon={<GraduationCap className="size-6" />} title={t('lsec.none')} body={t('lsec.noneBody')} action={<Link to="/learn" className="text-[14px] font-semibold text-brand hover:underline">{t('lh.back')}</Link>} /></Card>
          : children(current)}
      </div>
    </div>
  );
}
