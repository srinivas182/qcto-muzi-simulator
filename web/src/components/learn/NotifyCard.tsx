import { useEffect, useState } from 'react';
import { Bell, BellOff, Share } from 'lucide-react';
import { Button, Card } from '../ui';
import { useI18n } from '../../lib/i18n';
import { pushState, pushSubscribe, pushUnsubscribe, type PushState, type PushSub } from '../../lib/push';

/**
 * PUSH-1: "Get a notification when your facilitator checks attendance" (optional; the browser asks once). Turning it
 * off deletes the subscription. `save` sends it to the server: signed by the phone on the check-in page, or as the
 * signed-in learner elsewhere.
 */
export function NotifyCard({ save, compact = false }: { save: (on: boolean, sub: PushSub | null, endpoint: string) => Promise<void>; compact?: boolean }) {
  const { t } = useI18n();
  const [state, setState] = useState<PushState | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let live = true;
    void pushState().then(async (s) => {
      if (!live) return;
      setState(s);
      if (s === 'on') { // keep the server in step (a new class, a new sign-in on this phone)
        const sub = await pushSubscribe().catch(() => null);
        if (sub) await save(true, sub, sub.endpoint).catch(() => undefined);
      }
    });
    return () => { live = false; };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- once per page
  }, []);

  const turnOn = async () => {
    setBusy(true); setError('');
    try {
      const sub = await pushSubscribe();
      if (!sub) { setState(await pushState()); return; }
      await save(true, sub, sub.endpoint);
      setState('on');
    } catch { setError(t('pn.failed')); } finally { setBusy(false); }
  };
  const turnOff = async () => {
    setBusy(true); setError('');
    try {
      const endpoint = await pushUnsubscribe();
      if (endpoint) await save(false, null, endpoint).catch(() => undefined);
      setState('off');
    } finally { setBusy(false); }
  };

  if (state === null || state === 'unsupported' || state === 'not-set-up') return null;
  if (state === 'on') {
    return (
      <p className="flex flex-wrap items-center justify-center gap-2 text-[13px] text-muted" role="status">
        <Bell className="size-4 text-[#1F7A4D]" aria-hidden />{t('pn.on')}
        <button type="button" className="font-semibold text-brand hover:underline disabled:opacity-50" disabled={busy} onClick={() => void turnOff()}>{t('pn.turnOff')}</button>
      </p>
    );
  }
  return (
    <Card className={`space-y-2 text-left ${compact ? 'p-4' : 'p-5'}`}>
      <p className="flex items-center gap-2 text-[15px] font-bold text-ink">
        {state === 'blocked' ? <BellOff className="size-5 text-[#B54708]" aria-hidden /> : state === 'ios-home' ? <Share className="size-5 text-brand" aria-hidden /> : <Bell className="size-5 text-brand" aria-hidden />}
        {t('pn.title')}
      </p>
      <p className="text-[14px] text-muted">{t(state === 'blocked' ? 'pn.blocked' : state === 'ios-home' ? 'pn.iosHome' : 'pn.lead')}</p>
      {state === 'off' && <Button className="w-full" loading={busy} icon={<Bell className="size-4" />} onClick={() => void turnOn()}>{t('pn.turnOn')}</Button>}
      {error && <p role="alert" className="text-[13px] text-[#B42318]">{error}</p>}
    </Card>
  );
}
