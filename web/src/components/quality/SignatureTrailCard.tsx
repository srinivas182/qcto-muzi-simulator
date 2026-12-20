import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Bell, CheckCircle2, Clock, Download, MinusCircle, PenLine } from 'lucide-react';
import { Button, Card, useToast } from '../ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core';
import { intlLocale } from '@simuwork/core';

type State = 'signed' | 'waiting' | 'outdated' | 'not_started' | 'na';
type Item = { key: string; state: State; who?: string; name?: string | null; at?: string; via?: string | null; days?: number; signed_days?: number | null;
  can_remind: boolean; staff_task?: boolean; reminded_at: string | null; reminders: number };
type Row = { enrolment_id: string; learner: string; items: Item[]; missing: number };
export type SignatureTrail = { learners: Row[]; totals: Record<State, number>; channel?: string };

const itemKey = (k: string) => `sgt.i.${k.replace(':', '_')}` as MessageKey;

/**
 * SF-4e-1: every signature each learner's file needs: who signed, when and how, and who still owes one.
 * Staff remind the person who owes it (once a day); the platform also reminds weekly by itself. Prints for the visit file.
 */
export function SignatureTrailCard({ cohortId, manage }: { cohortId: string; manage: boolean }) {
  const { t, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const toast = useToast();
  const [all, setAll] = useState(false);
  const key = ['signatures', cohortId];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: SignatureTrail }>(`/cohorts/${cohortId}/signatures`)).data });
  const s = q.data;
  if (!s) return null;
  const owed = s.totals.waiting + s.totals.outdated;
  const rows = all ? s.learners : s.learners.filter((r) => r.missing > 0);
  return (
    <Card className="p-5" role="region" aria-label={t('sgt.title')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 text-[15px] font-bold text-ink"><PenLine className="size-4 text-brand" aria-hidden />{t('sgt.title')}</h2>
          <p className="mt-1 text-[13px] text-muted">{t('sgt.lead')}</p>
        </div>
        <Button size="sm" variant="secondary" icon={<Download className="size-4" />} onClick={() => void downloadFile(`/cohorts/${cohortId}/signatures.pdf`, 'signature-trail.pdf').catch(() => toast(t('common.error'), 'error'))}>{t('sgt.print')}</Button>
      </div>
      <p className="mt-3 text-[13px] font-semibold text-ink">{t('sgt.summary', { signed: s.totals.signed, owed })}</p>
      <label className="mt-2 inline-flex items-center gap-1.5 text-[13px] text-ink"><input type="checkbox" checked={all} onChange={(e) => setAll(e.target.checked)} />{t('sgt.showAll')}</label>
      {rows.length === 0 ? <p className="mt-3 text-[13px] text-muted">{t('sgt.allSigned')}</p> : (
        <ul className="mt-3 space-y-3">
          {rows.map((r) => (
            <li key={r.enrolment_id} className="rounded-lg border border-line p-3" aria-label={r.learner}>
              <div className="flex items-center justify-between gap-2">
                <p className="text-[14px] font-semibold text-ink">{r.learner}</p>
                <span className="text-[12px] text-muted">{r.missing > 0 ? t('sgt.owes', { n: r.missing }) : t('sgt.complete')}</span>
              </div>
              <ul className="mt-1 divide-y divide-line">
                {r.items.filter((i) => all || i.state !== 'na').map((i) => <ItemRow key={i.key} item={i} enrolmentId={r.enrolment_id} cohortId={cohortId} manage={manage} queryKey={key} />)}
              </ul>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function ItemRow({ item, enrolmentId, cohortId, manage, queryKey }: { item: Item; enrolmentId: string; cohortId: string; manage: boolean; queryKey: string[] }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const remind = useMutation({
    mutationFn: async () => (await api<{ data: SignatureTrail }>(`/cohorts/${cohortId}/signatures/remind`, { method: 'POST', body: { enrolment_id: enrolmentId, item: item.key } })).data,
    onSuccess: (d) => { qc.setQueryData(queryKey, d); toast(t('sgt.sent')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  const label = t(itemKey(item.key));
  const icon = item.state === 'signed' ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#1F7A4D]" aria-hidden />
    : item.state === 'outdated' ? <AlertTriangle className="mt-0.5 size-4 shrink-0 text-[#8A5A00]" aria-hidden />
    : item.state === 'waiting' ? <Clock className="mt-0.5 size-4 shrink-0 text-[#B42318]" aria-hidden />
    : <MinusCircle className="mt-0.5 size-4 shrink-0 text-muted" aria-hidden />;
  const how = item.via ? t(`sgt.via.${item.via}` as MessageKey) : '';
  const detail = item.state === 'signed' || item.state === 'outdated'
    ? [item.name, item.at ? date(item.at) : null, how].filter(Boolean).join(' · ')
    : item.state === 'waiting' && item.who ? t('sgt.waitingFor', { name: item.who }) : '';
  return (
    <li className="flex items-start gap-2.5 py-2 text-[14px]">
      {icon}
      <div className="min-w-0 flex-1">
        <p className="text-ink">{label} <span className="text-[12px] text-muted">· {t(`sgt.s.${item.state}` as MessageKey)}</span></p>
        {detail && <p className="text-[12px] text-muted">{detail}</p>}
        {item.state === 'outdated' && <p className="text-[12px] text-[#8A5A00]">{t('sgt.covers', { signed: item.signed_days ?? 0, days: item.days ?? 0 })}</p>}
        {item.staff_task && item.state !== 'signed' && item.state !== 'na' && <p className="text-[12px] text-muted">{t('sgt.staffTask')}</p>}
        {item.reminded_at && <p className="text-[12px] text-muted">{t('sgt.reminded', { date: date(item.reminded_at), n: item.reminders })}</p>}
      </div>
      {manage && item.can_remind && (
        <Button size="sm" variant="secondary" icon={<Bell className="size-4" />} disabled={remind.isPending} onClick={() => remind.mutate()} aria-label={t('sgt.remindLabel', { label })}>{t('sgt.remind')}</Button>
      )}
    </li>
  );
}
