import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Gift, TriangleAlert } from 'lucide-react';
import type { ProviderForHq } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * 21 Dec 2026 (Srini: "academy signed up for a free trial, they didn't get programme access"): HQ sees the
 * academy's seats per programme. An academy with none (for example one HQ added by hand) can't make a class or
 * show a programme on its website, so HQ can start its free trial here: up to the trial's number of ready programmes.
 */
export function AcademySeats({ p, manage, queryKey }: { p: ProviderForHq; manage: boolean; queryKey: readonly unknown[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const seats = p.seats ?? [];
  const offer = useQuery({ queryKey: ['signup-offer'], enabled: manage && seats.length === 0, queryFn: () => api<{ data: { programmes: { code: string; title: string }[]; trial_programmes: number; trial_days: number } }>('/signup/offer') });
  const [picked, setPicked] = useState<string[]>([]);
  const [count, setCount] = useState('20');
  const start = useMutation({
    mutationFn: () => api<{ data: ProviderForHq }>(`/platform/providers/${p.id}/trial`, { method: 'POST', body: { programmes: picked, seats: Number(count) } }),
    onSuccess: (r) => { qc.setQueryData(queryKey, r.data); toast(t('acs.started')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const o = offer.data?.data;
  return (
    <Card className="mb-5 p-5" role="region" aria-label={t('acs.title')}>
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="flex-1 text-[15px] font-bold text-ink">{t('acs.title')}</h2>
        {p.on_trial && <Badge tone="brand">{t('acs.trialUntil', { date: p.renews_on ?? '' })}</Badge>}
      </div>
      {seats.length > 0 ? (
        <ul className="mt-2 divide-y divide-line text-[14px]">
          {seats.map((s, i) => (
            <li key={i} className="flex flex-wrap gap-2 py-2"><span className="flex-1 font-semibold text-ink">{s.programme}</span><span className="text-muted">{s.centre ?? ''}</span>
              <span className="text-ink">{t('acs.seats', { n: s.seats })}</span><Badge tone={s.status === 'active' ? 'success' : 'warning'}>{s.status}</Badge>{s.ends_on && <span className="text-muted">{t('acs.until', { date: s.ends_on })}</span>}</li>
          ))}
        </ul>
      ) : (
        <div className="mt-2 space-y-3">
          <p className="flex items-start gap-2 rounded-xl bg-[#FFF4E5] px-3 py-2 text-[14px] text-[#7A4B00]"><TriangleAlert className="mt-0.5 size-4 shrink-0" />{t('acs.none')}</p>
          {manage && o && (
            <>
              <p className="text-[13px] text-muted">{t('acs.pick', { n: o.trial_programmes, days: o.trial_days })}</p>
              <div className="flex flex-wrap gap-2">
                {o.programmes.map((g) => {
                  const on = picked.includes(g.code);
                  return (
                    <button key={g.code} type="button" aria-pressed={on} disabled={!on && picked.length >= o.trial_programmes}
                      onClick={() => setPicked((x) => (on ? x.filter((c) => c !== g.code) : [...x, g.code]))}
                      className={cx('rounded-full border px-3 py-1.5 text-[13px] font-semibold disabled:opacity-40', on ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink hover:bg-surface-2')}>{g.title}</button>
                  );
                })}
              </div>
              <div className="flex flex-wrap items-end gap-2">
                <label className="text-[13px] font-semibold text-ink">{t('acs.seatsEach')}
                  <input inputMode="numeric" className={cx(inputClass, 'mt-1')} style={{ width: '6rem' }} value={count} onChange={(e) => setCount(e.target.value.replace(/\D/g, '').slice(0, 3))} /></label>
                <Button icon={<Gift className="size-4" />} disabled={picked.length === 0 || !Number(count)} loading={start.isPending} onClick={() => start.mutate()}>{t('acs.start')}</Button>
              </div>
            </>
          )}
        </div>
      )}
    </Card>
  );
}
