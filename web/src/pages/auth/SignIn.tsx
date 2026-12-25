import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router';
import { ArrowLeft, Fingerprint, Mail, Smartphone } from 'lucide-react';
import { Button, cx, Field } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { AREA, areaPrefix } from '../../lib/area';
import { deviceId, saveTrust, trustFor } from '../../lib/device';
import { passkeysSupported, signInWithPasskey } from '../../lib/passkey';
import { useI18n } from '../../lib/i18n';
import { PhoneInput } from '../../components/PhoneInput';
import { homePath, useRefreshSession, useSession, usePublicTenant, type SignInResult } from '../../lib/session';
import type { Session } from '@simuwork/core';
import { AuthLayout } from './AuthLayout';
import { TestCodeHint } from '../../components/auth/TestCodeHint';

type Step = 'phone' | 'code' | 'email' | 'two-factor' | 'new-phone'; // 'new-phone': SEC-1d option A

/** Only same-site paths are followed after sign-in. */
const safeNext = (next: string | null) => (next && next.startsWith('/') && !next.startsWith('//') ? next : null);

/** 5c-3: the countries our learners and staff come from (South Africa first). */

export default function SignIn() {
  const { t } = useI18n();
  const session = useSession();
  const tenant = usePublicTenant();
  const refresh = useRefreshSession();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const hq = AREA === 'hq';

  // OB-8: "?with=email" opens the email tab (the phone tab is the default on academies; HQ signs in with email only).
  const [step, setStep] = useState<Step>(hq || params.get('with') === 'email' ? 'email' : 'phone');
  // The full number (+country…) from the shared phone field, read the same way as at sign-up.
  const [fullPhone, setPhone] = useState('');
  const [sentTo, setSentTo] = useState('');
  const [code, setCode] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [challenge, setChallenge] = useState('');
  const [useRecovery, setUseRecovery] = useState(false);
  const [birth, setBirth] = useState(''); // SEC-1d: a learner on a new phone
  const [hasBirth, setHasBirth] = useState(false);
  const [byCode, setByCode] = useState(false);
  const [remember, setRemember] = useState(false); // SEC-1b: "Trust this device for 30 days" (off on a shared computer)
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);
  const codeRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (step === 'code' || step === 'two-factor') codeRef.current?.focus();
  }, [step]);

  if (session.data) return <Navigate to={safeNext(params.get('next')) ?? homePath(session.data)} replace />;

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    try {
      await fn();
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, t('common.networkError')));
    } finally {
      setBusy(false);
    }
  };

  const who = step === 'email' || email ? email : fullPhone;
  const finish = async (result: SignInResult) => {
    if (result.trust_token) saveTrust(who, result.trust_token);
    if (result.device_check_required && result.challenge_token) {
      setChallenge(result.challenge_token);
      setHasBirth(result.has_birth_date === true);
      setByCode(result.has_birth_date !== true);
      setBirth('');
      setCode('');
      setStep('new-phone');
      return;
    }
    if (result.two_factor_required && result.challenge_token) {
      setChallenge(result.challenge_token);
      setCode('');
      setStep('two-factor');
      return;
    }
    const s = (await api<{ data: Session }>(areaPrefix() + '/session')).data;
    await refresh();
    navigate(safeNext(params.get('next')) ?? homePath(s), { replace: true });
  };

  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (step === 'phone')
      run(async () => {
        const r = await api<{ sent_to: string }>('/auth/otp/request', { method: 'POST', body: { phone: fullPhone } });
        setSentTo(r.sent_to);
        setCode('');
        setStep('code');
      });
    if (step === 'code') run(async () => finish(await api('/auth/otp/verify', { method: 'POST', body: { phone: fullPhone, code, device_id: deviceId(), trust_token: trustFor(fullPhone) } })));
    if (step === 'email') run(async () => finish(await api(areaPrefix() + '/auth/login', { method: 'POST', body: { email, password, device_id: deviceId(), trust_token: trustFor(email) } })));
    if (step === 'new-phone')
      run(async () => finish(await api('/auth/device-check', { method: 'POST', body: { challenge_token: challenge, ...(byCode ? { class_code: code } : { date_of_birth: birth }) } })));
    if (step === 'two-factor')
      run(async () =>
        finish(
          await api(areaPrefix() + '/auth/two-factor/challenge', {
            method: 'POST',
            body: { challenge_token: challenge, ...(useRecovery ? { recovery_code: code } : { code }), remember },
          }),
        ),
      );
  };

  // SEC-1c: a passkey is both steps (face, fingerprint or screen lock): no password and no code.
  const passkey = () =>
    run(async () => {
      const o = (await api<{ data: { challenge_id: string; options: Parameters<typeof signInWithPasskey>[0] } }>(areaPrefix() + '/auth/passkey/options', { method: 'POST' })).data;
      let answer: Awaited<ReturnType<typeof signInWithPasskey>>;
      try {
        answer = await signInWithPasskey(o.options);
      } catch {
        throw new ApiError(0, t('auth.passkeyCancelled'));
      }
      await finish(await api(areaPrefix() + '/auth/passkey', { method: 'POST', body: { challenge_id: o.challenge_id, ...answer, device_id: deviceId() } }));
    });

  const general = error && !Object.keys(error.errors).length ? error.message : error?.field('account') ?? error?.field('challenge_token') ?? error?.field('passkey') ?? error?.field('check');
  const title = step === 'new-phone' ? t('nph.title') : step === 'two-factor' ? t('auth.twoFactorTitle') : hq ? t('auth.hqTitle') : t('auth.welcome');
  const subtitle =
    step === 'new-phone' ? t('nph.body') : step === 'two-factor' ? t('auth.twoFactorBody') : hq ? t('auth.hqSubtitle') : t('auth.subtitle', { name: tenant.data?.branding.display_name ?? '' });

  return (
    <AuthLayout>
      <div className="sw-in">
        <h1 className="text-[28px] font-bold tracking-tight text-ink">{title}</h1>
        <p className="mt-1.5 text-[15px] text-muted">{subtitle}</p>

        {!hq && (step === 'phone' || step === 'email') && (
          <div role="tablist" className="mt-7 grid grid-cols-2 rounded-xl bg-surface-2 p-1">
            {(['phone', 'email'] as const).map((s) => (
              <button
                key={s}
                role="tab"
                aria-selected={step === s}
                onClick={() => { setStep(s); setError(null); }}
                className={cx('flex h-9 items-center justify-center gap-2 rounded-lg text-[13px] font-semibold transition', step === s ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}
              >
                {s === 'phone' ? <Smartphone className="size-4" /> : <Mail className="size-4" />}
                {s === 'phone' ? t('auth.tabPhone') : t('auth.tabEmail')}
              </button>
            ))}
          </div>
        )}

        <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
          {step === 'phone' && (
            <PhoneInput id="phone" label={t('auth.phone')} countryLabel={t('auth.country')} value={fullPhone} onChange={(full) => setPhone(full)} hint={t('auth.phoneHint')} error={error?.field('phone')} autoFocus />
          )}

          {(step === 'code' || step === 'two-factor') && (
            <>
              {step === 'code' && (
                <button type="button" onClick={() => setStep('phone')} className="flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline">
                  <ArrowLeft className="size-4" /> {t('auth.changeNumber')}
                </button>
              )}
              <Field
                ref={codeRef}
                label={useRecovery && step === 'two-factor' ? t('auth.recovery') : t('auth.code')}
                hint={step === 'code' ? t('auth.codeSent', { to: sentTo }) : undefined}
                inputMode={useRecovery ? 'text' : 'numeric'}
                autoComplete="one-time-code"
                maxLength={useRecovery ? 32 : 6}
                value={code}
                onChange={(e) => setCode(useRecovery ? e.target.value : e.target.value.replace(/\D/g, ''))}
                className="[&_input]:text-center [&_input]:text-[22px] [&_input]:font-semibold [&_input]:tracking-[0.5em]"
                error={error?.field('code')}
                required
              />
              {step === 'code' && <TestCodeHint onUse={setCode} />}
              {step === 'two-factor' && (
                <label className="flex items-start gap-2.5 text-[14px] text-ink">
                  <input type="checkbox" className="mt-0.5 size-4 accent-[var(--brand-primary)]" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
                  <span>{t(hq ? 'auth.trustDeviceHq' : 'auth.trustDevice')}<span className="block text-[12.5px] text-muted">{t('auth.trustDeviceHint')}</span></span>
                </label>
              )}
            </>
          )}

          {step === 'new-phone' && (
            <div className="space-y-3" data-new-phone>
              {byCode ? (
                <Field label={t('nph.code')} hint={t('nph.codehint')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} />
              ) : (
                <Field label={t('nph.birth')} type="date" value={birth} onChange={(e) => setBirth(e.target.value)} />
              )}
              {hasBirth && (
                <button type="button" onClick={() => { setByCode((b) => !b); setError(null); }} className="text-[13px] font-semibold text-brand hover:underline">
                  {byCode ? t('nph.usebirth') : t('nph.usecode')}
                </button>
              )}
            </div>
          )}

          {step === 'email' && (
            <>
              <Field label={t('auth.email')} type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} error={error?.field('email')} autoFocus required />
              <Field
                label={t('auth.password')}
                type="password"
                autoComplete="current-password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                error={error?.field('password')}
                trailing={<Link to="/forgot-password" className="text-[13px] font-semibold text-brand hover:underline">{t('auth.forgot')}</Link>}
                required
              />
            </>
          )}

          {general && <p role="alert" className="rounded-xl bg-[#FDECEC] px-3.5 py-2.5 text-[14px] font-medium text-[#B42328] dark:bg-[#B42328]/20 dark:text-[#FF9A9E]">{general}</p>}

          <Button type="submit" size="lg" className="w-full" loading={busy} disabled={(step === 'code' && code.length < 6) || (step === 'new-phone' && (byCode ? code.length < 6 : birth === ''))}>
            {step === 'phone' ? t('auth.sendCode') : t('auth.signIn')}
          </Button>

          {(step === 'phone' || step === 'email') && passkeysSupported() && (
            <Button variant="secondary" size="lg" className="w-full" icon={<Fingerprint className="size-5" />} disabled={busy} onClick={passkey} data-passkey>
              {t('auth.passkeySignIn')}
            </Button>
          )}

          {step === 'two-factor' && (
            <button type="button" onClick={() => { setUseRecovery((r) => !r); setCode(''); }} className="w-full text-center text-[13px] font-semibold text-brand hover:underline">
              {useRecovery ? t('auth.useCode') : t('auth.useRecovery')}
            </button>
          )}
        </form>
      </div>
    </AuthLayout>
  );
}
