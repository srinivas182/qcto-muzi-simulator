import { useEffect, useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Clapperboard, Loader2, MonitorPlay, Sparkles } from 'lucide-react';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Button, Card, cx, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type State = 'none' | 'writing' | 'script' | 'making' | 'ready' | 'failed';
interface Row { id: string; code: string; title: string; state: State; seconds: number | null; cost: number | null; error: string | null }
interface Overview {
  lessons: Row[]; counts: Partial<Record<State, number>>;
  to_make: { videos: number; seconds: number; cost: number; configured: boolean; balance: { amount: number; currency: string } | null; enough: boolean; message: string | null };
}

const TONE: Record<State, 'neutral' | 'brand' | 'success' | 'warning' | 'danger'> = { none: 'neutral', writing: 'brand', script: 'warning', making: 'brand', ready: 'success', failed: 'danger' };
const mins = (s: number) => Math.max(1, Math.round(s / 60));
const money = (n: number, cur = 'usd') => (cur === 'usd' ? `$${n.toFixed(2)}` : `${Math.round(n)} ${cur}`);

/**
 * V-2: classroom videos for the whole programme. Every lesson's video state, then two buttons: write every missing
 * script with AI, and make every video that has a script, after one check of the total length and cost against
 * HeyGen's live balance.
 */
export function ClassroomVideosTab({ code, canAuthor }: { code: string; canAuthor: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['classroom-videos', code];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Overview }>(`/platform/programmes/${code}/classroom-videos`)).data });
  const busy = (q.data?.counts.writing ?? 0) + (q.data?.counts.making ?? 0) > 0;
  // While scripts are written or videos made, the list refreshes every 20 seconds.
  useEffect(() => {
    if (!busy) return;
    const id = window.setInterval(() => void q.refetch(), 20_000);
    return () => window.clearInterval(id);
  }, [busy]); // eslint-disable-line react-hooks/exhaustive-deps
  const err = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : t('common.error'), 'error');
  const write = useMutation({
    mutationFn: () => api<{ data: Overview & { queued: number } }>(`/platform/programmes/${code}/classroom-videos/scripts`, { method: 'POST', body: {} }),
    onSuccess: (r) => { qc.setQueryData(key, r.data); toast(t('ls.cv.a.queued', { n: r.data.queued })); },
    onError: err,
  });
  const [confirm, setConfirm] = useState(false);
  const make = useMutation({
    mutationFn: () => api<{ data: Overview & { started: number } }>(`/platform/programmes/${code}/classroom-videos`, { method: 'POST' }),
    onSuccess: (r) => { qc.setQueryData(key, r.data); setConfirm(false); toast(t('ls.cv.a.started', { n: r.data.started })); },
    onError: err,
  });
  const o = q.data;
  if (!o) return <Skeleton className="h-72 rounded-2xl" />;
  const m = o.to_make;
  const missing = o.counts.none ?? 0;
  return (
    <div className="space-y-4">
      <Card className="p-5">
        <p className="flex items-center gap-2 text-[16px] font-bold text-ink"><MonitorPlay className="size-5 text-brand" />{t('ls.cv.a.title')}</p>
        <p className="mt-1 text-[13px] text-muted">{t('ls.cv.a.lead')}</p>
        <ol className="mt-4 grid gap-3 md:grid-cols-2">
          <li className="rounded-xl border border-line p-4">
            <p className="text-[14px] font-semibold text-ink">1. {t('ls.cv.a.s1', { n: missing })}</p>
            <p className="mt-1 text-[12px] text-muted">{t('ls.cv.a.s1Lead')}</p>
            {canAuthor && <Button className="mt-3" size="sm" variant="secondary" icon={<Sparkles className="size-4" />} disabled={missing === 0} loading={write.isPending} onClick={() => write.mutate()}>{t('ls.cv.a.writeAll')}</Button>}
          </li>
          <li className={cx('rounded-xl border p-4', confirm ? 'border-brand ring-1 ring-brand/30' : 'border-line')}>
            <p className="text-[14px] font-semibold text-ink">2. {t('ls.cv.a.s2', { n: m.videos })}</p>
            {m.videos > 0 && <p className="mt-1 text-[13px] text-ink">{t('ls.cv.a.total', { min: mins(m.seconds), cost: money(m.cost) })}</p>}
            {m.balance && <p className={cx('mt-1 text-[13px] font-semibold', m.enough ? 'text-[#0B5D47]' : 'text-[#8A1C12]')}>{t('ls.cv.balance', { amount: money(m.balance.amount, m.balance.currency) })}</p>}
            {m.message && m.videos > 0 && <p role="alert" className="mt-1 text-[12px] text-[#8A1C12]">{m.message}</p>}
            {canAuthor && !confirm && <Button className="mt-3" size="sm" icon={<Clapperboard className="size-4" />} disabled={m.videos === 0 || !m.enough} onClick={() => setConfirm(true)}>{t('ls.cv.a.makeAll')}</Button>}
            {canAuthor && confirm && (
              <div className="mt-3 rounded-lg bg-brand/5 p-3">
                <p className="text-[13px] text-ink">{t('ls.cv.a.confirmText', { n: m.videos, min: mins(m.seconds), cost: money(m.cost) })}</p>
                <div className="mt-2 flex gap-2">
                  <Button size="sm" loading={make.isPending} onClick={() => make.mutate()}>{t('ls.cv.a.confirm')}</Button>
                  <Button size="sm" variant="secondary" onClick={() => setConfirm(false)}>{t('common.cancel')}</Button>
                </div>
              </div>
            )}
          </li>
        </ol>
        <p className="mt-3 text-[12px] text-muted">{t('ls.cv.safe')}</p>
      </Card>
      <Card className="overflow-hidden p-0">
        <table className="w-full text-[13px]">
          <thead><tr className="text-left text-muted">
            <th className="px-5 py-2 font-semibold">{t('ls.cv.a.lesson')}</th>
            <th className="px-3 py-2 font-semibold">{t('ls.cv.a.state')}</th>
            <th className="px-3 py-2 text-right font-semibold">{t('ls.cv.length')}</th>
            <th className="px-5 py-2 text-right font-semibold">{t('ls.cv.estimate')}</th>
          </tr></thead>
          <tbody className="divide-y divide-line">
            {o.lessons.map((r) => (
              <tr key={r.id}>
                <td className="px-5 py-2.5"><Link to={`/hq/programmes/${code}/lessons/${r.id}`} className="font-semibold text-ink hover:text-brand">{r.code} · {r.title}</Link>
                  {r.error && <span className="block text-[12px] text-[#8A1C12]">{r.error}</span>}</td>
                <td className="px-3 py-2.5"><Badge tone={TONE[r.state]}>
                  {r.state === 'writing' || r.state === 'making' ? <Loader2 className="mr-1 inline size-3 animate-spin" /> : r.state === 'ready' ? <CheckCircle2 className="mr-1 inline size-3" /> : null}
                  {t(`ls.cv.a.st.${r.state}` as MessageKey)}</Badge></td>
                <td className="px-3 py-2.5 text-right tabular-nums text-ink">{r.seconds ? t('ls.cv.minutes', { min: mins(r.seconds) }) : '·'}</td>
                <td className="px-5 py-2.5 text-right tabular-nums text-muted">{r.cost !== null && r.state !== 'ready' ? money(r.cost) : '·'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </div>
  );
}
