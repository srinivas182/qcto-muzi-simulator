import { Link } from 'react-router';
import { ReportBuilder } from './ReportBuilder';
import { useQuery } from '@tanstack/react-query';
import { FileDown } from 'lucide-react';
import type { ProviderReport } from '@simuwork/core';
import { WeekBars } from '../../components/reports/WeekBars';
import { Badge, Card, Skeleton } from '../../components/ui';
import { API_BASE, api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

/** Provider: every class at a glance, eight weeks of trends, seats and pass rates, each table as CSV (Sprint 9.3). */
export function AcademyOverview() {
  const { t } = useI18n();
  const { data: session } = useSession();
  const q = useQuery({ queryKey: ['provider-report'], queryFn: () => api<{ data: ProviderReport }>('/reports/provider') });
  const r = q.data?.data;
  const exp = can(session, 'reports.export');
  const csv = (table: string) => exp && <a href={`${API_BASE}/reports/provider.csv?table=${table}`} className="inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline"><FileDown className="size-3.5" />CSV</a>;
  if (!r) return <Skeleton className="h-96 rounded-2xl" />;
  const weeks = r.trends.map((w) => w.week);
  const pct = (v: number | null) => (v === null ? '–' : `${v}%`);
  return (
    <div className="sw-in space-y-6">
      <div className="flex items-end gap-3"><div className="flex-1"><h2 className="text-[22px] font-bold tracking-tight text-ink">{t('pr.title')}</h2><p className="text-[14px] text-muted">{t('pr.lead')}</p></div>{csv('trends')}</div>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <WeekBars label={t('pr.active')} weeks={weeks} values={r.trends.map((w) => w.active)} />
        <WeekBars label={t('pr.runs')} weeks={weeks} values={r.trends.map((w) => w.runs)} />
        <WeekBars label={t('pr.attendance')} weeks={weeks} values={r.trends.map((w) => w.attendance)} unit="%" />
        <WeekBars label={t('pr.competent')} weeks={weeks} values={r.trends.map((w) => w.competent)} />
      </div>

      <Card className="overflow-x-auto p-0">
        <div className="flex items-center justify-between px-5 pt-4"><h2 className="text-[16px] font-bold text-ink">{t('pr.classes')}</h2>{csv('classes')}</div>
        <table className="mt-2 w-full text-[14px]">
          <thead><tr className="border-b border-line text-left text-[12px] text-muted"><th className="px-5 py-2">{t('pr.class')}</th><th className="px-3">{t('pr.learners')}</th><th className="px-3">{t('pr.progress')}</th><th className="px-3">{t('pr.attendance')}</th><th className="px-3">{t('pr.needs')}</th><th /></tr></thead>
          <tbody>
            {r.classes.map((c) => (
              <tr key={c.id} className="border-b border-line last:border-0">
                <td className="px-5 py-2.5"><p className="font-semibold text-ink">{c.name}</p><p className="text-[12px] text-muted">{c.programme}</p></td>
                <td className="px-3 tabular-nums">{c.learners}</td>
                <td className="px-3 tabular-nums">{c.progress}%</td>
                <td className="px-3 tabular-nums">{pct(c.attendance)}</td>
                <td className="px-3">{c.below_80 > 0 && <Badge tone="danger">{t('pr.below80', { n: c.below_80 })}</Badge>} {c.quiet > 0 && <Badge tone="warning">{t('pr.quiet', { n: c.quiet })}</Badge>}</td>
                <td className="px-3 text-right"><Link to={`/admin/cohorts/${c.id}/report`} className="text-[13px] font-semibold text-brand hover:underline">{t('cr.open')}</Link></td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card className="p-5">
          <div className="flex items-center justify-between"><h2 className="text-[16px] font-bold text-ink">{t('pr.seats')}</h2>{csv('seats')}</div>
          <ul className="mt-2 divide-y divide-line">
            {r.seats.map((s) => (
              <li key={s.id} className="py-2.5">
                <div className="flex justify-between text-[14px]"><span className="font-semibold text-ink">{s.package}</span><span className="tabular-nums text-muted">{t('pr.seatsUsed', { used: s.used, seats: s.seats })}</span></div>
                <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-2"><div className="sw-grow h-full rounded-full bg-brand" style={{ width: `${Math.min(100, (100 * s.used) / Math.max(1, s.seats))}%` }} /></div>
                {s.ends_on && <p className="mt-1 text-[12px] text-muted">{t('pr.ends', { date: s.ends_on })}</p>}
              </li>
            ))}
          </ul>
        </Card>
        <Card className="p-5">
          <div className="flex items-center justify-between"><h2 className="text-[16px] font-bold text-ink">{t('pr.programmes')}</h2>{csv('programmes')}</div>
          <ul className="mt-2 divide-y divide-line">
            {r.programmes.map((p) => (
              <li key={p.code} className="flex items-center gap-3 py-2.5 text-[14px]">
                <span className="min-w-0 flex-1 font-semibold text-ink">{p.title}</span>
                <span className="text-right text-[13px] text-muted">{t('pr.jobPass', { rate: pct(p.job_pass_rate), n: p.job_runs })}<br />{t('pr.competentRate', { rate: pct(p.competent_rate), n: p.decisions })}</span>
              </li>
            ))}
          </ul>
        </Card>
      </div>
    </div>
  );
}

/** U5-4b (approved preview T4): Reports opens on "Build a report"; the academy overview is one of its choices. */
export default function ProviderReports() {
  return <ReportBuilder overview={<AcademyOverview />} />;
}
