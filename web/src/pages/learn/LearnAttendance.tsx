import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ClipboardCheck, QrCode } from 'lucide-react';
import type { LearnEnrolment, LearnHomeData, MyAttendance } from '@simuwork/core';
import { Button, Card, PageHeader, Skeleton } from '../../components/ui';
import { CheckInPhone } from '../../components/learn/CheckInPhone';
import { AttendanceSummary } from '../../components/learn/AttendanceSummary';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * OB-15 (Varad and Srini, 25 Dec 2026): one Attendance page in the learner's menu, so nobody has to find it inside a
 * course. The check-in phone and where it stands, the button to check in to class, and "My classes" for each course.
 */
export default function LearnAttendance() {
  const { t } = useI18n();
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const list = home.data?.data.enrolments;
  return (
    <div className="sw-in mx-auto max-w-2xl space-y-4">
      <PageHeader title={t('lat.title')} lead={t('lat.lead')} />
      <Card className="flex flex-wrap items-center gap-3 p-5">
        <QrCode className="size-6 shrink-0 text-brand" aria-hidden />
        <p className="min-w-0 flex-1 text-[14px] text-ink">{t('lat.checkInLead')}</p>
        <Link to="/learn/check-in"><Button>{t('ck.title')}</Button></Link>
      </Card>
      <CheckInPhone />
      <Link to="/learn/practical" className="block"><Card className="flex items-center gap-3 p-4 hover:bg-surface-2"><ClipboardCheck className="size-6 shrink-0 text-brand" aria-hidden />
        <span className="min-w-0 flex-1"><span className="block font-semibold text-ink">{t('lat.practical')}</span><span className="text-[13px] text-muted">{t('lat.practicalLead')}</span></span></Card></Link>
      <h2 className="pt-2 text-[18px] font-bold text-ink">{t('ck.history')}</h2>
      {!list ? <Skeleton className="h-32 rounded-2xl" /> : list.length === 0 ? <Card className="p-5 text-[14px] text-muted">{t('lat.none')}</Card>
        : list.map((e) => <CourseAttendance key={e.id} e={e} />)}
    </div>
  );
}

function CourseAttendance({ e }: { e: LearnEnrolment }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['my-attendance', e.id], queryFn: () => api<{ data: MyAttendance }>(`/learn/enrolments/${e.id}/attendance`) });
  const m = q.data?.data;
  if (!m) return <Skeleton className="h-32 rounded-2xl" />;
  return (
    <AttendanceSummary m={m} title={`${e.programme.title} · ${e.cohort.name}`}>
      {m.sessions.length === 0 && <p className="text-[13px] text-muted">{t('lat.noClasses')}</p>}
    </AttendanceSummary>
  );
}
