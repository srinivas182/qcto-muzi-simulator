import { Flame } from 'lucide-react';
import { ATTENDANCE_AT_RISK, attendanceStreak, intlLocale, type MyAttendance } from '@simuwork/core';
import { Badge, Card, cx } from '../ui';
import { useI18n } from '../../lib/i18n';

/** A learner's attendance in one programme: rate, streak and each class (present, late, absent). OB-15: also on the Attendance page. */
export function AttendanceSummary({ m, title, children }: { m: MyAttendance; title?: string; children?: React.ReactNode }) {
  const { t, locale } = useI18n();
  const streak = attendanceStreak(m.sessions);
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { weekday: 'short', day: 'numeric', month: 'short' });
  return (
  <Card className="space-y-3 p-5">
    {title && <h2 className="text-[16px] font-bold text-ink">{title}</h2>}
    <div className="flex items-center gap-4">
      <div><p className={cx('text-[28px] font-bold tabular-nums', m.rate !== null && m.rate < ATTENDANCE_AT_RISK ? 'text-[#B42328]' : 'text-ink')}>{m.rate === null ? '–' : `${m.rate}%`}</p><p className="text-[12px] text-muted">{t('ck.rate')}</p></div>
      <div className="ml-auto text-right"><p className="inline-flex items-center gap-1 text-[22px] font-bold text-[#C2410C]"><Flame className="size-5" />{streak}</p><p className="text-[12px] text-muted">{t('ck.inARow')}</p></div>
    </div>
    {m.rate !== null && m.rate < ATTENDANCE_AT_RISK && <p className="rounded-xl bg-[#FDECEC] px-3 py-2 text-[13px] text-[#B42328]">{t('ck.atRisk', { n: ATTENDANCE_AT_RISK })}</p>}
    <div className="flex flex-wrap gap-1.5" aria-label={t('ck.history')}>
      {[...m.sessions].reverse().map((s) => (
        <span key={s.id} title={`${date(s.starts_at)}${s.title ? ` · ${s.title}` : ''}`} className={cx('size-5 rounded-md', s.status === 'present' ? 'bg-[#16A34A]' : s.status === 'late' ? 'bg-[#F59E0B]' : s.status === 'absent' ? 'bg-[#DC2626]' : 'border border-dashed border-line')} />
      ))}
    </div>
    <div className="flex gap-3 text-[12px] text-muted">
      <Badge tone="success">{t('ck.present')}</Badge><Badge tone="warning">{t('ck.late')}</Badge><Badge tone="danger">{t('ck.absent')}</Badge>
    </div>
    {children}
  </Card>
  );
}
