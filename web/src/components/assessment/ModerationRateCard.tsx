import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Gavel } from 'lucide-react';
import { Card, cx, inputClass, useToast } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** Provider setting: what share of competent judgements is moderated, on top of the automatic rules (Sprint 5.4). */
export function ModerationRateCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['assessment-settings'], queryFn: () => api<{ data: { moderation_rate?: number } }>('/academy/assessment') });
  const save = useMutation({
    mutationFn: (rate: number) => api('/academy/moderation', { method: 'PUT', body: { rate } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['assessment-settings'] }); toast(t('acad.cam.saved')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const rate = q.data?.data.moderation_rate;
  if (rate === undefined) return null;
  return (
    <Card className="mt-6 flex flex-wrap items-start gap-3 p-5">
      <Gavel className="mt-0.5 size-5 shrink-0 text-brand" />
      <div className="min-w-0 flex-1"><p className="font-semibold text-ink">{t('mo.rate.title')}</p><p className="mt-1 text-[13px] text-muted">{t('mo.rate.lead')}</p></div>
      <select aria-label={t('mo.rate.title')} className={cx(inputClass, 'h-10 w-32')} value={rate} onChange={(e) => save.mutate(Number(e.target.value))}>
        {[5, 10, 20, 25, 50, 100].map((n) => <option key={n} value={n}>{n}%</option>)}
      </select>
    </Card>
  );
}
