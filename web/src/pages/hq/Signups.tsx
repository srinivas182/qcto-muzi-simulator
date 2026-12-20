import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, Send } from 'lucide-react';
import { formatZar } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Button, Card, cx, Drawer, EmptyState, Field, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Status = 'invited' | 'pending' | 'approved' | 'rejected';
export type SignupRow = {
  id: string; source: 'hq_link' | 'public'; status: Status; email: string; name: string | null; on_account: boolean; trial?: boolean; reason: string | null;
  academy: { name?: string; slug?: string; registration_number?: string; accreditation_number?: string; phone?: string };
  centres: { ref: string; name: string; town?: string | null }[];
  quote: { lines: { description: string; amount_cents: number }[]; total_cents: number; renews_on: string } | null;
  tenant: { slug: string; name: string } | null; submitted_at: string | null; created_at: string | null;
};

const KEY = ['hq-signups'] as const;
const TONE = { invited: 'neutral', pending: 'warning', approved: 'success', rejected: 'danger' } as const;
const FILTERS: Status[] = ['approved', 'pending', 'invited', 'rejected'];

/** CP-3: HQ sends set-up links and approves or turns down public sign-ups. */
export default function Signups() {
  const { t } = useI18n();
  const [picked, setFilter] = useState<Status | null>(null);
  const [open, setOpen] = useState<SignupRow | 'invite' | null>(null);
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: SignupRow[]; public_signup: boolean }>('/platform/signups')) });
  // Waiting ones first when there are any; otherwise the academies created (public sign-ups are created at once).
  const filter: Status = picked ?? ((q.data?.data ?? []).some((r) => r.status === 'pending') ? 'pending' : 'approved');
  const rows = (q.data?.data ?? []).filter((r) => r.status === filter);
  const count = (s: Status) => (q.data?.data ?? []).filter((r) => r.status === s).length;

  return (
    <div className="sw-in">
      <PageHeader title={t('su.title')} lead={t(q.data?.public_signup ? 'su.leadOpen' : 'su.leadClosed')} actions={<Button icon={<Send className="size-4" />} onClick={() => setOpen('invite')}>{t('su.invite')}</Button>} />
      <div role="tablist" className="mb-5 inline-flex flex-wrap rounded-xl bg-surface-2 p-1">
        {FILTERS.map((f) => (
          <button key={f} role="tab" aria-selected={filter === f} onClick={() => setFilter(f)} className={cx('h-9 rounded-lg px-4 text-[13px] font-semibold transition', filter === f ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>
            {t(`su.status.${f}` as MessageKey)} <span className="tabular-nums opacity-60">{count(f)}</span>
          </button>
        ))}
      </div>
      {q.isPending ? <Skeleton className="h-40 rounded-2xl" /> : rows.length === 0 ? <EmptyState icon={<Send className="size-6" />} title={t('su.empty')} /> : (
        <Card className="divide-y divide-line">
          {rows.map((r) => (
            <button key={r.id} type="button" onClick={() => setOpen(r)} className="flex w-full flex-wrap items-center justify-between gap-3 px-5 py-4 text-left hover:bg-surface-2">
              <span>
                <span className="block text-[15px] font-semibold text-ink">{r.academy.name ?? r.email}</span>
                <span className="block text-[13px] text-muted">{[r.name, r.email, t(r.source === 'public' ? 'su.public' : 'su.link'), r.trial ? t('su.trial') : null].filter(Boolean).join(' · ')}</span>
              </span>
              <span className="flex items-center gap-3">
                {r.quote && <span className="text-[14px] font-semibold tabular-nums text-ink">{formatZar(r.quote.total_cents)}</span>}
                <Badge tone={TONE[r.status]}>{t(`su.status.${r.status}` as MessageKey)}</Badge>
              </span>
            </button>
          ))}
        </Card>
      )}
      <DemoRequests />
      <InviteDrawer open={open === 'invite'} onClose={() => setOpen(null)} />
      {open !== null && open !== 'invite' && <Detail row={open} onClose={() => setOpen(null)} />}
    </div>
  );
}

type Demo = { id: string; name: string; email: string; phone: string | null; academy: string; learners: number | null; message: string | null; status: 'new' | 'contacted' | 'closed'; created_at: string };

/** OB-1: demo requests from the platform's landing page ("Book a demo"). */
function DemoRequests() {
  const { t } = useI18n();
  const qc = useQueryClient();
  const onError = useErr();
  const q = useQuery({ queryKey: ['demo-requests'], queryFn: async () => (await api<{ data: Demo[] }>('/platform/demo-requests')).data });
  const set = useMutation({
    mutationFn: ({ id, status }: { id: string; status: Demo['status'] }) => api(`/platform/demo-requests/${id}`, { method: 'PATCH', body: { status } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['demo-requests'] }), onError,
  });
  const rows = q.data ?? [];
  return (
    <section className="mt-8" aria-label={t('su.demos')}>
      <h2 className="mb-3 text-[16px] font-bold text-ink">{t('su.demos')} <span className="text-muted tabular-nums">{rows.filter((r) => r.status === 'new').length}</span></h2>
      {rows.length === 0 ? <p className="text-[14px] text-muted">{t('su.noDemos')}</p> : (
        <Card className="divide-y divide-line">
          {rows.map((r) => (
            <div key={r.id} className="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
              <span className="min-w-0">
                <span className="block text-[15px] font-semibold text-ink">{r.academy}</span>
                <span className="block text-[13px] text-muted">{[r.name, r.email, r.phone, r.learners ? t('su.learners', { n: r.learners }) : null, new Date(r.created_at).toLocaleDateString('en-ZA')].filter(Boolean).join(' · ')}</span>
                {r.message && <span className="mt-1 block text-[13px] text-ink">{r.message}</span>}
              </span>
              <select aria-label={t('su.demoStatus', { name: r.academy })} className="h-9 rounded-lg border border-line bg-surface px-2 text-[13px]" value={r.status} onChange={(e) => set.mutate({ id: r.id, status: e.target.value as Demo['status'] })}>
                {(['new', 'contacted', 'closed'] as const).map((s) => <option key={s} value={s}>{t(`su.demo.${s}` as MessageKey)}</option>)}
              </select>
            </div>
          ))}
        </Card>
      )}
    </section>
  );
}

function useErr() {
  const { t } = useI18n();
  const toast = useToast();
  return (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
}

function InviteDrawer({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const err = useErr();
  const [f, setF] = useState({ email: '', name: '', academy: '', on_account: false });
  const [url, setUrl] = useState<string | null>(null);
  const send = useMutation({
    mutationFn: async () => (await api<{ url: string }>('/platform/signups', { method: 'POST', body: { ...f, name: f.name || null, academy: f.academy || null } })).url,
    onSuccess: (u) => { setUrl(u); void qc.invalidateQueries({ queryKey: KEY }); toast(t('su.sent', { email: f.email })); },
    onError: err,
  });
  const close = () => { setUrl(null); setF({ email: '', name: '', academy: '', on_account: false }); onClose(); };
  return (
    <Drawer open={open} onClose={close} title={t('su.invite')} subtitle={t('su.inviteHint')}
      footer={url ? <Button onClick={close}>{t('su.done')}</Button> : <Button loading={send.isPending} disabled={!/\S+@\S+\.\S+/.test(f.email)} onClick={() => send.mutate()}>{t('su.send')}</Button>}>
      {url ? (
        <div className="space-y-3">
          <p className="text-[14px] text-ink">{t('su.linkReady')}</p>
          <div className="flex gap-2"><input readOnly aria-label={t('su.link')} value={url} className="h-10 flex-1 rounded-lg border border-line bg-surface-2 px-3 text-[13px]" />
            <Button variant="ghost" icon={<Copy className="size-4" />} onClick={() => void navigator.clipboard?.writeText(url).then(() => toast(t('su.copied')))}>{t('su.copy')}</Button></div>
        </div>
      ) : (
        <div className="space-y-3">
          <Field label={t('su.email')} type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} />
          <Field label={t('su.name')} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
          <Field label={t('su.academy')} value={f.academy} onChange={(e) => setF({ ...f, academy: e.target.value })} />
          <label className="flex items-start gap-2 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 size-4" checked={f.on_account} onChange={(e) => setF({ ...f, on_account: e.target.checked })} />{t('su.onAccount')}</label>
        </div>
      )}
    </Drawer>
  );
}

function Detail({ row, onClose }: { row: SignupRow; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const err = useErr();
  const [onAccount, setOnAccount] = useState(row.on_account);
  const [reason, setReason] = useState('');
  const done = (msg: MessageKey) => () => { void qc.invalidateQueries({ queryKey: KEY }); toast(t(msg)); onClose(); };
  const approve = useMutation({ mutationFn: () => api(`/platform/signups/${row.id}/approve`, { method: 'POST', body: { on_account: onAccount } }), onSuccess: done('su.approved'), onError: err });
  const reject = useMutation({ mutationFn: () => api(`/platform/signups/${row.id}/reject`, { method: 'POST', body: { reason } }), onSuccess: done('su.rejected'), onError: err });
  const a = row.academy;
  return (
    <Drawer open onClose={onClose} title={a.name ?? row.email} subtitle={t(`su.status.${row.status}` as MessageKey)} width="max-w-xl"
      footer={row.status === 'pending' ? (
        <div className="flex w-full flex-wrap items-center justify-end gap-2">
          <Button variant="ghost" loading={reject.isPending} disabled={reason.trim().length < 5} onClick={() => reject.mutate()}>{t('su.reject')}</Button>
          <Button loading={approve.isPending} onClick={() => approve.mutate()}>{t('su.approve')}</Button>
        </div>
      ) : undefined}>
      <dl className="grid grid-cols-[9rem_1fr] gap-x-3 gap-y-1.5 text-[13px]">
        <dt className="text-muted">{t('su.admin')}</dt><dd className="text-ink">{[row.name, row.email, a.phone].filter(Boolean).join(' · ')}</dd>
        {a.slug && <><dt className="text-muted">{t('su.address')}</dt><dd className="text-ink">{row.tenant?.slug ?? a.slug}</dd></>}
        {a.registration_number && <><dt className="text-muted">{t('su.registration')}</dt><dd className="text-ink">{a.registration_number}</dd></>}
        {a.accreditation_number && <><dt className="text-muted">{t('su.accreditation')}</dt><dd className="text-ink">{a.accreditation_number}</dd></>}
        {row.centres.length > 0 && <><dt className="text-muted">{t('su.centres')}</dt><dd className="text-ink">{row.centres.map((c) => (c.town ? `${c.name} (${c.town})` : c.name)).join(', ')}</dd></>}
        {row.reason && <><dt className="text-muted">{t('su.reason')}</dt><dd className="text-ink">{row.reason}</dd></>}
      </dl>
      {row.quote && (
        <table className="mt-5 w-full text-[13px]"><tbody>
          {row.quote.lines.map((l, i) => <tr key={i} className="border-b border-line"><td className="py-1.5 pr-3">{l.description}</td><td className="py-1.5 text-right tabular-nums">{formatZar(l.amount_cents)}</td></tr>)}
          <tr><td className="pt-2 font-bold">{t('su.totalVat')}</td><td className="pt-2 text-right font-bold tabular-nums">{formatZar(row.quote.total_cents)}</td></tr>
        </tbody></table>
      )}
      {row.status === 'pending' && (
        <div className="mt-5 space-y-3">
          <label className="flex items-start gap-2 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 size-4" checked={onAccount} onChange={(e) => setOnAccount(e.target.checked)} />{t('su.onAccount')}</label>
          <Field label={t('su.reasonLabel')} hint={t('su.reasonHint')} value={reason} onChange={(e) => setReason(e.target.value)} />
        </div>
      )}
    </Drawer>
  );
}
