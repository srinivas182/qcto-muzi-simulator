import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Button, Card, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Item = { type: 'learner' | 'applicant' | 'mentor'; id: string; label: string; name: string; phone: string; fix: string | null };

/** OPS-2: the academy's phone numbers that can't receive a code or a message: fix formats at once, correct the rest. */
export default function PhoneNumbers() {
  const { t, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['phone-check'], queryFn: async () => (await api<{ data: Item[] }>('/phone-check')).data });
  const fixAll = useMutation({
    mutationFn: async () => (await api<{ data: { fixed: number; items: Item[] } }>('/phone-check/fix-formats', { method: 'POST' })).data,
    onSuccess: (d) => { qc.setQueryData(['phone-check'], d.items); toast(t('pck.fixed', { n: d.fixed })); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const items = q.data ?? [];
  const fixable = items.filter((i) => i.fix !== null);
  const invalid = items.filter((i) => i.fix === null);
  return (
    <div className="sw-in">
      <PageHeader title={t('pck.title')} lead={t('pck.lead')} />
      {q.isLoading ? <Skeleton className="h-64" /> : items.length === 0 ? <Card className="p-6 text-[14px] text-ink">{t('pck.none')}</Card> : (
        <div className="space-y-6">
          {fixable.length > 0 && (
            <Card className="p-5">
              <div className="flex flex-wrap items-center gap-3">
                <p className="min-w-0 flex-1 font-semibold text-ink">{t('pck.fixable', { n: fixable.length })}</p>
                <Button onClick={() => fixAll.mutate()} loading={fixAll.isPending}>{t('pck.fixAll')}</Button>
              </div>
              <ul className="mt-3 divide-y divide-line text-[14px]">
                {fixable.map((i) => (
                  <li key={`${i.type}-${i.id}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                    <Badge tone="neutral">{t(`pck.t.${i.type}` as MessageKey)}</Badge><span className="font-semibold text-ink">{i.name}</span>
                    <span className="text-muted">{i.phone} → <span className="font-semibold text-ink">{i.fix}</span></span>
                  </li>
                ))}
              </ul>
            </Card>
          )}
          {invalid.length > 0 && (
            <Card className="p-5">
              <p className="font-semibold text-ink">{t('pck.invalid', { n: invalid.length })}</p>
              <ul className="mt-3 divide-y divide-line">{invalid.map((i) => <Fix key={`${i.type}-${i.id}`} item={i} />)}</ul>
            </Card>
          )}
        </div>
      )}
    </div>
  );
}

function Fix({ item }: { item: Item }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [value, setValue] = useState('');
  const [error, setError] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: async () => (await api<{ data: { phone: string } }>(`/phone-check/${item.type}/${item.id}`, { method: 'PUT', body: { phone: value } })).data,
    onSuccess: () => { qc.setQueryData<Item[]>(['phone-check'], (old) => (old ?? []).filter((x) => !(x.type === item.type && x.id === item.id))); toast(t('pck.saved')); },
    onError: (e) => setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error')),
  });
  const id = `fix-${item.type}-${item.id}`;
  return (
    <li className="grid gap-2 py-3 sm:grid-cols-[1fr_auto] sm:items-end">
      <div className="min-w-0">
        <p className="flex flex-wrap items-center gap-2 text-[14px]"><Badge tone="neutral">{t(`pck.t.${item.type}` as MessageKey)}</Badge><span className="font-semibold text-ink">{item.name}</span><span className="text-muted">{item.phone}</span></p>
        <label htmlFor={id} className="mt-2 block text-[13px] font-semibold text-ink">{t('pck.correct')}</label>
        <input id={id} type="tel" inputMode="tel" autoComplete="off" value={value} onChange={(e) => { setValue(e.target.value); setError(null); }} placeholder="+27 82 123 4567"
          aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-e` : undefined}
          className="mt-1 h-11 w-full max-w-sm rounded-lg border-[1.5px] border-line bg-surface px-3 text-[15px] text-ink focus:border-brand focus:outline-none" />
        {error && <p id={`${id}-e`} role="alert" className="mt-1 text-[13px] font-semibold text-[#B42318]">{error}</p>}
      </div>
      <Button variant="secondary" onClick={() => save.mutate()} loading={save.isPending} disabled={value.trim().length < 6}>{t('pck.save')}</Button>
    </li>
  );
}
