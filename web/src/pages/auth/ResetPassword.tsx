import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { ArrowLeft, CheckCircle2 } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { areaPrefix } from '../../lib/area';
import { useI18n } from '../../lib/i18n';
import { AuthLayout } from './AuthLayout';

/**
 * SEC-1a (25 Dec 2026): choose a new password from the link in the reset email (also HQ's welcome email and the
 * learner set-up link). The page was missing, so those links ended on "page not found".
 */
export default function ResetPassword() {
  const { t } = useI18n();
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [password, setPassword] = useState('');
  const [again, setAgain] = useState('');
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);
  const mismatch = again !== '' && again !== password;

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api(areaPrefix() + '/auth/password/reset', { method: 'POST', body: { token, password, password_confirmation: again } });
      setDone(true);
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
        <h1 className="text-[28px] font-bold tracking-tight text-ink">{t('auth.newPasswordTitle')}</h1>
        {done ? (
          <div role="status" className="mt-6 flex gap-3 rounded-xl bg-brand-soft p-4 text-[15px] text-ink">
            <CheckCircle2 className="size-5 shrink-0 text-brand" />
            <span>{t('auth.passwordChanged')} <Link to="/sign-in?with=email" className="font-semibold text-brand hover:underline">{t('auth.signInNow')}</Link></span>
          </div>
        ) : !token ? (
          <p role="alert" className="mt-6 rounded-xl bg-[#FDECEC] p-4 text-[15px] text-[#B42318]">{t('auth.linkBroken')} <Link to="/forgot-password" className="font-semibold underline">{t('auth.requestNewLink')}</Link></p>
        ) : (
          <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
            <Field label={t('auth.newPassword')} hint={t('auth.newPasswordHint')} type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} error={error?.field('password')} />
            <Field label={t('auth.passwordAgain')} type="password" autoComplete="new-password" value={again} onChange={(e) => setAgain(e.target.value)} error={mismatch ? t('auth.passwordsDiffer') : undefined} />
            {error?.field('token') && (
              <p role="alert" className="text-[14px] text-[#B42318]">{error.field('token')} <Link to="/forgot-password" className="font-semibold underline">{t('auth.requestNewLink')}</Link></p>
            )}
            <Button type="submit" size="lg" className="w-full" loading={busy} disabled={password.length < 10 || again !== password}>{t('auth.saveNewPassword')}</Button>
          </form>
        )}
      </div>
    </AuthLayout>
  );
}
