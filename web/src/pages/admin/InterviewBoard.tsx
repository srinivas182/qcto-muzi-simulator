import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Trash2 } from 'lucide-react';
import { Badge, Button, Card, Field, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Slot = { id: string; starts_at: string; minutes: number; place: string; capacity: number; booked: number; company_id: string | null };
type Row = { id: string; name: string; status: 'invited' | 'booked' | 'done'; outcome: string | null; company: string | null; slot: { starts_at: string; place: string } | null; screening: { score: number; of: number } | null; opened: boolean };
type Board = { interviews: Row[]; slots: Slot[] };
const OUTCOMES = ['appointed', 'reserve', 'declined', 'no_show'] as const;

/**
 * U7-3b: interview times and interviews, for the provider (base `/projects/{id}`) or a company contact
 * (base `/company/projects/{id}`). Outcomes in one tap.
 */
export default function InterviewBoard({ projectId, company }: { projectId: string; company: boolean }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const base = company ? `/company/projects/${projectId}` : `/projects/${projectId}`;
  const key = ['interviews', base];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Board }>(`${base}/interviews`)).data });
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const call = useMutation({ mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'DELETE'; body?: Record<string, unknown> }) => api(path, { method, body }),
    onSuccess: () => { toast(t('ivs.saved')); void qc.invalidateQueries({ queryKey: key }); }, onError: fail });
  const [slot, setSlot] = useState({ starts_at: '', place: '', capacity: '1', minutes: '30' });
  const when = (iso: string) => new Date(iso).toLocaleString(intlLocale(locale), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const add = (e: FormEvent) => {
    e.preventDefault();
    const body = { starts_at: slot.starts_at, place: slot.place, capacity: Number(slot.capacity), minutes: Number(slot.minutes), ...(company ? {} : { project_id: projectId }) };
    call.mutate({ path: company ? `${base}/slots` : '/interview-slots', method: 'POST', body });
  };
  const b = q.data;
  return (
    <Card className="p-4" aria-label={t('ivs.title')}>
      <h2 className="text-[15px] font-bold text-ink">{t('ivs.title')}</h2>
      <p className="text-[13px] text-muted">{t('ivs.hint')}</p>
      <ul className="mt-3 divide-y divide-line text-[13px]">
        {(b?.interviews ?? []).map((i) => (
          <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-2" aria-label={i.name}>
            <span>
              <span className="font-semibold text-ink">{i.name}</span>
              {i.company && !company && <span className="text-muted"> · {i.company}</span>}
              <span className="block text-muted">{i.slot ? `${when(i.slot.starts_at)} · ${i.slot.place}` : t(i.opened ? 'ivs.openedNoTime' : 'ivs.notOpened')}{i.screening ? ` · ${t('ivs.screening', { score: i.screening.score, of: i.screening.of })}` : ''}</span>
            </span>
            {i.outcome ? <Badge tone={i.outcome === 'appointed' ? 'success' : i.outcome === 'reserve' ? 'warning' : 'neutral'}>{t(`ivs.o.${i.outcome}` as 'ivs.o.appointed')}</Badge> : (
              <span className="flex flex-wrap gap-1">{OUTCOMES.map((o) => <Button key={o} size="sm" variant={o === 'appointed' ? 'primary' : 'ghost'} onClick={() => call.mutate({ path: company ? `${base}/interviews/${i.id}/outcome` : `/interviews/${i.id}/outcome`, method: 'POST', body: { outcome: o } })}>{t(`ivs.o.${o}`)}</Button>)}</span>
            )}
          </li>
        ))}
        {b && b.interviews.length === 0 && <li className="py-2 text-muted">{t('ivs.none')}</li>}
      </ul>
      <h3 className="mt-4 text-[14px] font-bold text-ink">{t('ivs.times')}</h3>
      <ul className="mt-1 text-[13px]">
        {(b?.slots ?? []).map((s) => (
          <li key={s.id} className="flex items-center justify-between gap-2 py-1">
            <span>{when(s.starts_at)} · {s.place} · {t('ivs.booked', { n: s.booked, of: s.capacity })}</span>
            <Button size="sm" variant="ghost" aria-label={t('ivs.remove')} icon={<Trash2 className="size-4" />} onClick={() => call.mutate({ path: company ? `${base}/slots/${s.id}` : `/interview-slots/${s.id}`, method: 'DELETE' })} />
          </li>
        ))}
      </ul>
      <form className="mt-2 grid gap-2 sm:grid-cols-4" onSubmit={add} aria-label={t('ivs.addTime')}>
        <Field label={t('ivs.when')} type="datetime-local" value={slot.starts_at} onChange={(e) => setSlot({ ...slot, starts_at: e.target.value })} required />
        <Field label={t('ivs.place')} value={slot.place} onChange={(e) => setSlot({ ...slot, place: e.target.value })} required />
        <Field label={t('ivs.capacity')} type="number" min={1} value={slot.capacity} onChange={(e) => setSlot({ ...slot, capacity: e.target.value })} />
        <div className="flex items-end"><Button type="submit">{t('ivs.addTime')}</Button></div>
      </form>
    </Card>
  );
}
