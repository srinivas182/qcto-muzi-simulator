import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { MessagesSquare } from 'lucide-react';
import { Card, Switch, useToast } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Settings = { ai_roleplay: { on: boolean; available: boolean; by?: string; at?: string } };

/**
 * Provider setting (Sprint 6.3b): AI customer roleplay. With it on, learners may type their own words in
 * conversation simulators and an AI customer answers. Scripted replies always stay, offline too.
 */
export function RoleplayCard() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['assessment-settings'], queryFn: () => api<{ data: Settings }>('/academy/assessment') });
  const save = useMutation({
    mutationFn: (on: boolean) => api<{ data: Settings }>('/academy/assessment', { method: 'PATCH', body: { ai_roleplay: on } }),
    onSuccess: (r) => { qc.setQueryData(['assessment-settings'], r); toast(t('acad.rp.saved')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const s = q.data?.data.ai_roleplay;
  if (!s) return null;
  return (
    <Card className="mt-6 p-5">
      <div className="flex items-start gap-3">
        <MessagesSquare className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="flex-1">
          <p className="font-semibold text-ink">{t('acad.rp.title')}</p>
          <p className="mt-1 text-[13px] text-muted">{t('acad.rp.lead')}</p>
          <ul className="mt-2 list-disc space-y-1 pl-5 text-[13px] text-ink">
            <li>{t('acad.rp.p1')}</li><li>{t('acad.rp.p2')}</li><li>{t('acad.rp.p3')}</li>
          </ul>
          {s.on && s.by && <p className="mt-2 text-[13px] text-ink">{t('acad.rp.onBy', { name: s.by, date: new Date(s.at ?? '').toLocaleDateString(intlLocale(locale)) })}</p>}
          {!s.available && <p className="mt-2 text-[13px] font-medium text-[#B45309]">{t('acad.rp.noKey')}</p>}
        </div>
        <Switch checked={s.on} disabled={!s.available && !s.on} onChange={(v) => save.mutate(v)} label={t('acad.rp.title')} />
      </div>
    </Card>
  );
}
