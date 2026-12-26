import { useState } from 'react';
import { ShieldCheck } from 'lucide-react';
import { Button, Drawer, inputClass } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Method = 'password' | 'authenticator' | 'phone';

/**
 * SEC-3 (Srini, 26 Dec 2026): "Confirm it's you" before a risky action (keys, bank details, roles, staff, two-step
 * settings) when the last confirmation is older than 15 minutes. The request then goes again by itself.
 */
export default function ConfirmIdentityDialog({ list, onDone }: { list: string[]; onDone: (ok: boolean) => void }) {
  const { t } = useI18n();
  const methods = list.filter((m): m is Method => m === 'password' || m === 'authenticator' || m === 'phone');
  const [method, setMethod] = useState<Method>(methods[0] ?? 'password');
  const [secret, setSecret] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const close = (ok: boolean) => onDone(ok);
  const submit = async () => {
    setBusy(true); setError('');
    try {
      await api('/auth/confirm', { method: 'POST', body: { method, secret: secret.trim() } });
      close(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.field('secret') ?? e.message : t('common.error'));
    } finally { setBusy(false); }
  };
  const sendCode = async () => {
    setError('');
    try { await api('/auth/confirm/code', { method: 'POST' }); setSent(true); } catch (e) { setError(e instanceof ApiError ? e.message : t('common.error')); }
  };

  return (
    <Drawer open onClose={() => close(false)} title={t('cid.title')} subtitle={t('cid.lead')} width="max-w-md"
      footer={<div className="flex gap-2"><Button variant="ghost" onClick={() => close(false)}>{t('common.cancel')}</Button><Button className="flex-1" loading={busy} disabled={secret.trim() === ''} onClick={() => void submit()}>{t('cid.confirm')}</Button></div>}>
      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); if (secret.trim()) void submit(); }}>
        <ShieldCheck className="size-10 text-brand" aria-hidden />
        {methods.length > 1 && (
          <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={t('cid.how')}>
            {methods.map((m) => (
              <button key={m} type="button" role="radio" aria-checked={method === m} onClick={() => { setMethod(m); setSecret(''); setError(''); }}
                className={`rounded-full border px-3 py-1.5 text-[13px] font-semibold ${method === m ? 'border-brand bg-brand text-white' : 'border-line text-ink'}`}>{t(`cid.m.${m}`)}</button>
            ))}
          </div>
        )}
        {method === 'phone' && !sent && <Button variant="secondary" onClick={() => void sendCode()}>{t('cid.sendCode')}</Button>}
        {(method !== 'phone' || sent) && (
          <div>
            <label htmlFor="cid-secret" className="text-[13px] font-semibold text-ink">{t(`cid.label.${method}`)}</label>
            <input id="cid-secret" autoFocus type={method === 'password' ? 'password' : 'text'} inputMode={method === 'password' ? undefined : 'numeric'}
              autoComplete={method === 'password' ? 'current-password' : 'one-time-code'} className={`${inputClass} mt-1`} value={secret} onChange={(e) => setSecret(e.target.value)} />
          </div>
        )}
        {error && <p role="alert" className="text-[14px] font-semibold text-[#B42328]">{error}</p>}
      </form>
    </Drawer>
  );
}
