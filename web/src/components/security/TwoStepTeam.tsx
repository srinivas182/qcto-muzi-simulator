import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Fingerprint, RotateCcw } from 'lucide-react';
import { intlLocale } from '@simuwork/core';
import { Badge, Button, Card, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Counts = { staff: number; set_up: number; not_set_up: number };
export type TwoStepTeamData = { required: boolean; grace_ends: string | null; counts: Counts; waiting: { id: string; name: string }[] };

const key = (prefix: string) => ['two-step-team', prefix];

/** SEC-1d: how many of the team have set up two-step sign-in, and who still has to (Team page, academy or HQ). */
export function TwoStepTeamCard({ prefix = '' }: { prefix?: '' | '/platform' }) {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: key(prefix), queryFn: async () => (await api<{ data: TwoStepTeamData }>(`${prefix}/two-step/team`)).data });
  const d = q.data;
  if (!d) return null;
  const day = d.grace_ends ? new Date(d.grace_ends).toLocaleDateString(intlLocale(locale), { dateStyle: 'medium' }) : '';
  return (
    <Card className="p-5" role="region" aria-label={t('tst.title')}>
      <h2 className="flex items-center gap-2 text-[15px] font-bold text-ink"><Fingerprint className="size-4 text-brand" aria-hidden />{t('tst.title')}</h2>
      <p className="mt-1 text-[13px] text-muted">{d.required ? t('tst.required', { date: day }) : t('tst.notRequired')}</p>
      <p className="mt-3 text-[14px] text-ink" role="status">{t('tst.counts', { set: d.counts.set_up, all: d.counts.staff })}</p>
      {d.waiting.length > 0 && (
        <div className="mt-2">
          <p className="text-[13px] font-semibold text-ink">{t('tst.waiting')}</p>
          <ul className="mt-1 flex flex-wrap gap-1.5">{d.waiting.map((w) => <li key={w.id}><Badge tone="warning">{w.name}</Badge></li>)}</ul>
        </div>
      )}
    </Card>
  );
}

/** SEC-1d: "Reset two-step" for someone who lost their phone. Logged; they set it up again at their next sign-in. */
export function TwoStepResetButton({ id, name, prefix = '' }: { id: string; name: string; prefix?: '' | '/platform' }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const reset = useMutation({
    mutationFn: async () => api(`${prefix}/users/${id}/two-step/reset`, { method: 'POST' }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: key(prefix) }); toast(t('tst.resetDone', { name })); },
    onError: (e) => toast(e instanceof ApiError ? (e.field('user') ?? e.message) : t('common.error'), 'error'),
  });
  return (
    <Button size="sm" variant="ghost" icon={<RotateCcw className="size-3.5" />} aria-label={t('tst.resetFor', { name })} loading={reset.isPending}
      onClick={() => { if (window.confirm(t('tst.resetConfirm', { name }))) reset.mutate(); }}>{t('tst.reset')}</Button>
  );
}
