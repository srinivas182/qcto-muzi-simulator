import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarClock, CircleCheck, CircleDashed, FileArchive } from 'lucide-react';
import { intlLocale, type MessageKey } from '@simuwork/core';
import { Button, Card, Field, useToast } from '../ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Item = { key: string; ready: boolean; why: string | null; detail: Record<string, unknown> };
export type MictPackState = { items: Item[]; ready: number; total: number; requested_on: string | null; due_on: string | null; days_left: number | null };

/**
 * SF-4a-5: MICT SETA's exit verification pack. The ten documents MICT's email asks for, in its order, each ready or
 * with what to do; the deadline (10 working days from the day the email arrived); one ZIP to upload to MICT's link.
 */
export function MictPackCard({ cohortId }: { cohortId: string }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['mict-pack', cohortId];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: MictPackState }>(`/cohorts/${cohortId}/mict/pack`)).data });
  const [date, setDate] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: async (requested_on: string | null) => (await api<{ data: MictPackState }>(`/cohorts/${cohortId}/mict/pack`, { method: 'PUT', body: { requested_on } })).data,
    onSuccess: (d) => { qc.setQueryData(key, d); setDate(null); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const [zipping, setZipping] = useState(false);
  const s = q.data;
  if (!s) return null;
  const fmt = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString(intlLocale(locale), { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  const zip = () => {
    setZipping(true);
    void downloadFile(`/cohorts/${cohortId}/mict/pack.zip`, 'mict-exit-verification-pack.zip').catch(() => toast(t('common.error'), 'error')).finally(() => setZipping(false));
  };
  const late = s.days_left !== null && s.days_left < 0;
  return (
    <Card className="p-5" role="region" aria-label={t('mpk.title')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 text-[15px] font-bold text-ink"><FileArchive className="size-4 text-brand" aria-hidden />{t('mpk.title')}</h2>
          <p className="mt-1 text-[13px] text-muted">{t('mpk.lead')}</p>
        </div>
        <Button size="sm" loading={zipping} onClick={zip}>{t('mpk.zip')}</Button>
      </div>
      <p className="mt-3 text-[13px] font-semibold text-ink" role="status">{t('mpk.ready', { n: s.ready, total: s.total })}</p>
      <div className="mt-3 flex flex-wrap items-end gap-2">
        <div className="w-48"><Field label={t('mpk.requested')} type="date" value={date ?? s.requested_on ?? ''} onChange={(e) => setDate(e.target.value)} /></div>
        <Button size="sm" variant="secondary" loading={save.isPending} disabled={date === null} onClick={() => save.mutate(date === '' ? null : date)}>{t('mpk.save')}</Button>
        {s.due_on && (
          <p className={`flex items-center gap-2 pb-2 text-[13px] font-semibold ${late ? 'text-[#B42318]' : 'text-ink'}`}>
            <CalendarClock className="size-4" aria-hidden />
            {late ? t('mpk.overdue', { date: fmt(s.due_on), n: Math.abs(s.days_left ?? 0) }) : t('mpk.due', { date: fmt(s.due_on), n: s.days_left ?? 0 })}
          </p>
        )}
      </div>
      <ol className="mt-4 space-y-2">
        {s.items.map((it, i) => (
          <li key={it.key} className="flex items-start gap-3 text-[13px]">
            <span className="w-5 shrink-0 text-right font-semibold text-muted">{i + 1}</span>
            {it.ready ? <CircleCheck className="mt-0.5 size-4 shrink-0 text-[#0E7C66]" aria-label={t('mpk.isReady')} /> : <CircleDashed className="mt-0.5 size-4 shrink-0 text-[#8A5A00]" aria-label={t('mpk.notReady')} />}
            <span>
              <span className="font-semibold text-ink">{t(`mpk.i.${it.key}` as MessageKey)}</span>
              {!it.ready && it.why && <span className="block text-muted">{t(`mpk.w.${it.why}` as MessageKey)}</span>}
            </span>
          </li>
        ))}
      </ol>
      <p className="mt-3 text-[12px] text-muted">{t('mpk.popia')}</p>
    </Card>
  );
}
