import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { formatZar } from '@simuwork/core';
import { Button, Card, Field, Switch, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Kind = 'home_affairs' | 'sms' | 'whatsapp';
type Line = { description: string; quantity: number; unit_cents: number; amount_cents: number };
type Addons = {
  home_affairs: { available: boolean; on: boolean }; sign_distance_km: number; apply_exit: boolean;
  usage: Record<Kind, { used: number; cap: number | null; on: boolean }>; prices: Record<'centre' | 'learner' | Kind, number | null>; this_month: Line[];
};

/**
 * U7-3c / U7-6: the provider's add-ons. The Home Affairs check (once HQ sets it up), the signing distance alert, and,
 * on the apply-to-exit package, SMS and WhatsApp reminders on or off with a monthly cap, this month's use and the
 * cost so far. Codes for signing and interviews always go; only reminders stop at the cap (they fall back to email).
 */
export default function AddonsCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['academy-addons'], queryFn: async () => (await api<{ data: Addons }>('/academy/addons')).data });
  const [caps, setCaps] = useState<Partial<Record<Kind, string>>>({});
  const save = useMutation({
    mutationFn: (body: Record<string, unknown>) => api<{ data: Addons }>('/academy/addons', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['academy-addons'], r.data); setCaps({}); toast(t('acad.saved')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const a = q.data;
  if (!a) return null;
  const total = a.this_month.reduce((s, l) => s + l.amount_cents, 0);
  const capOf = (k: Kind) => caps[k] ?? (a.usage[k].cap?.toString() ?? '');
  return (
    <Card className="mt-6 p-5" aria-label={t('a2e.addons')}>
      <h2 className="text-[16px] font-bold text-ink">{t('a2e.addons')}</h2>
      <div className="mt-3 flex items-center justify-between gap-3 text-[14px]">
        <span><span className="font-semibold text-ink">{t('a2e.homeAffairs')}</span><br /><span className="text-[12px] text-muted">{t(a.home_affairs.available ? 'a2e.homeAffairsHint' : 'a2e.homeAffairsNotSetUp')}</span></span>
        <Switch checked={a.home_affairs.on} disabled={!a.home_affairs.available || save.isPending} label={t('a2e.homeAffairs')} onChange={(v) => save.mutate({ home_affairs: v })} />
      </div>
      {a.apply_exit && (
        <>
          <h3 className="mt-5 text-[14px] font-bold text-ink">{t('a2e.messages')}</h3>
          <p className="text-[12px] text-muted">{t('a2e.messagesHint')}</p>
          <ul className="mt-2 space-y-3">
            {(['sms', 'whatsapp', 'home_affairs'] as Kind[]).map((k) => (
              <li key={k} className="flex flex-wrap items-end gap-3 text-[13px]" aria-label={t(`a2e.kind.${k}`)}>
                <span className="w-40 font-semibold text-ink">{t(`a2e.kind.${k}`)}<br /><span className="font-normal text-muted">{t('a2e.used', { n: a.usage[k].used, cap: a.usage[k].cap ?? '∞' })}</span></span>
                {k !== 'home_affairs' && <Switch checked={a.usage[k].on} disabled={save.isPending} label={t('a2e.remindersBy', { kind: t(`a2e.kind.${k}`) })} onChange={(v) => save.mutate({ addons: { [k]: v } })} />}
                <div className="w-36"><Field label={t('a2e.cap')} type="number" min={0} placeholder={t('a2e.noCap')} value={capOf(k)} onChange={(e) => setCaps({ ...caps, [k]: e.target.value })} /></div>
              </li>
            ))}
          </ul>
          {Object.keys(caps).length > 0 && (
            <Button className="mt-2" size="sm" loading={save.isPending} onClick={() => save.mutate({ caps: Object.fromEntries(Object.entries(caps).map(([k, v]) => [k, v === '' ? null : Number(v)])) })}>{t('a2e.saveCaps')}</Button>
          )}
          <h3 className="mt-5 text-[14px] font-bold text-ink">{t('a2e.thisMonth')}</h3>
          {a.this_month.length === 0 ? <p className="text-[13px] text-muted">{t('a2e.nothingYet')}</p> : (
            <table className="mt-1 w-full text-[13px]">
              <tbody>
                {a.this_month.map((l) => <tr key={l.description} className="border-b border-line"><td className="py-1.5 text-ink">{l.description}</td><td className="py-1.5 text-right text-muted">{l.quantity} × {formatZar(l.unit_cents)}</td><td className="py-1.5 text-right font-semibold text-ink">{formatZar(l.amount_cents)}</td></tr>)}
                <tr><td className="py-1.5 font-bold text-ink">{t('a2e.soFar')}</td><td /><td className="py-1.5 text-right font-bold text-ink">{formatZar(total)}</td></tr>
              </tbody>
            </table>
          )}
          <p className="mt-1 text-[12px] text-muted">{t('a2e.exVat')}</p>
        </>
      )}
    </Card>
  );
}
