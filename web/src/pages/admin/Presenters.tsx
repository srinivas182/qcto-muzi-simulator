import { useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FileText, UserPlus } from 'lucide-react';
import { Badge, Button, Card, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Status = 'pending' | 'active' | 'withdrawn' | 'expired';
type Presenter = {
  id: string; name: string; role_title: string | null; status: Status; consent_name: string; consent_signed_on: string; consent_expires_on: string | null;
  withdrawn_reason: string | null; videos: { ready: number; making: number; failed: number }; programmes: string[];
};
type Prog = { id: string; code: string; title: string; presenter_id: string | null; intros: number; minutes: number };
type Data = { presenters: Presenter[]; programmes: Prog[] };

const TONE: Record<Status, 'success' | 'warning' | 'neutral'> = { active: 'success', pending: 'warning', withdrawn: 'neutral', expired: 'neutral' };
const field = 'w-full rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink focus:border-brand focus:outline-none';

/**
 * Academy → Trainer presenters (A4): the academy's own trainers present its lesson intros. Each trainer needs their
 * own signed consent (a video copy of a face and voice is biometric information under POPIA); HQ makes the copy;
 * withdrawing removes the trainer from every lesson at once.
 */
export default function Presenters() {
  const { t } = useI18n();
  const q = useQuery({
    queryKey: ['academy-presenters'],
    queryFn: async () => (await api<{ data: Data }>('/academy/presenters')).data,
    refetchInterval: (query) => (query.state.data?.presenters.some((p) => p.videos.making > 0) ? 20_000 : false),
  });
  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader title={t('tpa.title')} lead={t('tpa.lead')} />
      <p className="mb-5 rounded-xl bg-surface-2 px-4 py-3 text-[14px] text-ink">{t('tpa.how')}</p>
      {!q.data ? <Skeleton className="h-80 rounded-2xl" /> : (
        <>
          <AddTrainer />
          <Trainers list={q.data.presenters} />
          <Programmes data={q.data} />
        </>
      )}
    </div>
  );
}

function AddTrainer() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const file = useRef<HTMLInputElement>(null);
  const [f, setF] = useState({ name: '', role_title: '', consent_signed_on: '', consent_expires_on: '', confirm_signed: false, confirm_withdraw: false });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const add = useMutation({
    mutationFn: () => {
      const body = new FormData();
      body.append('name', f.name);
      if (f.role_title) body.append('role_title', f.role_title);
      body.append('consent_signed_on', f.consent_signed_on);
      if (f.consent_expires_on) body.append('consent_expires_on', f.consent_expires_on);
      if (f.confirm_signed) body.append('confirm_signed', '1');
      if (f.confirm_withdraw) body.append('confirm_withdraw', '1');
      const doc = file.current?.files?.[0];
      if (doc) body.append('consent', doc);
      return api('/academy/presenters', { method: 'POST', body });
    },
    onSuccess: () => {
      setF({ name: '', role_title: '', consent_signed_on: '', consent_expires_on: '', confirm_signed: false, confirm_withdraw: false });
      setErrors({});
      if (file.current) file.current.value = '';
      qc.invalidateQueries({ queryKey: ['academy-presenters'] });
      toast(t('tpa.added'));
    },
    onError: (e) => { if (e instanceof ApiError) { setErrors(e.errors); toast(e.message, 'error'); } else toast(t('common.error'), 'error'); },
  });
  const err = (k: string) => errors[k]?.[0] ? <span className="text-[12px] font-normal text-[#B42328]">{errors[k]?.[0]}</span> : null;
  return (
    <Card className="mb-5 p-5">
      <h2 className="mb-3 flex items-center gap-2 text-[16px] font-bold text-ink"><UserPlus className="size-5 text-brand" />{t('tpa.add')}</h2>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('tpa.name')}<input className={field} maxLength={120} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />{err('name')}</label>
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('tpa.role')}<input className={field} maxLength={120} value={f.role_title} onChange={(e) => setF({ ...f, role_title: e.target.value })} /></label>
        <label className="grid gap-1 text-[13px] font-semibold text-ink sm:col-span-2">{t('tpa.consent')}<input ref={file} type="file" accept="application/pdf,image/jpeg,image/png" className="text-[14px] text-ink" />{err('consent')}</label>
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('tpa.signed')}<input type="date" className={field} value={f.consent_signed_on} onChange={(e) => setF({ ...f, consent_signed_on: e.target.value })} />{err('consent_signed_on')}</label>
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('tpa.expires')}<input type="date" className={field} value={f.consent_expires_on} onChange={(e) => setF({ ...f, consent_expires_on: e.target.value })} />{err('consent_expires_on')}</label>
      </div>
      <div className="mt-3 grid gap-2">
        {(['confirm_signed', 'confirm_withdraw'] as const).map((k) => (
          <label key={k} className="flex gap-2.5 text-[14px] text-ink">
            <input type="checkbox" checked={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.checked })} className="mt-0.5 size-4 shrink-0 accent-[var(--color-brand)]" />
            <span>{t(k === 'confirm_signed' ? 'tpa.confirmSigned' : 'tpa.confirmWithdraw')} {err(k)}</span>
          </label>
        ))}
      </div>
      <Button className="mt-4" onClick={() => add.mutate()} loading={add.isPending} disabled={!f.name.trim() || !f.consent_signed_on || !f.confirm_signed || !f.confirm_withdraw}>{t('tpa.save')}</Button>
    </Card>
  );
}

function Trainers({ list }: { list: Presenter[] }) {
  const { t, locale } = useI18n();
  const date = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  return (
    <Card className="mb-5 p-5">
      <h2 className="mb-3 text-[16px] font-bold text-ink">{t('tpa.title')}</h2>
      {list.length === 0 ? <p className="text-[14px] text-muted">{t('tpa.none')}</p> : (
        <ul className="divide-y divide-line">
          {list.map((p) => (
            <li key={p.id} className="py-3">
              <div className="flex flex-wrap items-center gap-2">
                <p className="font-semibold text-ink">{p.name}</p>
                {p.role_title && <span className="text-[13px] text-muted">{p.role_title}</span>}
                <Badge tone={TONE[p.status]}>{t(`tpa.st.${p.status}`)}</Badge>
              </div>
              <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-muted">
                <button type="button" className="inline-flex items-center gap-1 font-semibold text-brand hover:underline" onClick={() => void downloadFile(`/academy/presenters/${p.id}/consent`, p.consent_name)}>
                  <FileText className="size-3.5" />{t('tpa.consentDoc')}
                </button>
                <span>{date(p.consent_signed_on)}{p.consent_expires_on ? ` – ${t('tpa.until', { date: date(p.consent_expires_on) })}` : ''}</span>
                {p.status === 'active' && <span>{t('tpa.videos', { ready: p.videos.ready, making: p.videos.making })}</span>}
                {p.withdrawn_reason && <span>{p.withdrawn_reason}</span>}
              </div>
              {(p.status === 'active' || p.status === 'pending') && <Withdraw presenter={p} />}
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function Withdraw({ presenter }: { presenter: Presenter }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState('');
  const go = useMutation({
    mutationFn: () => api(`/academy/presenters/${presenter.id}/withdraw`, { method: 'POST', body: { reason } }),
    onSuccess: () => { setOpen(false); qc.invalidateQueries({ queryKey: ['academy-presenters'] }); toast(t('tpa.withdrawn')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  if (!open) return <Button size="sm" variant="ghost" className="mt-1 -ml-2" onClick={() => setOpen(true)}>{t('tpa.withdraw')}</Button>;
  return (
    <div className="mt-2 rounded-xl border border-line p-3">
      <p className="mb-2 text-[13px] text-ink">{t('tpa.withdrawConfirm')}</p>
      <div className="flex flex-wrap gap-2">
        <input className={`${field} min-w-0 flex-1`} placeholder={t('tpa.reason')} aria-label={t('tpa.reason')} maxLength={200} value={reason} onChange={(e) => setReason(e.target.value)} />
        <Button size="sm" variant="danger" onClick={() => go.mutate()} loading={go.isPending} disabled={!reason.trim()}>{t('tpa.withdraw')}</Button>
        <Button size="sm" variant="ghost" onClick={() => setOpen(false)}>{t('common.cancel')}</Button>
      </div>
    </div>
  );
}

function Programmes({ data }: { data: Data }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const ready = data.presenters.filter((p) => p.status === 'active');
  const assign = useMutation({
    mutationFn: ({ code, presenter_id }: { code: string; presenter_id: string | null }) => api<{ data: Data & { started: number } }>(`/academy/presenter-programmes/${code}`, { method: 'PUT', body: { presenter_id } }),
    onSuccess: (r) => { qc.setQueryData<Data>(['academy-presenters'], { presenters: r.data.presenters, programmes: r.data.programmes }); if (r.data.started > 0) toast(t('tpa.started', { n: r.data.started })); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  return (
    <Card className="p-5">
      <h2 className="text-[16px] font-bold text-ink">{t('tpa.programmes')}</h2>
      <p className="mb-3 text-[14px] text-muted">{t('tpa.programmesLead')}</p>
      {data.programmes.length === 0 ? <p className="text-[14px] text-muted">{t('tpa.noProgrammes')}</p> : (
        <ul className="divide-y divide-line">
          {data.programmes.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center gap-3 py-3">
              <div className="min-w-0 flex-1"><p className="font-semibold text-ink">{p.title}</p><p className="text-[13px] text-muted">{t('tpa.intros', { n: p.intros, min: p.minutes })}</p></div>
              <select aria-label={p.title} value={p.presenter_id ?? ''} disabled={assign.isPending || p.intros === 0}
                onChange={(e) => assign.mutate({ code: p.code, presenter_id: e.target.value || null })}
                className="h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 text-[14px] text-ink focus:border-brand focus:outline-none">
                <option value="">{t('tpa.stock')}</option>
                {ready.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
              </select>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}
