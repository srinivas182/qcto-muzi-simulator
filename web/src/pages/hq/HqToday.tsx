import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Box, Building2, Clock, ListChecks, Users } from 'lucide-react';
import type { HqReport } from '@simuwork/core';
import { useSignedIn } from '../../app/access';
import { Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * R2 (13 Dec 2026): HQ's home shows how the platform is doing at a glance: providers and seats, learners active this
 * week, simulator runs, what waits for an expert's review, each programme's runs and pass rate, and providers that
 * have gone quiet. Each part only for staff whose menu has that area.
 */
export default function HqToday() {
  const { t } = useI18n();
  const session = useSignedIn();
  const has = (id: string) => session.navigation.some((n) => n.id === id);
  const report = useQuery({ queryKey: ['hq-report'], enabled: has('hq.reports'), queryFn: () => api<{ data: HqReport }>('/platform/reports') });
  const review = useQuery({ queryKey: ['review-queue'], enabled: has('hq.review'), queryFn: () => api<{ data: { id: string }[] }>('/platform/review-queue') });
  const r = report.data?.data;
  if (!has('hq.reports') && !has('hq.review')) return null;
  if (has('hq.reports') && !r) return <Skeleton className="mb-8 h-40 rounded-2xl" />;
  const providers = r?.providers ?? [];
  const seats = providers.reduce((s, p) => s + p.seats, 0);
  const used = providers.reduce((s, p) => s + p.used, 0);
  const active = providers.reduce((s, p) => s + p.active_week, 0);
  const runs = (r?.programmes ?? []).reduce((s, p) => s + p.runs, 0);
  const quiet = providers.filter((p) => p.quiet);
  const waiting = review.data?.data.length ?? null;
  const tile = (Icon: typeof Users, label: string, value: string, to: string, warn = false) => (
    <Link key={label} to={to} className={cx('rounded-2xl border p-4 transition hover:border-brand', warn ? 'border-[#F5C26B] bg-[#FFF7E6] dark:bg-[#9A5B00]/20' : 'border-line bg-surface')}>
      <span className="flex items-center gap-2 text-[13px] text-muted"><Icon className={cx('size-4', warn ? 'text-[#B25E00]' : 'text-brand')} />{label}</span>
      <span className="mt-1 block text-[26px] font-bold tracking-tight text-ink">{value}</span>
    </Link>
  );
  return (
    <div className="mb-10 grid gap-6">
      <section aria-label={t('r1.numbers')} className="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fit,minmax(190px,1fr))]">
        {r && tile(Building2, t('r2.providers'), String(providers.length), '/hq/providers')}
        {r && tile(Users, t('r2.seats'), `${used} / ${seats}`, '/hq/reports')}
        {r && tile(Clock, t('r2.activeWeek'), String(active), '/hq/reports')}
        {r && tile(Box, t('r2.runs'), String(runs), '/hq/reports')}
        {waiting !== null && tile(ListChecks, t('r2.review'), String(waiting), '/hq/review', waiting > 0)}
      </section>
      {r && (
        <div className="grid gap-6 lg:grid-cols-[3fr_2fr]">
          <section>
            <div className="mb-3 flex items-baseline justify-between"><h2 className="text-[16px] font-bold text-ink">{t('r2.programmes')}</h2><Link to="/hq/programmes" className="text-[13px] font-semibold text-brand hover:underline">{t('r1.all')}</Link></div>
            <Card className="overflow-hidden p-0">
              <table className="w-full text-[13px]">
                <thead className="bg-surface-2 text-left text-[12px] text-muted"><tr><th className="px-4 py-2 font-semibold">{t('r2.programme')}</th><th className="px-3 py-2 text-right font-semibold">{t('r2.sims')}</th><th className="px-3 py-2 text-right font-semibold">{t('r2.runsCol')}</th><th className="px-3 py-2 text-right font-semibold">{t('r2.passRate')}</th></tr></thead>
                <tbody className="divide-y divide-line">
                  {r.programmes.map((p) => (
                    <tr key={p.code}>
                      <td className="px-4 py-2.5"><Link to={`/hq/programmes/${p.code}`} className="font-semibold text-ink hover:text-brand">{p.title}</Link><span className="block text-[12px] text-muted">{t('r2.providersN', { n: p.providers })}</span></td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{p.simulators}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{p.runs}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{p.pass_rate === null ? '–' : `${p.pass_rate}%`}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </Card>
          </section>
          <section>
            <div className="mb-3 flex items-baseline justify-between"><h2 className="text-[16px] font-bold text-ink">{t('r2.quiet')}</h2><Link to="/hq/providers" className="text-[13px] font-semibold text-brand hover:underline">{t('r1.all')}</Link></div>
            <Card className="p-4">
              {quiet.length === 0 ? <p className="text-[14px] text-muted">{t('r2.noQuiet')}</p> : (
                <ul className="grid gap-1">
                  {quiet.slice(0, 6).map((p) => (
                    <li key={p.id}><Link to={`/hq/providers/${p.id}`} className="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-[13px] hover:bg-surface-2"><span className="truncate font-semibold text-ink">{p.name}</span><span className="shrink-0 text-muted">{p.used} / {p.seats}</span></Link></li>
                  ))}
                </ul>
              )}
            </Card>
          </section>
        </div>
      )}
    </div>
  );
}
