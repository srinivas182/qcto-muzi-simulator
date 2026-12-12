import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Sparkles } from 'lucide-react';
import { Card, Switch, useToast } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Settings = { assistant: { on: boolean; available: boolean } };

/** J3a provider setting: the Ask assistant is on for staff and learners unless the provider switches it off. */
export function AssistantCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['assessment-settings'], queryFn: () => api<{ data: Settings }>('/academy/assessment') });
  const save = useMutation({
    mutationFn: (on: boolean) => api<{ data: Settings }>('/academy/assessment', { method: 'PATCH', body: { assistant: on } }),
    onSuccess: (r) => { qc.setQueryData(['assessment-settings'], r); void qc.invalidateQueries({ queryKey: ['ask-status'] }); toast(t('acad.rp.saved')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const s = q.data?.data.assistant;
  if (!s) return null;
  return (
    <Card className="mt-6 p-5">
      <div className="flex items-start gap-3">
        <Sparkles className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="flex-1">
          <p className="font-semibold text-ink">{t('ask.card.title')}</p>
          <p className="mt-1 text-[13px] text-muted">{t('ask.card.lead')}</p>
          <p className="mt-1 text-[13px] text-muted">{t('ask.private')}</p>
          {!s.available && <p className="mt-2 text-[13px] font-medium text-[#B45309]">{t('ask.card.needsKey')}</p>}
        </div>
        <Switch checked={s.on} onChange={(v) => save.mutate(v)} label={t('ask.card.title')} />
      </div>
    </Card>
  );
}
