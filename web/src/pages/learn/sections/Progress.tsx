import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ClipboardCheck } from 'lucide-react';
import type { LearnerReport } from '@simuwork/core';
import { LearnerReportView } from '../../../components/reports/LearnerReportView';
import { Skeleton } from '../../../components/ui';
import { api } from '../../../lib/api';
import { useI18n } from '../../../lib/i18n';
import { SectionPage } from './useEnrolment';

/** Learner menu "Progress" (13 Dec 2026): my report (progress, results, what to practise next) and my assessments. */
export default function Progress() {
  const { t } = useI18n();
  return <SectionPage title={t('lsec.progress')} lead={t('lsec.progressLead')}>{(e) => <Report eid={e.id} />}</SectionPage>;
}

function Report({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-report', eid], queryFn: () => api<{ data: LearnerReport }>(`/learn/enrolments/${eid}/report`) });
  return (
    <div className="space-y-4">
      {q.data ? <LearnerReportView r={q.data.data} eid={eid} mode="learner" /> : <Skeleton className="h-96 rounded-2xl" />}
      <Link to={`/learn/enrolments/${eid}/assessments`} className="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 hover:border-brand">
        <ClipboardCheck className="size-5 text-brand" />
        <span className="flex-1"><span className="block font-semibold text-ink">{t('as.title')}</span><span className="block text-[13px] text-muted">{t('as.cardLead')}</span></span>
      </Link>
    </div>
  );
}
