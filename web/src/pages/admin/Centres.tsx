import { lazy, Suspense, useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Building2, LocateFixed, Mail, MapPin, Pencil, Phone, Plus } from 'lucide-react';
import { AddressInput } from '../../components/AddressInput';
import { Button, Card, Drawer, Field, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core';

type Centre = { id: string; name: string; code: string | null; address: string | null; phone: string | null; email: string | null; geofence_radius_m: number;
  plan_until: string | null; latitude?: number | null; longitude?: number | null; staff: number; classes: number; learners: number; seats: number };
export type CentresData = { centres: Centre[]; all_centre_staff: number };

const KEY = ['academy-centres'] as const;
const CentreMap = lazy(() => import('../../components/CentreMap')); // Leaflet loads only when a centre is edited

/**
 * The academy's training centres: where each one is and how to reach it (printed on its letters and certificates),
 * the attendance check-in radius, and what runs there. Adding a centre is a purchase, so it opens Plan & seats.
 */
export default function Centres() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: CentresData }>('/centres/directory')).data });
  const [edit, setEdit] = useState<Centre | null>(null);
  const d = q.data;
  return (
    <div className="sw-in">
      <PageHeader title={t('cen.title')} lead={t('cen.lead')} actions={<Link to="/admin/licences" className="inline-flex h-10 items-center gap-2 rounded-xl bg-brand px-4 text-[14px] font-semibold text-white hover:brightness-110"><Plus className="size-4" aria-hidden />{t('cen.add')}</Link>} />
      {!d ? <Skeleton className="h-48 rounded-2xl" /> : (
        <>
          <p className="mb-4 text-[13px] text-muted">{t('cen.addHint')} {d.all_centre_staff > 0 && t('cen.allStaff', { n: d.all_centre_staff })}</p>
          <div className="grid gap-4 md:grid-cols-2">
            {d.centres.map((c) => (
              <Card key={c.id} className="p-5" role="region" aria-label={c.name}>
                <div className="flex items-start justify-between gap-3">
                  <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><Building2 className="size-4 text-brand" aria-hidden />{c.name}</h2>
                  <Button size="sm" variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEdit(c)} aria-label={t('cen.editLabel', { name: c.name })}>{t('cen.edit')}</Button>
                </div>
                <ul className="mt-2 space-y-1 text-[13px] text-muted">
                  <li className="flex items-center gap-2"><MapPin className="size-3.5" aria-hidden />{c.address ?? t('cen.noAddress')}</li>
                  <li className="flex items-center gap-2"><Phone className="size-3.5" aria-hidden />{c.phone ?? '–'}</li>
                  <li className="flex items-center gap-2"><Mail className="size-3.5" aria-hidden />{c.email ?? '–'}</li>
                </ul>
                <dl className="mt-3 grid grid-cols-4 gap-2 text-center">
                  {([['staff', c.staff], ['classes', c.classes], ['learners', c.learners], ['seats', c.seats]] as const).map(([k, n]) => (
                    <div key={k} className="rounded-lg bg-surface-2 px-2 py-2"><dt className="text-[11px] text-muted">{t(`cen.n.${k}` as MessageKey)}</dt><dd className="text-[16px] font-bold text-ink">{n}</dd></div>
                  ))}
                </dl>
                <p className="mt-3 text-[12px] text-muted">{t('cen.radius', { m: c.geofence_radius_m })}{c.plan_until ? ` · ${t('cen.planUntil', { date: c.plan_until })}` : ''}</p>
              </Card>
            ))}
          </div>
        </>
      )}
      {edit && <CentreDrawer centre={edit} onClose={() => setEdit(null)} />}
    </div>
  );
}

function CentreDrawer({ centre, onClose }: { centre: Centre; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [f, setF] = useState({ name: centre.name, address: centre.address ?? '', phone: centre.phone ?? '', email: centre.email ?? '', geofence_radius_m: String(centre.geofence_radius_m) });
  const [pt, setPt] = useState<{ lat: number | null; lng: number | null }>({ lat: centre.latitude ?? null, lng: centre.longitude ?? null });
  const [locating, setLocating] = useState(false);
  const here = () => {
    if (!navigator.geolocation) { toast(t('cen.noGeo'), 'error'); return; }
    setLocating(true);
    navigator.geolocation.getCurrentPosition((p) => { setPt({ lat: p.coords.latitude, lng: p.coords.longitude }); setLocating(false); },
      () => { setLocating(false); toast(t('cen.noGeo'), 'error'); }, { enableHighAccuracy: true, timeout: 15000 });
  };
  const save = useMutation({
    mutationFn: async () => (await api<{ data: CentresData }>(`/centres/${centre.id}`, { method: 'PATCH', body: { ...f, geofence_radius_m: Number(f.geofence_radius_m) || null,
      ...(pt.lat !== null && pt.lng !== null ? { latitude: Number(pt.lat.toFixed(6)), longitude: Number(pt.lng.toFixed(6)) } : {}) } })).data,
    onSuccess: (d) => { qc.setQueryData(KEY, d); toast(t('cen.saved')); onClose(); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  return (
    <Drawer open onClose={onClose} title={centre.name} subtitle={t('cen.editHint')}
      footer={<Button loading={save.isPending} disabled={f.name.trim().length < 2} onClick={() => save.mutate()}>{t('cen.save')}</Button>}>
      <div className="space-y-4">
        <Field label={t('cen.f.name')} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} />
        <AddressInput label={t('cen.f.address')} lookup hint={t('cen.f.addressHint')} value={f.address} onChange={(v) => setF({ ...f, address: v })}
          onPick={(a) => { setF({ ...f, address: a.label }); if (a.lat != null && a.lng != null) setPt({ lat: a.lat, lng: a.lng }); }} />
        <div>
          <div className="mb-1.5 flex items-center justify-between gap-2">
            <span className="text-[13px] font-semibold text-ink">{t('cen.f.map')}</span>
            <Button size="sm" variant="ghost" icon={<LocateFixed className="size-4" />} loading={locating} onClick={here}>{t('cen.here')}</Button>
          </div>
          <Suspense fallback={<Skeleton className="h-64 rounded-xl" />}>
            <CentreMap lat={pt.lat} lng={pt.lng} radius={Number(f.geofence_radius_m) || 150} label={t('cen.f.map')} onMove={(lat, lng) => setPt({ lat, lng })} />
          </Suspense>
          <p className="mt-1.5 text-[12px] text-muted">{pt.lat !== null ? t('cen.f.mapSet', { lat: pt.lat.toFixed(5), lng: pt.lng!.toFixed(5) }) : t('cen.f.mapHint')}</p>
        </div>
        <Field label={t('cen.f.phone')} type="tel" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} />
        <Field label={t('cen.f.email')} type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} />
        <Field label={t('cen.f.radius')} hint={t('cen.f.radiusHint')} inputMode="numeric" value={f.geofence_radius_m} onChange={(e) => setF({ ...f, geofence_radius_m: e.target.value.replace(/\D/g, '') })} />
      </div>
    </Drawer>
  );
}
