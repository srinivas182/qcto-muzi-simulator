import { useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import { Button } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { AREA, areaPrefix } from '../../lib/area';
import { useI18n } from '../../lib/i18n';
import { AuthLayout } from './AuthLayout';

/**
 * SEC-1a (approved by Srini, 25 Dec 2026): the "This wasn't me, secure my account" link in a new-device alert.
 * Nothing happens until the person presses the button (mail scanners open links on their own).
 */
export default function SecureAccount() {
  const { t } = useI18n();
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [result, setResult] = useState<{ has_password: boolean } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const secure = async () => {
    setBusy(true);
    setError(null);
    try {
      setResult((await api<{ data: { has_password: boolean } }>(areaPrefix() + '/auth/secure-account', { method: 'POST', body: { token } })).data);
    } catch (err) {
      setError(err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : t('common.networkError'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthLayout>
      <div className="sw-in">
        {result ? (
          <>
            <ShieldCheck className="size-10 text-[#16794C]" aria-hidden />
            <h1 className="mt-3 text-[28px] font-bold tracking-tight text-ink">{t('auth.securedTitle')}</h1>
            <p role="status" className="mt-2 text-[15px] text-muted">{t('auth.securedBody')}</p>
            {result.has_password ? (
              <Link to="/forgot-password" className="mt-6 inline-flex"><Button size="lg">{t('auth.chooseNewPassword')}</Button></Link>
            ) : (
              <Link to={AREA === 'hq' ? '/sign-in' : '/sign-in?with=phone'} className="mt-6 inline-flex"><Button size="lg">{t('auth.signInNow')}</Button></Link>
            )}
          </>
        ) : (
          <>
            <ShieldAlert className="size-10 text-[#B42318]" aria-hidden />
            <h1 className="mt-3 text-[28px] font-bold tracking-tight text-ink">{t('auth.secureTitle')}</h1>
            <p className="mt-2 text-[15px] text-muted">{t('auth.secureBody')}</p>
            <ul className="mt-4 list-disc space-y-1 pl-5 text-[15px] text-ink">
              <li>{t('auth.secureStep1')}</li>
              <li>{t('auth.secureStep2')}</li>
              <li>{t('auth.secureStep3')}</li>
            </ul>
            {error && <p role="alert" className="mt-4 rounded-xl bg-[#FDECEC] p-3 text-[14px] text-[#B42318]">{error}</p>}
            <Button size="lg" variant="danger" className="mt-6 w-full" loading={busy} disabled={!token} onClick={() => void secure()}>{t('auth.secureNow')}</Button>
            <p className="mt-4 text-[13px] text-muted">{t('auth.secureIfMe')} <Link to="/sign-in" className="font-semibold text-brand hover:underline">{t('auth.backToSignIn')}</Link></p>
          </>
        )}
      </div>
    </AuthLayout>
  );
}
