import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { ArrowLeft, MailCheck } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { AREA, areaPrefix } from '../../lib/area';
import { useI18n } from '../../lib/i18n';
import { AuthLayout } from './AuthLayout';

export default function ForgotPassword() {
  const { t } = useI18n();
  const [email, setEmail] = useState('');
  const hq = AREA === 'hq';
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api(areaPrefix() + '/auth/password/forgot', { method: 'POST', body: { email } });
      setSent(true);
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, t('common.networkError')));
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthLayout>
      <div className="sw-in">
        <Link to="/sign-in" className="mb-6 inline-flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline">
          <ArrowLeft className="size-4" /> {t('auth.backToSignIn')}
        </Link>
        <h1 className="text-[28px] font-bold tracking-tight text-ink">{t('auth.forgotTitle')}</h1>
        {sent ? (
          <div role="status" className="mt-6 flex gap-3 rounded-xl bg-brand-soft p-4 text-[15px] text-ink">
            <MailCheck className="size-5 shrink-0 text-brand" />
            <span>{t('auth.linkSent')}
              {/* OB-8: we never say whether an email has an account (that would tell anyone whose email is registered);
                  instead we say what to do when no email comes. */}
              <span className="mt-2 block text-[14px] text-muted">{t(hq ? 'ob8.noLinkHq' : 'ob8.noLink')}</span>
              {/* OB-12 (Varad's retest of #2): on an academy the phone sign-in is a link here too, not only words. */}
              {!hq && <Link to="/sign-in?with=phone" className="mt-2 inline-block font-semibold text-brand hover:underline">{t('acct.usePhone')}</Link>}
            </span>
          </div>
        ) : (
          <>
            <p className="mt-1.5 text-[15px] text-muted">{t('auth.forgotBody')}</p>
            <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
              <Field label={t('auth.email')} type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} error={error?.field('email') ?? (error && !Object.keys(error.errors).length ? error.message : undefined)} autoFocus required />
              <Button type="submit" size="lg" className="w-full" loading={busy}>{t('auth.sendLink')}</Button>
            </form>
            {/* Srini, 21 Dec 2026: no email on the account means no link can be sent; the phone code always works.
                OB-8: HQ signs in with email only, so HQ never offers the phone. */}
            {!hq && <p className="mt-4 rounded-xl bg-surface-2 px-3 py-2.5 text-[13px] text-muted">{t('acct.noEmailHint')} <Link to="/sign-in?with=phone" className="font-semibold text-brand hover:underline">{t('acct.usePhone')}</Link></p>}
          </>
        )}
      </div>
    </AuthLayout>
  );
}
