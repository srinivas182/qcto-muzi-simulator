import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { FileDown, Target } from 'lucide-react';
import type { HqReport, HqSimulators } from '@simuwork/core';
import { Badge, Card, cx, Skeleton } from '../../components/ui';
import { API_BASE, api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

/** HQ: providers (counts only) and content analytics with the hardest step per simulator (Sprint 9.3). */
export default function HqReports() {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['hq-report'], queryFn: () => api<{ data: HqReport }>('/platform/reports') });
  const [code, setCode] = useState<string | null>(null);
  const sims = useQuery({ queryKey: ['hq-report-sims', code], enabled: !!code, queryFn: () => api<{ data: HqSimulators }>(`/platform/reports/programmes/${code}`) });
  const r = q.data?.data;
  if (!r) return <Skeleton className="h-96 rounded-2xl" />;
  const pct = (v: number | null) => (v === null ? '–' : `${v}%`);
  const csv = (table: string) => <a href={`${API_BASE}/platform/reports.csv?table=${table}`} className="inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline"><FileDown className="size-3.5" />CSV</a>;
  return (
    <div className="sw-in space-y-6">
      <div><h1 className="text-[26px] font-bold tracking-tight text-ink">{t('hr.title')}</h1><p className="text-[14px] text-muted">{t('hr.lead')}</p></div>
      <Card className="overflow-x-auto p-0">
        <div className="flex items-center justify-between px-5 pt-4"><h2 className="text-[16px] font-bold text-ink">{t('hr.providers')}</h2>{csv('providers')}</div>
        <table className="mt-2 w-full text-[14px]">
          <thead><tr className="border-b border-line text-left text-[12px] text-muted"><th className="px-5 py-2">{t('hr.provider')}</th><th className="px-3">{t('hr.seats')}</th><th className="px-3">{t('hr.activeWeek')}</th><th className="px-3">{t('hr.last')}</th><th /></tr></thead>
          <tbody>
            {r.providers.map((p) => (
              <tr key={p.id} className="border-b border-line last:border-0">
                <td className="px-5 py-2.5 font-semibold text-ink">{p.name}</td>
                <td className="px-3 tabular-nums">{p.used} / {p.seats}</td>
                <td className="px-3 tabular-nums">{p.active_week}</td>
                <td className="px-3 text-muted">{p.last_activity ? new Date(p.last_activity).toLocaleDateString(intlLocale(locale)) : '–'}</td>
                <td className="px-3">{p.quiet && <Badge tone="warning">{t('hr.quiet')}</Badge>}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
      <Card className="p-5">
        <div className="flex items-center justify-between"><h2 className="text-[16px] font-bold text-ink">{t('hr.content')}</h2>{csv('programmes')}</div>
        <p className="text-[13px] text-muted">{t('hr.contentLead')}</p>
        <div className="mt-3 flex flex-wrap gap-2" role="tablist">
          {r.programmes.map((p) => (
            <button key={p.code} role="tab" aria-selected={code === p.code} onClick={() => setCode(p.code)} className={cx('rounded-xl border px-3 py-2 text-left text-[13px]', code === p.code ? 'border-brand bg-brand-soft' : 'border-line hover:bg-surface-2')}>
              <span className="block font-semibold text-ink">{p.title}</span><span className="text-muted">{t('hr.progLine', { runs: p.runs, rate: pct(p.pass_rate), sims: p.simulators })}</span>
            </button>
          ))}
        </div>
        {code && (!sims.data ? <Skeleton className="mt-4 h-40 rounded-xl" /> : (
          <ul className="mt-4 grid gap-3 md:grid-cols-2">
            {sims.data.data.simulators.map((s) => (
              <li key={s.id} className="rounded-xl border border-line p-4">
                <p className="font-semibold text-ink">{s.code} · {s.title}</p>
                <p className="text-[13px] text-muted">{t('hr.simLine', { runs: s.runs, rate: pct(s.pass_rate), avg: pct(s.average), providers: s.providers })}</p>
                {s.hardest ? (
                  <div className="mt-2 rounded-lg bg-[#FDECEC] p-2.5 text-[13px] text-[#7F1D1D]">
                    <p className="flex items-center gap-1 font-semibold"><Target className="size-3.5" />{s.hardest.prompt}</p>
                    <p>{t('cr.wrongRate', { rate: s.hardest.rate, wrong: s.hardest.wrong, reached: s.hardest.reached })}</p>
                    {s.hardest.common_wrong && <p>{t('cr.commonWrong', { answer: s.hardest.common_wrong })}</p>}
                  </div>
                ) : <p className="mt-2 text-[12px] text-muted">{t('hr.noHardest')}</p>}
              </li>
            ))}
          </ul>
        ))}
      </Card>
    </div>
  );
}
