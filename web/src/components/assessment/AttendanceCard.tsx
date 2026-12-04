import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Camera, Mail } from 'lucide-react';
import { Card, cx, inputClass, Switch, useToast } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Settings = { selfie: boolean; selfie_days: number; weekly_digest: boolean };

/**
 * Provider setting (Sprint 8): a selfie with the GPS stamp at check-in is on by default; the provider can switch it
 * off, and choose how many days selfies are kept before they are deleted (POPIA).
 */
export function AttendanceCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['attendance-settings'], queryFn: () => api<{ data: Settings }>('/academy/attendance') });
  const save = useMutation({
    mutationFn: (body: Partial<Settings>) => api<{ data: Settings }>('/academy/attendance', { method: 'PATCH', body }),
    onSuccess: (r) => { qc.setQueryData(['attendance-settings'], r); toast(t('acad.at.saved')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const s = q.data?.data;
  if (!s) return null;
  return (
    <Card className="mt-6 p-5">
      <div className="flex items-start gap-3">
        <Camera className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="flex-1">
          <p className="font-semibold text-ink">{t('acad.at.title')}</p>
          <p className="mt-1 text-[13px] text-muted">{t('acad.at.lead')}</p>
          <label className="mt-3 flex items-center gap-2 text-[13px] text-ink">{t('acad.at.days')}
            <select className={cx(inputClass, 'h-9 w-auto')} value={s.selfie_days} onChange={(e) => save.mutate({ selfie_days: Number(e.target.value) })}>
              {[30, 60, 90, 180, 365].map((d) => <option key={d} value={d}>{t('acad.at.daysN', { n: d })}</option>)}
            </select>
          </label>
        </div>
        <Switch checked={s.selfie} onChange={(v) => save.mutate({ selfie: v })} label={t('acad.at.title')} />
      </div>
      <div className="mt-5 flex items-start gap-3 border-t border-line pt-4">
        <Mail className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="flex-1"><p className="font-semibold text-ink">{t('acad.dg.title')}</p><p className="mt-1 text-[13px] text-muted">{t('acad.dg.lead')}</p></div>
        <Switch checked={s.weekly_digest} onChange={(v) => save.mutate({ weekly_digest: v })} label={t('acad.dg.title')} />
      </div>
    </Card>
  );
}
