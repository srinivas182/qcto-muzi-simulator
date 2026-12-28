import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { CircleCheck, Hand } from 'lucide-react';
import { Button, Card } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { signingLocation } from '../../lib/signingLocation';
import { NotifyCard } from './NotifyCard';
import { HelpButton } from './HelpButton';

type Open = { session_id: string; class: string; starts_at?: string; ping: { id: string; until: string } | null; answered: boolean; help?: { at: string; note: string | null } | null };

/**
 * Varad, 25 Dec 2026: the facilitator's "I'm still here" check, for learners who checked in by signing in (the
 * registered phone gets it on its check-in page). Shown on Home and the Check in page; looks every 20 seconds while
 * the learner is checked in to an open class, else every 2 minutes.
 */
export function StillHere() {
  const { t } = useI18n();
  const qc = useQueryClient();
  const [error, setError] = useState('');
  const q = useQuery({
    queryKey: ['still-here'], retry: false,
    queryFn: () => api<{ data: Open[] }>('/learn/attendance/still-here'),
    refetchInterval: (r) => ((r.state.data?.data.length ?? 0) > 0 ? 20_000 : 120_000),
    refetchIntervalInBackground: true, // PUSH-1: a laptop tab in the background still hears the check
  });
  const ask = q.data?.data.find((o) => o.ping && !o.answered);
  const done = q.data?.data.find((o) => o.ping && o.answered);
  const inClass = (q.data?.data.length ?? 0) > 0;
  // PUSH-1: while a check is waiting, the tab title flashes so a laptop learner on another tab notices.
  const asking = !!ask;
  useEffect(() => {
    if (!asking) return;
    const before = document.title;
    let on = false;
    const timer = window.setInterval(() => { on = !on; document.title = on ? `🔔 ${t('ph.stillAsk')}` : before; }, 1000);
    return () => { window.clearInterval(timer); document.title = before; };
  }, [asking, t]);
  const answer = useMutation({
    mutationFn: async (session: string) => {
      const p = await signingLocation(8000);
      return api<{ data: Open[] }>(`/learn/attendance-sessions/${session}/still-here`, { method: 'POST', body: { latitude: p.latitude, longitude: p.longitude, accuracy: p.accuracy, location: p.location } });
    },
    onSuccess: (r) => { setError(''); qc.setQueryData(['still-here'], r); },
    onError: (e) => {
      const m = e instanceof ApiError ? (e.errors.location?.[0] ?? Object.values(e.errors)[0]?.[0] ?? e.message) : '';
      setError(m.startsWith('too_far:') ? t('ph.err.far', { m: Number(m.split(':')[1]) }) : m === 'location_needed' ? t('ph.err.location') : m || t('common.error'));
    },
  });
  if (ask) {
    return (
      <Card role="alert" className="space-y-3 border-brand p-5 text-center">
        <Hand className="mx-auto size-12 animate-pulse text-brand" aria-hidden />
        <p className="text-[17px] font-bold text-ink">{t('ph.stillAsk')}</p>
        <Button className="w-full" size="lg" loading={answer.isPending} onClick={() => answer.mutate(ask.session_id)}>{t('ph.stillHere')}</Button>
        {error && <p className="text-[14px] font-semibold text-[#B42328]">{error}</p>}
      </Card>
    );
  }
  // ONE-1 (Varad, 28 Dec 2026): the help request names its class, so the learner knows which facilitator sees it.
  const notify = inClass ? (
    <div className="space-y-3">
      {q.data?.data.map((o) => (
        <HelpButton key={o.session_id} label={[o.class, o.starts_at && new Date(o.starts_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })].filter(Boolean).join(' · ')} open={o.help}
          send={async (on, note) => { qc.setQueryData(['still-here'], await api<{ data: Open[] }>(`/learn/attendance-sessions/${o.session_id}/help`, { method: 'POST', body: { on, note } })); }} />
      ))}
      <NotifyCard compact save={async (on, sub, endpoint) => { await api('/learn/push', { method: 'POST', body: { on, endpoint, ...(sub ? { keys: sub.keys } : {}) } }); }} />
    </div>
  ) : null;
  if (done) return <div className="space-y-3"><p role="status" className="flex items-center gap-2 rounded-xl bg-[#E6F6F1] px-3 py-2 text-[14px] text-[#0B7A5C]"><CircleCheck className="size-4" />{t('ph.stillThanks')}</p>{notify}</div>;
  return notify;
}
