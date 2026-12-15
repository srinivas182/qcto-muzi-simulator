import { useNavigate, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import type { LearnerReport as Report } from '@simuwork/core';
import { LearnerReportView } from '../../components/reports/LearnerReportView';
import { TriesReport } from '../../components/reports/TriesReport';
import { Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** Staff, moderators and QCTO verifiers: one learner's consolidated report (Sprint 9.2). */
export default function LearnerReport() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const nav = useNavigate();
  const q = useQuery({ queryKey: ['learner-report', eid], queryFn: () => api<{ data: Report }>(`/enrolments/${eid}/report`) });
  return (
    <div className="sw-in mx-auto max-w-4xl space-y-4">
      <button type="button" onClick={() => nav(-1)} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('rep.back')}</button>
      {q.data ? <LearnerReportView r={q.data.data} eid={eid} mode="staff" /> : <Skeleton className="h-96 rounded-2xl" />}
      {q.data && <TriesReport eid={eid} name={q.data.data.learner.name} />}
    </div>
  );
}
