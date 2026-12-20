import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CircleCheck, Hourglass, Smartphone } from 'lucide-react';
import { intlLocale, type AttendancePhone } from '@simuwork/core';
import { Badge, Button, Card, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { browserId, newKey, phoneKeysSupported, savedPhone, savePhone } from '../../lib/phoneKey';
import { signingLocation } from '../../lib/signingLocation';

/**
 * 5c-4: register this phone for check-in. The phone makes a key that never leaves it; the facilitator approves the
 * phone in person (at induction, or when a learner gets a new phone). From then on, scanning the class screen is
 * enough: no sign-in, no photo.
 */
export function CheckInPhone({ highlight = false }: { highlight?: boolean }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const ref = useRef<HTMLDivElement>(null);
  const q = useQuery({ queryKey: ['my-phone'], queryFn: () => api<{ data: { active: AttendancePhone | null; pending: AttendancePhone | null } }>('/learn/attendance/phone') });
  const [local, setLocal] = useState<string | null | undefined>(undefined);
  useEffect(() => { void savedPhone().then((p) => setLocal(p?.deviceId ?? null)); }, []);
  useEffect(() => { if (highlight && ref.current) ref.current.scrollIntoView?.({ block: 'center' }); }, [highlight, q.data]);
  const register = useMutation({
    mutationFn: async () => {
      const { keys, publicKey } = await newKey();
      const where = await signingLocation();
      const r = await api<{ data: AttendancePhone }>('/learn/attendance/phone', { method: 'POST', body: { public_key: publicKey, browser_id: browserId(), ...where } });
      await savePhone({ deviceId: r.data.id, keys });
      return r.data.id;
    },
    onSuccess: (id) => { setLocal(id); toast(t('ph.sent')); void qc.invalidateQueries({ queryKey: ['my-phone'] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('ph.cantKeep'), 'error'),
  });
  const d = q.data?.data;
  if (!d || local === undefined) return null;
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  const thisActive = !!d.active && d.active.id === local;
  const thisPending = !!d.pending && d.pending.id === local;
  const supported = phoneKeysSupported();
  return (
    <div ref={ref}>
      <Card className={`space-y-3 p-5 ${highlight && !thisActive ? 'ring-2 ring-brand' : ''}`} role="region" aria-label={t('ph.title')}>
        <div className="flex items-start gap-3">
          <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand"><Smartphone className="size-5" aria-hidden /></span>
          <div className="min-w-0 flex-1">
            <h2 className="text-[16px] font-bold text-ink">{t('ph.title')}</h2>
            <p className="text-[13px] text-muted">{t('ph.lead')}</p>
          </div>
          {thisActive ? <Badge tone="success"><CircleCheck className="size-3" />{t('ph.ready')}</Badge> : thisPending ? <Badge tone="warning"><Hourglass className="size-3" />{t('ph.waiting')}</Badge> : null}
        </div>
        {thisActive ? <p className="text-[14px] text-ink">{t('ph.isThis', { date: date(d.active!.at) })}</p>
          : thisPending ? <p className="rounded-xl bg-[#FFF7E6] px-3 py-2 text-[14px] text-[#7A4B00]">{t('ph.pendingHint')}</p>
          : (
            <>
              {d.active && <p className="text-[14px] text-ink">{t('ph.other', { label: d.active.label ?? t('ph.aPhone'), date: date(d.active.at) })}</p>}
              {!supported ? <p className="text-[14px] text-[#B42318]">{t('ph.unsupported')}</p> : (
                <Button className="w-full" size="lg" loading={register.isPending} onClick={() => register.mutate()}>{t(d.active ? 'ph.registerNew' : 'ph.register')}</Button>
              )}
              <p className="text-[12px] text-muted">{t('ph.how')}</p>
            </>
          )}
      </Card>
    </div>
  );
}
