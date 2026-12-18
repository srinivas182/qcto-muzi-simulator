import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const KEYS = ['a2e_centre_cents', 'a2e_learner_cents', 'addon_home_affairs_cents', 'addon_sms_cents', 'addon_whatsapp_cents'] as const;
type Key = (typeof KEYS)[number];
type Prices = Record<Key, number | null>;

const toRand = (c: number | null | undefined) => (c == null ? '' : (c / 100).toFixed(2));
const toCents = (r: string) => (r.trim() === '' ? null : Math.round(Number(r) * 100));

/** U7-6: HQ sets the apply-to-exit prices (blank = not charged). Every invoice uses the prices on the day it is made. */
export default function ApplyExitPrices() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['hq-billing-settings'], queryFn: async () => (await api<{ data: Prices }>('/platform/billing/settings')).data });
  const [f, setF] = useState<Record<Key, string> | null>(null);
  const form = f ?? (q.data ? Object.fromEntries(KEYS.map((k) => [k, toRand(q.data[k])])) as Record<Key, string> : null);
  const save = useMutation({
    mutationFn: () => api<{ data: Prices }>('/platform/billing/settings', { method: 'PATCH', body: Object.fromEntries(KEYS.map((k) => [k, toCents(form![k])])) }),
    onSuccess: (r) => { qc.setQueryData(['hq-billing-settings'], r.data); setF(null); toast(t('a2e.saved')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  if (!form) return null;
  return (
    <Card className="p-5" aria-label={t('a2e.prices')}>
      <h2 className="text-[16px] font-bold text-ink">{t('a2e.prices')}</h2>
      <p className="text-[13px] text-muted">{t('a2e.pricesHint')}</p>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        {KEYS.map((k) => <Field key={k} label={t(`a2e.price.${k}`)} inputMode="decimal" placeholder={t('a2e.notCharged')} value={form[k]} onChange={(e) => setF({ ...form, [k]: e.target.value })} />)}
      </div>
      <div className="mt-3 flex justify-end"><Button loading={save.isPending} disabled={KEYS.some((k) => form[k].trim() !== '' && !Number.isFinite(Number(form[k])))} onClick={() => save.mutate()}>{t('a2e.savePrices')}</Button></div>
    </Card>
  );
}
