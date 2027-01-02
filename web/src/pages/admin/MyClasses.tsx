import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CalendarCheck, Clock, LayoutGrid, Radio, Users } from 'lucide-react';
import type { MyClass } from '@simuwork/core';
import { Card, EmptyState, LoadFailed, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

/** J3b "My classes": a trainer's classes at a glance, with where learners are on the path and who has gone quiet. */
export default function MyClasses() {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['teach-classes'], queryFn: async () => (await api<{ data: { own: boolean; classes: MyClass[] } }>('/teach/classes')).data });
  // The year too when it is not this year ("Ends 29 Dec" read as today for a class ending in 2027).
  const date = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', ...(new Date(d).getFullYear() !== new Date().getFullYear() ? { year: 'numeric' } : {}) });
  const d = q.data;
  return (
    <div className="sw-in">
      <h1 className="text-[28px] font-bold tracking-tight text-ink">{t('mc.title')}</h1>
      <p className="mt-1 text-[14px] text-muted">{d && !d.own && d.classes.length > 0 ? t('mc.allLead') : t('mc.lead')}</p>
      {q.isError ? <Card className="mt-6 p-0"><LoadFailed error={q.error} onRetry={() => void q.refetch()} /></Card> : !d ? <Skeleton className="mt-6 h-64 rounded-2xl" /> : d.classes.length === 0 ? (
        <Card className="mt-6"><EmptyState icon={<Users className="size-6" />} title={t('mc.none')} /></Card>
      ) : (
        <div className="mt-6 grid gap-4 lg:grid-cols-2">
          {d.classes.map((c) => {
            const units = c.units.filter((u) => u.here + u.done > 0);
            const max = Math.max(1, ...units.map((u) => u.here + u.done));
            return (
              <Card key={c.id} className="flex flex-col p-5">
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="text-[12px] font-semibold text-muted">{c.programme} · {c.centre}</p>
                    <Link to={`/admin/cohorts/${c.id}`} className="text-[18px] font-bold text-ink hover:text-brand">{c.name}</Link>
                    <p className="text-[13px] text-muted">{t('mc.learners', { n: c.learners })}{c.ends_on ? ` · ${t('mc.ends', { date: date(c.ends_on) })}` : ''}</p>
                  </div>
                  <div className="text-right">
                    <p className="text-[22px] font-bold text-ink">{c.progress}%</p>
                    <p className="text-[11px] text-muted">{t('mc.progress')}</p>
                  </div>
                </div>
                {c.quiet > 0 && <p className="mt-3 flex items-center gap-1.5 text-[13px] font-semibold text-[#B25E00]"><Clock className="size-4" />{t('mc.quiet', { n: c.quiet })}</p>}
                {units.length > 0 && (
                  <ul className="mt-3 grid gap-1.5" aria-label={t('cpth.title')}>
                    {units.map((u) => (
                      <li key={u.number} className="grid grid-cols-[1fr_auto] items-center gap-x-3 text-[13px]">
                        <span className="truncate text-ink">{u.number === 0 ? t('cpth.more') : `${u.number}. ${u.title ?? ''}`}</span>
                        <span className="tabular-nums text-muted">{u.done} ✓ · {u.here}{u.quiet > 0 ? ` (${u.quiet} ${t('cpth.quiet').toLowerCase()})` : ''}</span>
                        <span className="col-span-2 flex h-1.5 overflow-hidden rounded-full bg-surface-2" aria-hidden="true">
                          <span className="bg-[#1E7A46]" style={{ width: `${(u.done / max) * 100}%` }} />
                          <span className="ml-[2px] bg-brand" style={{ width: `${(u.here / max) * 100}%` }} />
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
                <div className="mt-auto flex flex-wrap gap-2 pt-4">
                  <Link to={`/admin/cohorts/${c.id}`} className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-3 text-[13px] font-semibold text-white hover:brightness-110"><Users className="size-4" />{t('mc.open')}</Link>
                  <Link to={`/admin/cohorts/${c.id}/class`} className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand"><Radio className="size-4" />{t('mc.classMode')}</Link>
                  <Link to={`/admin/cohorts/${c.id}/progress`} className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand"><LayoutGrid className="size-4" />{t('mc.grid')}</Link>
                  <Link to="/teach/attendance" className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand"><CalendarCheck className="size-4" />{t('mc.attendance')}</Link>
                </div>
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}
