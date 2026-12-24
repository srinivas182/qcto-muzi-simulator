import { useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import type { Session } from '@simuwork/core';
import { Button, Field } from '../../components/ui';
import { TestCodeHint } from '../../components/auth/TestCodeHint';
import { api, ApiError } from '../../lib/api';
import { areaPrefix } from '../../lib/area';
import { deviceId } from '../../lib/device';
import { useI18n } from '../../lib/i18n';
import { homePath, useRefreshSession } from '../../lib/session';
import { AuthLayout } from './AuthLayout';

type Invite = { name: string; staff?: boolean; provider: string | null; method: 'phone' | 'email'; sent_to: string; expires_at: string };
const PURPOSES = ['terms', 'popia_processing'] as const;

/**
 * Accept an invitation (the link in the invite email or text, /join/<token>). Invited by phone: a one-time code to
 * that phone. Invited by email: choose a password. Both agree to the terms and the POPIA notice, then land signed in.
 */
export default function Join() {
  const { t } = useI18n();
  const { token = '' } = useParams();
  const navigate = useNavigate();
  const refresh = useRefreshSession();
  const invite = useQuery({ queryKey: ['invitation', token], queryFn: async () => (await api<{ data: Invite }>(`/invitations/${token}`)).data, retry: false });
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [email, setEmail] = useState(''); // OB-5c: optional for someone invited by phone
  const [agreed, setAgreed] = useState<Record<string, boolean>>({});
  const send = useMutation({ mutationFn: () => api(`/invitations/${token}/code`, { method: 'POST' }), onSuccess: () => setSent(true) });
  const accept = useMutation({
    mutationFn: () => api(`/invitations/${token}/accept`, { method: 'POST', body: { code: code || null, password: password || null, ...(email.trim() ? { email: email.trim() } : {}), consents: Object.fromEntries(PURPOSES.map((p) => [p, agreed[p] === true])), device_id: deviceId(), client: 'web' } }),
    onSuccess: async () => {
      const s = (await api<{ data: Session }>(areaPrefix() + '/session')).data;
      await refresh();
      navigate(homePath(s), { replace: true });
    },
  });
  const err = (e: unknown) => (e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.networkError'));
  const submit = (e: FormEvent) => { e.preventDefault(); accept.mutate(); };
  const i = invite.data;
  const allAgreed = PURPOSES.every((p) => agreed[p]);

  return (
    <AuthLayout>
      <div className="sw-in">
        {invite.isError && <><h1 className="text-[26px] font-bold text-ink">{t('auth.joinGone')}</h1><p className="mt-1.5 text-[15px] text-muted">{t('auth.joinGoneHint')}</p></>}
        {i && (
          <form onSubmit={submit} className="space-y-4" noValidate>
            <div>
              <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('auth.joinTitle', { name: i.name })}</h1>
              <p className="mt-1.5 text-[15px] text-muted">{t('auth.joinLead', { provider: i.provider ?? '' })}</p>
            </div>
            {i.method === 'phone' ? (
              !sent ? <Button type="button" size="lg" className="w-full" loading={send.isPending} onClick={() => send.mutate()}>{t('auth.joinSendCode', { to: i.sent_to })}</Button> : (
                <>
                  <Field label={t('auth.code')} hint={t('auth.codeSent', { to: i.sent_to })} inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code}
                    onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} className="[&_input]:text-center [&_input]:text-[22px] [&_input]:font-semibold [&_input]:tracking-[0.5em]" />
                  <TestCodeHint onUse={setCode} />
                  <details className="rounded-xl border border-line p-3 text-[14px]">
                    <summary className="cursor-pointer font-semibold text-ink">{t('acct.joinOptional')}</summary>
                    <div className="mt-3 space-y-3">
                      <p className="text-[13px] text-muted">{t('acct.joinHint')}</p>
                      <Field label={t('acct.joinEmail')} type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />
                      <Field label={t('acct.joinPassword')} hint={t('acct.newHint')} type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
                    </div>
                  </details>
                </>
              )
            ) : (
              <Field label={t('auth.joinPassword')} hint={t('auth.joinPasswordHint')} type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
            )}
            {(i.method === 'email' || sent) && (
              <>
                {PURPOSES.map((p) => (
                  <label key={p} className="flex items-start gap-2 text-[14px] text-ink">
                    <input type="checkbox" className="mt-1 size-4" checked={agreed[p] === true} onChange={(e) => setAgreed({ ...agreed, [p]: e.target.checked })} />
                    <span><Linked text={t(p === 'terms' ? 'consent.terms' : i.staff ? 'consent.popia_staff' : 'consent.popia_processing')} phrase={t(p === 'terms' ? 'consent.termsLink' : 'consent.popiaLink')} href={p === 'terms' ? '/terms' : '/privacy'} /></span>
                  </label>
                ))}
                {(accept.isError || send.isError) && <p role="alert" className="rounded-xl bg-[#FDECEC] px-3.5 py-2.5 text-[14px] font-medium text-[#B42328]">{err(accept.error ?? send.error)}</p>}
                <Button type="submit" size="lg" className="w-full" loading={accept.isPending} disabled={!allAgreed || (i.method === 'phone' ? code.length < 6 || (password !== '' && password.length < 10) : password.length < 10)}>{t('auth.joinAccept')}</Button>
              </>
            )}
          </form>
        )}
      </div>
    </AuthLayout>
  );
}

/** OB-5b: the Terms of Use / POPIA notice phrase in the sentence opens the academy's page in a new tab (the code typed here is kept). */
function Linked({ text, phrase, href }: { text: string; phrase: string; href: string }) {
  const at = text.indexOf(phrase);
  const link = <a href={href} target="_blank" rel="noopener" className="font-semibold text-brand underline">{at < 0 ? phrase : text.slice(at, at + phrase.length)}</a>;
  if (at < 0) return <>{text} ({link})</>;
  return <>{text.slice(0, at)}{link}{text.slice(at + phrase.length)}</>;
}
