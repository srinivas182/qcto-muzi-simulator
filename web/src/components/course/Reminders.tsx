import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BellRing } from 'lucide-react';
import type { LearnHomeData } from '@simuwork/core';
import { Card, Switch } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** Gentle reminders after a quiet week: on by default, the learner can turn them off. */
export function Reminders({ className = 'mt-4' }: { className?: string }) {
  const { t } = useI18n();
  const qc = useQueryClient();
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const set = useMutation({ mutationFn: (on: boolean) => api('/learn/me/reminders', { method: 'PATCH', body: { on } }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['learn-home'] }) });
  const on = set.isPending ? set.variables : home.data?.data.learner?.reminders ?? true;
  if (!home.data?.data.learner) return null;
  return (
    <Card className={`${className} flex items-center gap-4 p-5`}>
      <BellRing className="size-5 shrink-0 text-brand" />
      <div className="flex-1"><p className="font-semibold text-ink">{t('jr.reminders')}</p><p className="text-[13px] text-muted">{t('jr.remindersLead')}</p></div>
      <Switch checked={on} onChange={(v) => set.mutate(v)} label={t('jr.reminders')} />
    </Card>
  );
}
