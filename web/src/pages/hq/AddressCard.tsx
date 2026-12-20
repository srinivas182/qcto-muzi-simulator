import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { MapPin } from 'lucide-react';
import { Badge, Button, Card, Field, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Data = { photon: boolean; geoapify: string | null; locationiq: string | null; providers: string[] };

/**
 * HQ → Integrations → Address lookup: South African address suggestions while typing (sign-up billing address).
 * Free OpenStreetMap (Photon) is on by default; Geoapify and LocationIQ keys (free tiers) are tried first when added.
 * Keys are write-only: only their last four characters come back.
 */
export function AddressCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-address'], queryFn: async () => (await api<{ data: Data }>('/platform/settings/address')).data });
  const [geo, setGeo] = useState('');
  const [liq, setLiq] = useState('');
  const save = useMutation({
    mutationFn: async (body: Record<string, unknown>) => (await api<{ data: Data }>('/platform/settings/address', { method: 'PUT', body })).data,
    onSuccess: (d) => { qc.setQueryData(['settings-address'], d); setGeo(''); setLiq(''); toast(t('adr.saved')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const d = q.data;
  return (
    <Card id="address" className="scroll-mt-24 max-w-4xl p-5" role="region" aria-label={t('adr.title')}>
      <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><MapPin className="size-4 text-brand" aria-hidden />{t('adr.title')}</h2>
      <p className="mt-1 text-[13px] text-muted">{t('adr.lead')}</p>
      {!d ? <Skeleton className="mt-4 h-32 rounded-xl" /> : (
        <div className="mt-4 space-y-5">
          <p className="text-[13px] text-ink">{d.providers.length > 0 ? t('adr.order', { list: d.providers.map((p) => t(`adr.p.${p}` as 'adr.p.photon')).join(' → ') }) : t('adr.off')}</p>
          <label className="flex items-start gap-2 text-[14px] text-ink">
            <input type="checkbox" className="mt-0.5 size-4" checked={d.photon} onChange={(e) => save.mutate({ photon: e.target.checked })} />
            <span><span className="font-semibold">{t('adr.photon')}</span><span className="block text-[13px] text-muted">{t('adr.photonHint')}</span></span>
          </label>
          {([['geoapify', geo, setGeo], ['locationiq', liq, setLiq]] as const).map(([k, v, set]) => (
            <div key={k} className="flex flex-wrap items-end gap-2">
              <div className="min-w-64 flex-1"><Field type="password" autoComplete="off" label={`${t(`adr.p.${k}` as 'adr.p.photon')} ${t('adr.key')}`} value={v} onChange={(e) => set(e.target.value)} placeholder={d[k] ? `•••• ${d[k]}` : ''} /></div>
              {d[k] && <Badge tone="success">{t('adr.connected')}</Badge>}
              <Button size="sm" disabled={v.trim().length < 16} loading={save.isPending} onClick={() => save.mutate({ [`${k}_key`]: v.trim() })}>{t('adr.save')}</Button>
              {d[k] && <Button size="sm" variant="ghost" onClick={() => save.mutate({ [`${k}_key`]: null })}>{t('adr.remove')}</Button>}
            </div>
          ))}
          <p className="text-[12px] text-muted">{t('adr.privacy')}</p>
        </div>
      )}
    </Card>
  );
}
