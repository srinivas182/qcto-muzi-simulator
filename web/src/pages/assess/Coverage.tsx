import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { CohortItem } from '@simuwork/core';
import { AlertTriangle } from 'lucide-react';
import { Badge, Button, Card, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Row = { value: string; judgements: number; moderated: number; rate: number; short: boolean };
type Cov = { module: string | null; modules: string[]; rate_target: number; judgements: number; moderated: number; rate: number; short: number; dimensions: Record<string, Row[]> };
const DIMS = ['centre', 'assessor', 'gender', 'equity', 'disability', 'result'] as const;

/**
 * U7-4a: is the sample good enough for the SETA? Per class (and per module, for interim moderation), every stratum's
 * share moderated; strata short of the rate are flagged, and Top up adds judgements from them.
 */
export default function Coverage() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const cohorts = useQuery({ queryKey: ['cohorts', false], queryFn: () => api<{ data: CohortItem[] }>('/cohorts') });
  const [cohort, setCohort] = useState('');
  const [module, setModule] = useState('');
  const id = cohort || cohorts.data?.data[0]?.id || '';
  const key = ['coverage', id, module];
  const q = useQuery({ queryKey: key, enabled: id !== '', queryFn: async () => (await api<{ data: Cov }>(`/cohorts/${id}/moderation/coverage${module ? `?module=${encodeURIComponent(module)}` : ''}`)).data });
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const top = useMutation({ mutationFn: () => api<{ data: Cov & { added: number } }>(`/cohorts/${id}/moderation/top-up`, { method: 'POST', body: { module: module || null } }),
    onSuccess: (r) => { toast(t('mcv.added', { n: r.data.added })); qc.setQueryData(key, r.data); void qc.invalidateQueries({ queryKey: ['moderation'] }); }, onError: fail });
  const report = useMutation({ mutationFn: () => api<{ data: { number: string; missing: string[] } }>(`/cohorts/${id}/moderation/report-document`, { method: 'POST', body: { module: module || null } }),
    onSuccess: (r) => toast(r.data.missing.length ? t('mcv.reportMissing', { n: r.data.number, list: r.data.missing.join(', ') }) : t('mcv.reportMade', { n: r.data.number })), onError: fail });
  const c = q.data;
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2">
        <select aria-label={t('mcv.class')} className={`${inputClass} w-64`} value={id} onChange={(e) => { setCohort(e.target.value); setModule(''); }}>
          {(cohorts.data?.data ?? []).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
        </select>
        <select aria-label={t('mcv.module')} className={`${inputClass} w-48`} value={module} onChange={(e) => setModule(e.target.value)}>
          <option value="">{t('mcv.wholeClass')}</option>{(c?.modules ?? []).map((m) => <option key={m} value={m}>{m}</option>)}
        </select>
      </div>
      {!c ? <Skeleton className="h-48" /> : (
        <Card className="p-4" aria-label={t('mcv.title')}>
          <p className="text-[15px] font-bold text-ink">{t('mcv.summary', { m: c.moderated, n: c.judgements, rate: c.rate, target: c.rate_target })}</p>
          {c.short > 0 ? <p className="mt-1 flex items-center gap-1.5 text-[13px] text-[#8A5A00]"><AlertTriangle className="size-4" />{t('mcv.short', { n: c.short })}</p> : <p className="mt-1 text-[13px] text-[#0B7A5C]">{t('mcv.ok')}</p>}
          <div className="mt-3 grid gap-3 sm:grid-cols-2">
            {DIMS.map((d) => (
              <div key={d}>
                <p className="text-[13px] font-semibold text-ink">{t(`mcv.dim.${d}`)}</p>
                <ul className="text-[13px]">{(c.dimensions[d] ?? []).map((r) => (
                  <li key={r.value} className="flex items-center justify-between gap-2 py-0.5"><span>{r.value}</span>
                    <Badge tone={r.short ? 'warning' : 'success'}>{t('mcv.cell', { m: r.moderated, n: r.judgements })}</Badge></li>
                ))}</ul>
              </div>
            ))}
          </div>
          <div className="mt-3 flex flex-wrap gap-2">
            <Button disabled={c.short === 0 || top.isPending} onClick={() => top.mutate()}>{t(module ? 'mcv.topUpModule' : 'mcv.topUp')}</Button>
            <Button variant="secondary" loading={report.isPending} onClick={() => report.mutate()}>{t('mcv.report')}</Button>
          </div>
          <p className="mt-2 text-[12px] text-muted">{t('mcv.popia')}</p>
        </Card>
      )}
    </div>
  );
}
