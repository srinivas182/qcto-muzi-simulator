import { Link, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import type { LearnerReport } from '@simuwork/core';
import { LearnerReportView } from '../../components/reports/LearnerReportView';
import { Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** Learner: "My report", everything about my progress on one page, with what to practise next (Sprint 9.2). */
export default function Report() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-report', eid], queryFn: () => api<{ data: LearnerReport }>(`/learn/enrolments/${eid}/report`) });
  return (
    <div className="sw-in mx-auto max-w-3xl space-y-4">
      <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('lp.allLessons')}</Link>
      <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('rep.title')}</h1>
      {q.data ? <LearnerReportView r={q.data.data} eid={eid} mode="learner" /> : <Skeleton className="h-96 rounded-2xl" />}
    </div>
  );
}
