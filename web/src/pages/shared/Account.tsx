import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router';
import { Fingerprint, KeyRound, Laptop, Mail, QrCode, Smartphone } from 'lucide-react';
import type { AttendancePhone } from '@simuwork/core';
import { intlLocale } from '@simuwork/core';
import { can, useSession } from '../../lib/session';
import { createPasskey, passkeysSupported } from '../../lib/passkey';
import { Badge, Button, Card, Field, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { TestCodeHint } from '../../components/auth/TestCodeHint';

type Methods = { email: string | null; phone: string | null; has_password: boolean };

/**
 * OB-5c (20 Dec 2026): everyone's sign-in settings. A learner who signs in with a phone code can add an email
 * (confirmed with a code) and choose a password, so they can sign in without waiting for an SMS and reset by email.
 */
export default function Account() {
  const { t } = useI18n();
  const { data: session } = useSession();
  const q = useQuery({ queryKey: ['sign-in-methods'], queryFn: async () => (await api<{ data: Methods }>('/auth/sign-in-methods')).data });
  const m = q.data;
  return (
    <div className="sw-in mx-auto max-w-2xl">
      <PageHeader title={t('acct.title')} lead={t('acct.lead')} />
      {!m ? <Skeleton className="h-80" /> : (
        <div className="space-y-4">
          {m.phone && (
            <Card className="flex items-start gap-3 p-5">
              <Smartphone className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
              <div><p className="font-semibold text-ink">{t('acct.phone')}</p><p className="mt-0.5 font-mono text-[14px] text-ink">{m.phone}</p><p className="mt-1 text-[13px] text-muted">{t('acct.phoneHint')}</p></div>
            </Card>
          )}
          {session && can(session, 'learning.use') && <CheckInPhoneCard />}
          <EmailCard current={m.email} />
          <PasswordCard has={m.has_password} />
          {passkeysSupported() && <PasskeysCard />}
          <DevicesCard />
        </div>
      )}
    </div>
  );
}

/** OB-14 (Varad, 25 Dec 2026): where the learner's check-in phone stands: approved (and when), waiting, or not registered. */
function CheckInPhoneCard() {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['my-phone'], queryFn: () => api<{ data: { active: AttendancePhone | null; pending: AttendancePhone | null } }>('/learn/attendance/phone') });
  const d = q.data?.data;
  if (!d) return null;
  const day = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { dateStyle: 'medium' });
  const phone = d.active?.label ?? t('ph.thisPhoneName');
  return (
    <Card className="flex items-start gap-3 p-5" role="region" aria-label={t('ph.title')}>
      <QrCode className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
      <div className="min-w-0 flex-1">
        <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{t('ph.title')}
          {d.pending ? <Badge tone="warning">{t('ph.stWaiting')}</Badge> : d.active ? <Badge tone="success">{t('ph.stApproved')}</Badge> : <Badge>{t('ph.stNone')}</Badge>}
        </p>
        <p className="mt-1 text-[14px] text-ink">
          {d.pending ? t('ph.acctWaiting', { date: day(d.pending.at) }) : d.active ? t('ph.acctApproved', { phone, date: day(d.active.at) }) : t('ph.acctNone')}
        </p>
        <Link to="/learn/check-in" className="mt-2 inline-block text-[13px] font-semibold text-brand hover:underline">{t('ph.acctOpen')}</Link>
      </div>
    </Card>
  );
}

const err = (e: unknown, fallback: string) => (e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : fallback);

function EmailCard({ current }: { current: string | null }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [email, setEmail] = useState(current ?? '');
  const [code, setCode] = useState('');
  const [sent, setSent] = useState(false);
  const send = useMutation({ mutationFn: () => api('/auth/email/code', { method: 'POST', body: { email } }), onSuccess: () => setSent(true), onError: (e) => toast(err(e, t('common.error')), 'error') });
  const save = useMutation({
    mutationFn: () => api('/auth/email', { method: 'PUT', body: { email, code } }),
    onSuccess: () => { toast(t('acct.emailSaved')); setSent(false); setCode(''); void qc.invalidateQueries({ queryKey: ['sign-in-methods'] }); },
    onError: (e) => toast(err(e, t('common.error')), 'error'),
  });
  return (
    <Card className="flex items-start gap-3 p-5">
      <Mail className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
      <div className="min-w-0 flex-1 space-y-3">
        <div className="flex flex-wrap items-center gap-2"><p className="font-semibold text-ink">{t('acct.email')}</p>{!current && <Badge tone="warning">{t('acct.noEmail')}</Badge>}</div>
        <p className="text-[13px] text-muted">{t('acct.emailHint')}</p>
        <div className="flex flex-wrap items-end gap-2">
          <Field className="min-w-56 flex-1" label={t('acct.email')} type="email" autoComplete="email" value={email} onChange={(e) => { setEmail(e.target.value); setSent(false); }} />
          <Button variant="secondary" loading={send.isPending} disabled={!/^\S+@\S+\.\S+$/.test(email) || email.toLowerCase() === (current ?? '').toLowerCase()} onClick={() => send.mutate()}>{t('acct.sendCode')}</Button>
        </div>
        {sent && (
          <div className="space-y-2">
            <Field label={t('acct.code')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} />
            <TestCodeHint onUse={setCode} />
            <Button loading={save.isPending} disabled={code.length < 6} onClick={() => save.mutate()}>{t('acct.confirmEmail')}</Button>
          </div>
        )}
      </div>
    </Card>
  );
}

function PasswordCard({ has }: { has: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const save = useMutation({
    mutationFn: () => api('/auth/password', { method: 'PUT', body: { current_password: has ? current : null, password: next } }),
    onSuccess: () => { toast(t('acct.passwordSaved')); setCurrent(''); setNext(''); void qc.invalidateQueries({ queryKey: ['sign-in-methods'] }); },
    onError: (e) => toast(err(e, t('common.error')), 'error'),
  });
  return (
    <Card className="flex items-start gap-3 p-5">
      <KeyRound className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
      <div className="min-w-0 flex-1 space-y-3">
        <div className="flex flex-wrap items-center gap-2"><p className="font-semibold text-ink">{t('acct.password')}</p><Badge tone={has ? 'success' : 'neutral'}>{t(has ? 'acct.hasPassword' : 'acct.noPassword')}</Badge></div>
        {has && <Field label={t('acct.current')} type="password" autoComplete="current-password" value={current} onChange={(e) => setCurrent(e.target.value)} />}
        <Field label={t('acct.new')} hint={t('acct.newHint')} type="password" autoComplete="new-password" value={next} onChange={(e) => setNext(e.target.value)} />
        <Button loading={save.isPending} disabled={next.length < 10 || (has && current === '')} onClick={() => save.mutate()}>{t('acct.savePassword')}</Button>
      </div>
    </Card>
  );
}

type Device = { id: number | string; device: string; last_used_at: string | null; created_at: string | null; current: boolean };

/** SEC-1a: where this account is signed in, with "sign out" per device and "sign out everywhere else". */
function DevicesCard() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['auth-sessions'], queryFn: async () => (await api<{ data: Device[] }>('/auth/sessions')).data });
  const done = () => void qc.invalidateQueries({ queryKey: ['auth-sessions'] });
  const one = useMutation({ mutationFn: (id: Device['id']) => api(`/auth/sessions/${id}`, { method: 'DELETE' }), onSuccess: () => { toast(t('acct.deviceOut')); done(); }, onError: (e) => toast(err(e, t('common.error')), 'error') });
  const others = useMutation({
    mutationFn: () => api<{ data: { signed_out: number } }>('/auth/sessions/sign-out-others', { method: 'POST' }),
    onSuccess: (r) => { toast(t('acct.othersOut', { n: r.data.signed_out })); done(); },
    onError: (e) => toast(err(e, t('common.error')), 'error'),
  });
  const list = q.data ?? [];
  const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' }) : '');
  return (
    <Card className="flex items-start gap-3 p-5" data-devices>
      <Laptop className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
      <div className="min-w-0 flex-1 space-y-3">
        <p className="font-semibold text-ink">{t('acct.devices')}</p>
        <p className="text-[13px] text-muted">{t('acct.devicesHint')}</p>
        {q.isPending ? <Skeleton className="h-16" /> : (
          <ul className="divide-y divide-line rounded-xl border border-line">
            {list.map((d) => (
              <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                <div className="min-w-0">
                  <p className="truncate text-[14px] font-medium text-ink">{d.device}{d.current && <Badge tone="success" className="ml-2">{t('acct.thisDevice')}</Badge>}</p>
                  <p className="text-[12px] text-muted">{t('acct.lastUsed', { when: when(d.last_used_at ?? d.created_at) })}</p>
                </div>
                {!d.current && <Button size="sm" variant="secondary" loading={one.isPending && one.variables === d.id} onClick={() => one.mutate(d.id)}>{t('acct.signOutDevice')}</Button>}
              </li>
            ))}
          </ul>
        )}
        {list.some((d) => !d.current) && (
          <>
            <Button variant="danger" loading={others.isPending} onClick={() => others.mutate()}>{t('acct.signOutOthers')}</Button>
            <p className="text-[12.5px] text-muted">{t('acct.devicesTrustNote')}</p>
          </>
        )}
      </div>
    </Card>
  );
}

type PasskeyRow = { id: string; name: string; created_at: string | null; last_used_at: string | null };

/** SEC-1c: passkeys for this address (face, fingerprint or screen lock instead of a password and code). */
function PasskeysCard() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [name, setName] = useState('');
  const q = useQuery({ queryKey: ['passkeys'], queryFn: async () => (await api<{ data: PasskeyRow[] }>('/auth/passkeys')).data });
  const done = () => void qc.invalidateQueries({ queryKey: ['passkeys'] });
  const add = useMutation({
    mutationFn: async () => {
      const options = (await api<{ data: Parameters<typeof createPasskey>[0] }>('/auth/passkeys/options', { method: 'POST' })).data;
      let made: Awaited<ReturnType<typeof createPasskey>>;
      try {
        made = await createPasskey(options);
      } catch {
        throw new ApiError(0, t('acct.passkeyCancelled'));
      }
      return api('/auth/passkeys', { method: 'POST', body: { ...made, name: name.trim() || t('acct.passkeyDefault') } });
    },
    onSuccess: () => { toast(t('acct.passkeyAdded')); setName(''); done(); },
    onError: (e) => toast(err(e, t('common.error')), 'error'),
  });
  const remove = useMutation({ mutationFn: (id: string) => api(`/auth/passkeys/${id}`, { method: 'DELETE' }), onSuccess: () => { toast(t('acct.passkeyRemoved')); done(); } });
  const when = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(locale, { dateStyle: 'medium' }) : '');
  return (
    <Card className="flex items-start gap-3 p-5" data-passkeys>
      <Fingerprint className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
      <div className="min-w-0 flex-1 space-y-3">
        <div className="flex flex-wrap items-center gap-2"><p className="font-semibold text-ink">{t('acct.passkeys')}</p><Badge tone="success">{t('acct.passkeyEasiest')}</Badge></div>
        <p className="text-[13px] text-muted">{t('acct.passkeysHint')}</p>
        {(q.data ?? []).length > 0 && (
          <ul className="divide-y divide-line rounded-xl border border-line">
            {(q.data ?? []).map((p) => (
              <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                <div className="min-w-0">
                  <p className="truncate text-[14px] font-medium text-ink">{p.name}</p>
                  <p className="text-[12px] text-muted">{t('acct.passkeyAddedOn', { when: when(p.created_at) })}</p>
                </div>
                <Button size="sm" variant="secondary" loading={remove.isPending && remove.variables === p.id} onClick={() => remove.mutate(p.id)}>{t('acct.passkeyRemove')}</Button>
              </li>
            ))}
          </ul>
        )}
        <div className="flex flex-wrap items-end gap-2">
          <Field className="min-w-48 flex-1" label={t('acct.passkeyName')} placeholder={t('acct.passkeyDefault')} value={name} onChange={(e) => setName(e.target.value)} maxLength={100} />
          <Button loading={add.isPending} icon={<Fingerprint className="size-4" />} onClick={() => add.mutate()}>{t('acct.passkeyAdd')}</Button>
        </div>
      </div>
    </Card>
  );
}
