import { useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CircleCheck, FileUp, Download, ShieldCheck } from 'lucide-react';
import { intlLocale, type MessageKey } from '@simuwork/core';
import { Badge, Button, Card, Field, PageHeader, Skeleton, inputClass, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Reg = { registration_number: string | null; scope: string | null; expires_on: string | null; sla_signed_on: string | null; letter: boolean; sla: boolean;
  state: 'ok' | 'expiring' | 'expired' | 'missing' | 'no_expiry'; days_left: number | null; problems: string[] };
type Person = { user_id: string; name: string; email: string; roles: Partial<Record<'assessor' | 'moderator', Reg>> };
export type VerificationDocs = {
  accreditation: { state: 'ok' | 'expiring' | 'expired' | 'missing'; days_left: number | null; number: string | null; expires_at: string | null; scope: string | null; letter: boolean };
  people: Person[]; problems: number;
};

const KEY = ['verification-documents'] as const;

/**
 * SF-4a-1: what a SETA verifier asks about the academy and its people, kept in one place: the accreditation letter, and
 * each assessor's and moderator's MICT registration (number, scope, expiry), registration letter and signed SLA.
 * The numbers fill MICT's NLRD sheet; expiry is flagged 60 days ahead.
 */
export default function VerificationDocuments() {
  const { t, locale } = useI18n();
  const formatDate = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: VerificationDocs }>('/verification/documents')).data });
  const d = q.data;
  return (
    <div className="sw-in">
      <PageHeader title={t('vdoc.title')} lead={t('vdoc.lead')} />
      {!d ? <Skeleton className="h-48 rounded-2xl" /> : (
        <div className="space-y-4">
          <p role="status" className={`flex items-center gap-2 text-[14px] font-semibold ${d.problems === 0 ? 'text-[#0E7C66]' : 'text-[#8A5A00]'}`}>
            {d.problems === 0 ? <CircleCheck className="size-4" aria-hidden /> : <AlertTriangle className="size-4" aria-hidden />}
            {d.problems === 0 ? t('vdoc.allReady') : t('vdoc.attention', { n: d.problems })}
          </p>
          <AccreditationCard a={d.accreditation} formatDate={formatDate} />
          {d.people.length === 0 ? <Card className="p-5 text-[14px] text-muted">{t('vdoc.none')}</Card>
            : d.people.map((p) => (
              <Card key={p.user_id} className="p-5" role="region" aria-label={p.name}>
                <h2 className="text-[16px] font-bold text-ink">{p.name}</h2>
                <p className="text-[13px] text-muted">{p.email}</p>
                <div className="mt-3 grid gap-4 lg:grid-cols-2">
                  {(['assessor', 'moderator'] as const).map((role) => {
                    const reg = p.roles[role];
                    return reg ? <RegistrationForm key={role} userId={p.user_id} name={p.name} role={role} reg={reg} /> : null;
                  })}
                </div>
              </Card>
            ))}
          <p className="flex items-center gap-2 text-[12px] text-muted"><ShieldCheck className="size-4" aria-hidden />{t('vdoc.popia')}</p>
        </div>
      )}
    </div>
  );
}

function StateBadge({ state, days }: { state: string; days: number | null }) {
  const { t } = useI18n();
  const tone = state === 'ok' ? 'success' : state === 'expired' || state === 'missing' ? 'danger' : 'warning';
  return <Badge tone={tone}>{t(`vdoc.state.${state}` as MessageKey, { n: Math.abs(days ?? 0) })}</Badge>;
}

function AccreditationCard({ a, formatDate }: { a: VerificationDocs['accreditation']; formatDate: (d: string) => string }) {
  const { t } = useI18n();
  const [scope, setScope] = useState(a.scope ?? '');
  const { save, upload } = useDocMutations('/verification/accreditation');
  return (
    <Card className="p-5" role="region" aria-label={t('vdoc.accreditation')}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-[16px] font-bold text-ink">{t('vdoc.accreditation')}</h2>
        <StateBadge state={a.state} days={a.days_left} />
      </div>
      <p className="mt-1 text-[13px] text-muted">{a.number && a.expires_at ? t('vdoc.accNumber', { number: a.number, date: formatDate(a.expires_at) }) : t('vdoc.accMissing')}</p>
      <label className="mt-3 block text-[13px] font-semibold text-ink" htmlFor="acc-scope">{t('vdoc.scope')}</label>
      <textarea id="acc-scope" rows={2} className={`${inputClass} mt-1 h-auto py-2`} value={scope} onChange={(e) => setScope(e.target.value)} maxLength={2000} />
      <div className="mt-2 flex flex-wrap items-center gap-2">
        <Button size="sm" loading={save.isPending} onClick={() => save.mutate({ method: 'PATCH', body: { scope: scope || null } })}>{t('vdoc.save')}</Button>
      </div>
      <FileSlot label={t('vdoc.letter')} on={a.letter} uploading={upload.isPending} onUpload={(f) => upload.mutate({ path: '/letter', file: f })}
        onDownload={() => void downloadFile('/verification/accreditation/letter', 'accreditation-letter')} />
    </Card>
  );
}

function RegistrationForm({ userId, name, role, reg }: { userId: string; name: string; role: 'assessor' | 'moderator'; reg: Reg }) {
  const { t } = useI18n();
  const base = `/verification/registrations/${userId}/${role}`;
  const [form, setForm] = useState({ registration_number: reg.registration_number ?? '', expires_on: reg.expires_on ?? '', scope: reg.scope ?? '', sla_signed_on: reg.sla_signed_on ?? '' });
  const { save, upload } = useDocMutations(base);
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [k]: e.target.value });
  const roleName = t(`vdoc.role.${role}`);
  return (
    <section className="rounded-xl border border-line p-4" aria-label={`${roleName}: ${name}`}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-[14px] font-bold text-ink">{roleName}</h3>
        <StateBadge state={reg.state} days={reg.days_left} />
      </div>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        <Field label={t('vdoc.number')} value={form.registration_number} onChange={set('registration_number')} maxLength={40} />
        <Field label={t('vdoc.expires')} type="date" value={form.expires_on} onChange={set('expires_on')} />
        <Field label={t('vdoc.scope')} value={form.scope} onChange={set('scope')} maxLength={2000} className="sm:col-span-2" />
        <Field label={t('vdoc.slaSigned')} type="date" value={form.sla_signed_on} onChange={set('sla_signed_on')} />
      </div>
      <Button className="mt-3" size="sm" loading={save.isPending}
        onClick={() => save.mutate({ method: 'PUT', body: Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === '' ? null : v])) })}>{t('vdoc.save')}</Button>
      {reg.problems.filter((p) => p.startsWith('no_')).length > 0 && (
        <ul className="mt-2 space-y-1">{reg.problems.filter((p) => p.startsWith('no_') && p !== 'no_expiry').map((p) => (
          <li key={p} className="flex items-center gap-2 text-[12px] text-[#8A5A00]"><AlertTriangle className="size-3.5" aria-hidden />{t(`vdoc.p.${p}` as MessageKey)}</li>))}</ul>
      )}
      <FileSlot label={t('vdoc.registrationLetter')} on={reg.letter} uploading={upload.isPending && upload.variables?.path === '/letter'}
        onUpload={(f) => upload.mutate({ path: '/letter', file: f })} onDownload={() => void downloadFile(`${base}/letter`, `${role}-registration-letter`)} />
      <FileSlot label={t('vdoc.sla')} on={reg.sla} uploading={upload.isPending && upload.variables?.path === '/sla'}
        onUpload={(f) => upload.mutate({ path: '/sla', file: f })} onDownload={() => void downloadFile(`${base}/sla`, `${role}-sla`)} />
    </section>
  );
}

function FileSlot({ label, on, uploading, onUpload, onDownload }: { label: string; on: boolean; uploading: boolean; onUpload: (f: File) => void; onDownload: () => void }) {
  const { t } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  return (
    <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3">
      <span className="min-w-36 text-[13px] font-semibold text-ink">{label}</span>
      <span className={`text-[12px] ${on ? 'text-[#0E7C66]' : 'text-muted'}`}>{on ? t('vdoc.uploaded') : t('vdoc.notUploaded')}</span>
      <input ref={input} type="file" accept="application/pdf,image/png,image/jpeg" className="sr-only" aria-label={`${label}: ${t('vdoc.upload')}`}
        onChange={(e) => { const f = e.target.files?.[0]; if (f) onUpload(f); e.target.value = ''; }} />
      <Button size="sm" variant="secondary" icon={<FileUp className="size-4" />} loading={uploading} onClick={() => input.current?.click()}>{on ? t('vdoc.replace') : t('vdoc.upload')}</Button>
      {on && <Button size="sm" variant="ghost" icon={<Download className="size-4" />} onClick={onDownload}>{t('vdoc.view')}</Button>}
    </div>
  );
}

function useDocMutations(base: string) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const done = (msg: MessageKey) => (data: VerificationDocs) => { qc.setQueryData(KEY, data); toast(t(msg), 'success'); };
  const fail = (e: unknown) => toast(e instanceof ApiError && e.status === 422 && (e.errors.file ?? []).includes('file_type') ? t('vdoc.fileType') : t('common.error'), 'error');
  const save = useMutation({
    mutationFn: async ({ method, body }: { method: 'PUT' | 'PATCH'; body: Record<string, unknown> }) => (await api<{ data: VerificationDocs }>(base, { method, body })).data,
    onSuccess: done('vdoc.saved'), onError: fail,
  });
  const upload = useMutation({
    mutationFn: async ({ path, file }: { path: string; file: File }) => {
      const body = new FormData();
      body.append('file', file);
      return (await api<{ data: VerificationDocs }>(`${base}${path}`, { method: 'POST', body })).data;
    },
    onSuccess: done('vdoc.uploaded'), onError: fail,
  });
  return { save, upload };
}
