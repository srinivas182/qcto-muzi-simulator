import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { BookOpen, CheckCircle2, ClipboardCheck, Layers } from 'lucide-react';
import type { LearnActivity } from '@simuwork/core';
import { Badge, Card, EmptyState, Skeleton } from '../../../components/ui';
import { api } from '../../../lib/api';
import { useI18n } from '../../../lib/i18n';
import { SectionPage } from './useEnrolment';

/** Learner menu "Courses" (13 Dec 2026): every lesson of my programme in order, with what I have done. */
export default function Courses() {
  const { t } = useI18n();
  return <SectionPage title={t('lsec.courses')} lead={t('lsec.coursesLead')}>{(e) => <Lessons eid={e.id} />}</SectionPage>;
}

/** Story run (29 Dec 2026): learners looked for Assessments (tests, the workplace logbook) here; it sits on top. */
function AssessmentsRow({ eid }: { eid: string }) {
  const { t } = useI18n();
  return (
    <Link to={`/learn/enrolments/${eid}/assessments`} className="mb-4 flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 hover:border-brand">
      <ClipboardCheck className="size-5 text-[#7C3AED]" />
      <span className="flex-1"><span className="block font-semibold text-ink">{t('as.title')}</span><span className="block text-[13px] text-muted">{t('as.cardLead')}</span></span>
    </Link>
  );
}

function Lessons({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const list = q.data?.data.activities.filter((a) => a.kind === 'lesson');
  if (!list) return <Skeleton className="h-72 rounded-2xl" />;
  if (list.length === 0) return <><AssessmentsRow eid={eid} /><Card><EmptyState icon={<BookOpen className="size-6" />} title={t('lsec.noLessons')} body={t('lsec.noLessonsBody')} /></Card></>;
  const done = list.filter((a) => a.status === 'done').length;
  return (
    <>
      <AssessmentsRow eid={eid} />
      <p className="mb-3 text-[13px] font-semibold text-ink">{t('lsec.lessonsDone', { done, total: list.length })}</p>
      <Card className="overflow-hidden p-0">
        <ol className="divide-y divide-line">
          {list.map((a, i) => (
            <li key={a.id}>
              <Link to={`/learn/enrolments/${eid}/lessons/${a.id}`} className="flex items-center gap-3 px-4 py-3.5 hover:bg-surface-2">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-[13px] font-bold text-brand">
                  {a.status === 'done' ? <CheckCircle2 className="size-5" aria-label={t('lsec.done')} /> : i + 1}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block font-semibold text-ink">{a.title}</span>
                  {a.summary && <span className="block truncate text-[13px] text-muted">{a.summary}</span>}
                </span>
                <span className="shrink-0 text-right">
                  {a.status === 'started' && <Badge tone="brand">{t('lsec.started')}</Badge>}
                  <span className="block text-[12px] text-muted">{t('lsec.minutes', { n: a.minutes })}</span>
                </span>
              </Link>
            </li>
          ))}
        </ol>
      </Card>
      <Link to={`/learn/enrolments/${eid}/cards`} className="mt-4 flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 hover:border-brand">
        <Layers className="size-5 text-brand" />
        <span className="flex-1"><span className="block font-semibold text-ink">{t('lsec.cards')}</span><span className="block text-[13px] text-muted">{t('lsec.cardsLead')}</span></span>
      </Link>
    </>
  );
}
