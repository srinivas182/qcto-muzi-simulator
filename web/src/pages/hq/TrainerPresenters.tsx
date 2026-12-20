import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2, FileText } from 'lucide-react';
import { Badge, Button, Card, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { PresenterPicker } from './PresenterPicker';
import { intlLocale } from '@simuwork/core';

type Service = 'heygen' | 'synthesia';
type Row = {
  id: string; academy: string; name: string; role_title: string | null; status: 'pending' | 'active' | 'withdrawn' | 'expired';
  consent_name: string; consent_signed_on: string; consent_expires_on: string | null; service: Service | null; look_set: boolean;
  withdrawn_reason: string | null; copy_deleted_at: string | null;
};
type Data = { presenters: Row[]; services: Record<Service, boolean> };
const NAME: Record<Service, string> = { heygen: 'HeyGen', synthesia: 'Synthesia' };
const TONE = { active: 'success', pending: 'warning', withdrawn: 'neutral', expired: 'neutral' } as const;
const field = 'w-full rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink focus:border-brand focus:outline-none';

/**
 * HQ → Trainer presenters (A4): every academy's trainer presenters. HQ reads each trainer's signed consent, has the
 * trainer record their copy in HQ's service account, enters its look, and confirms deletion after a withdrawal.
 */
export default function TrainerPresenters() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['trainer-presenters'], queryFn: async () => (await api<{ data: Data }>('/platform/trainer-presenters')).data });
  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader title={t('tph.title')} lead={t('tph.lead')} />
      {!q.data ? <Skeleton className="h-80 rounded-2xl" /> : q.data.presenters.length === 0 ? <Card className="p-6 text-[14px] text-muted">{t('tph.none')}</Card> : (
        <div className="grid gap-4">{q.data.presenters.map((p) => <TrainerRow key={p.id} row={p} services={q.data.services} />)}</div>
      )}
    </div>
  );
}

function TrainerRow({ row, services }: { row: Row; services: Record<Service, boolean> }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [service, setService] = useState<Service>(row.service ?? (services.heygen ? 'heygen' : 'synthesia'));
  const [look, setLook] = useState('');
  const [picking, setPicking] = useState(false);
  const done = (r: { data: Data }) => qc.setQueryData(['trainer-presenters'], r.data);
  const onError = (e: unknown) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error');
  const activate = useMutation({
    mutationFn: (chosen?: string) => api<{ data: Data }>(`/platform/trainer-presenters/${row.id}`, { method: 'PUT', body: { service, look: (chosen ?? look).trim() } }),
    onSuccess: (r) => { done(r); setLook(''); setPicking(false); toast(t('tph.saved')); }, onError,
  });
  const deleted = useMutation({ mutationFn: () => api<{ data: Data }>(`/platform/trainer-presenters/${row.id}/copy-deleted`, { method: 'POST' }), onSuccess: done, onError });
  const date = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  const live = row.status === 'pending' || row.status === 'active';
  return (
    <Card className="p-5">
      <div className="flex flex-wrap items-center gap-2">
        <p className="font-semibold text-ink">{row.name}</p>
        {row.role_title && <span className="text-[13px] text-muted">{row.role_title}</span>}
        <span className="text-[13px] text-muted">· {row.academy}</span>
        <Badge tone={TONE[row.status]}>{t(`tpa.st.${row.status}`)}</Badge>
        {row.service && <Badge>{NAME[row.service]}</Badge>}
      </div>
      <div className="mt-1 flex flex-wrap items-center gap-x-4 text-[13px] text-muted">
        <button type="button" className="inline-flex items-center gap-1 font-semibold text-brand hover:underline" onClick={() => void downloadFile(`/platform/trainer-presenters/${row.id}/consent`, row.consent_name)}>
          <FileText className="size-3.5" />{t('tph.readConsent')}
        </button>
        <span>{date(row.consent_signed_on)}{row.consent_expires_on ? ` – ${t('tpa.until', { date: date(row.consent_expires_on) })}` : ''}</span>
        {row.withdrawn_reason && <span>{row.withdrawn_reason}</span>}
      </div>
      {live && (
        <div className="mt-3 flex flex-wrap items-end gap-2">
          <select aria-label="Service" value={service} onChange={(e) => setService(e.target.value as Service)} className="h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 text-[14px] text-ink focus:border-brand focus:outline-none">
            {(['heygen', 'synthesia'] as const).map((s) => <option key={s} value={s} disabled={!services[s]}>{NAME[s]}</option>)}
          </select>
          <label className="grid min-w-0 flex-1 gap-1 text-[13px] font-semibold text-ink">{t('tph.look')}
            <input className={`${field} font-mono`} value={look} onChange={(e) => setLook(e.target.value)} placeholder={row.look_set ? '••••' : 'avatar_id|voice_id'} autoComplete="off" />
          </label>
          {service === 'heygen' && <Button variant="secondary" onClick={() => setPicking(true)}>{t('set.av.choose')}</Button>}
          <Button onClick={() => activate.mutate(undefined)} loading={activate.isPending && !picking} disabled={!look.includes('|')}>{t('tph.activate')}</Button>
          <p className="basis-full text-[12px] text-muted">{t('tph.lookHint')}</p>
        </div>
      )}
      {!live && (row.copy_deleted_at ? (
        <p className="mt-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-[#0B7A5C]"><CheckCircle2 className="size-4" />{t('tph.copyDeleted')}</p>
      ) : (
        <div className="mt-3 flex flex-wrap items-center gap-3 rounded-xl bg-[#FFF4E5] px-3 py-2 text-[13px] text-ink">
          <AlertTriangle className="size-4 text-[#B25E00]" /><span className="flex-1">{t('tph.deleteCopy')}</span>
          <Button size="sm" variant="secondary" onClick={() => deleted.mutate()} loading={deleted.isPending}>{t('tph.confirmDeleted')}</Button>
        </div>
      ))}
      {picking && (
        <PresenterPicker name={row.name} gender="" open onClose={() => setPicking(false)} current={null}
          saving={activate.isPending} onUse={(chosen) => activate.mutate(chosen)} />
      )}
    </Card>
  );
}
