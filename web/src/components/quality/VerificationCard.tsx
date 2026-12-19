import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, ClipboardCheck, Download, MinusCircle, XCircle } from 'lucide-react';
import { Button, Card, inputClass, useToast } from '../ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core';

type Item = { key: string; kind: 'auto' | 'tick'; done: boolean; na?: boolean; note?: string | null; by?: string | null; at?: string | null; missing?: string[];
  detail?: { have?: number; of?: number; need?: number; sessions?: number; open?: number; number?: string | null; expires?: string | null } };
export type Verification = { percent: number; ready: number; total: number; learners: number; sections: { key: string; items: Item[] }[] };

/**
 * SF-4d: is the class ready for the SETA's moderation and verification visit? The checks the platform can work out
 * are shown with what is still missing (learner by learner); the rest staff tick with a note. Prints for the visit.
 */
export function VerificationCard({ cohortId, manage }: { cohortId: string; manage: boolean }) {
  const { t, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const toast = useToast();
  const key = ['verification', cohortId];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Verification }>(`/cohorts/${cohortId}/verification`)).data });
  const v = q.data;
  if (!v) return null;
  return (
    <Card className="p-5" role="region" aria-label={t('vr.title')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 text-[15px] font-bold text-ink"><ClipboardCheck className="size-4 text-brand" aria-hidden />{t('vr.title')}</h2>
          <p className="mt-1 text-[13px] text-muted">{t('vr.lead')}</p>
        </div>
        <Button size="sm" variant="secondary" icon={<Download className="size-4" />} onClick={() => void downloadFile(`/cohorts/${cohortId}/verification.pdf`, 'verification-readiness.pdf').catch(() => toast(t('common.error'), 'error'))}>{t('vr.print')}</Button>
      </div>
      <div className="mt-3 flex items-center gap-3">
        <div className="h-2 flex-1 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={v.percent} aria-valuemin={0} aria-valuemax={100} aria-label={t('vr.title')}>
          <div className="h-full rounded-full bg-brand" style={{ width: `${v.percent}%` }} />
        </div>
        <span className="text-[13px] font-semibold text-ink">{t('vr.ready', { ready: v.ready, total: v.total })}</span>
      </div>
      <div className="mt-4 space-y-4">
        {v.sections.map((s) => (
          <section key={s.key} aria-label={t(`vr.s.${s.key}` as MessageKey)}>
            <h3 className="text-[13px] font-bold uppercase tracking-normal text-muted">{t(`vr.s.${s.key}` as MessageKey)}</h3>
            <ul className="mt-1 divide-y divide-line">
              {s.items.map((i) => <Row key={i.key} item={i} cohortId={cohortId} manage={manage} queryKey={key} />)}
            </ul>
          </section>
        ))}
      </div>
    </Card>
  );
}

function Row({ item, cohortId, manage, queryKey }: { item: Item; cohortId: string; manage: boolean; queryKey: string[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [note, setNote] = useState(item.note ?? '');
  const save = useMutation({
    mutationFn: async (done: boolean) => (await api<{ data: Verification }>(`/cohorts/${cohortId}/verification/${item.key}`, { method: 'PUT', body: { done, note: note || null } })).data,
    onSuccess: (d) => qc.setQueryData(queryKey, d),
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const label = t(`vr.i.${item.key}` as MessageKey);
  const d = item.detail ?? {};
  const detail = item.kind === 'tick' ? (item.by ? t('vr.tickedBy', { name: item.by }) : '')
    : d.need !== undefined ? t('vr.d.sample', { have: d.have ?? 0, need: d.need })
    : d.of !== undefined ? t('vr.d.learners', { have: d.have ?? 0, of: d.of })
    : d.sessions !== undefined ? t('vr.d.sessions', { n: d.sessions })
    : d.open !== undefined ? t('vr.d.open', { n: d.open })
    : 'number' in d ? (d.number ?? t('vr.d.noAccreditation')) : '';
  return (
    <li className="py-2.5 text-[14px]">
      <div className="flex items-start gap-2.5">
        {item.na ? <MinusCircle className="mt-0.5 size-4 shrink-0 text-muted" aria-label={t('vr.na')} />
          : item.done ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#1F7A4D]" aria-label={t('vr.ok')} />
          : <XCircle className="mt-0.5 size-4 shrink-0 text-[#B42318]" aria-label={t('vr.todo')} />}
        <div className="min-w-0 flex-1">
          <p className="text-ink">{label}</p>
          {detail && <p className="text-[12px] text-muted">{detail}</p>}
          {!item.done && (item.missing?.length ?? 0) > 0 && <p className="text-[12px] text-[#8A5A00]">{t('vr.stillToDo', { names: item.missing!.join(', ') })}</p>}
          {item.kind === 'tick' && manage && (
            <div className="mt-1.5 flex flex-wrap items-center gap-2">
              <input className={`${inputClass} h-8 max-w-sm flex-1 text-[13px]`} placeholder={t('vr.notePh')} aria-label={t('vr.note', { label })} value={note} onChange={(e) => setNote(e.target.value)} />
              <label className="inline-flex items-center gap-1.5 text-[13px] text-ink"><input type="checkbox" checked={item.done} disabled={save.isPending} onChange={(e) => save.mutate(e.target.checked)} aria-label={t('vr.tick', { label })} />{t('vr.done')}</label>
            </div>
          )}
          {item.kind === 'tick' && !manage && item.note && <p className="text-[12px] text-muted">{item.note}</p>}
        </div>
      </div>
    </li>
  );
}
