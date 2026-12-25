import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Fingerprint } from 'lucide-react';
import { intlLocale } from '@simuwork/core';
import { Card, Skeleton, Switch, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Counts = { staff: number; set_up: number; not_set_up: number };
type Data = { on: boolean; since: string | null; grace_ends: string | null; grace_days: number; everyone: Counts; hq: Counts; changed: { by: string | null; at: string | null } | null };

/**
 * SEC-1d: HQ → Settings → Two-step sign-in. The go-live switch "Require two-step sign-in for everyone" and how many
 * people have set it up (counts only, across academies).
 */
export function TwoStepCard() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-two-step'], queryFn: async () => (await api<{ data: Data }>('/platform/settings/two-step')).data });
  const save = useMutation({
    mutationFn: async (on: boolean) => (await api<{ data: Data }>('/platform/settings/two-step', { method: 'PUT', body: { on } })).data,
    onSuccess: (d) => { qc.setQueryData(['settings-two-step'], d); void qc.invalidateQueries({ queryKey: ['session'] }); toast(t('set.two.saved')); },
    onError: (e) => toast(e instanceof ApiError ? (e.field('on') ?? e.message) : t('common.error'), 'error'),
  });
  const d = q.data;
  const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intlLocale(locale), { dateStyle: 'medium' }) : '');
  const row = (label: string, c: Counts) => (
    <tr className="border-t border-line">
      <th scope="row" className="py-2 pr-3 text-left font-medium text-ink">{label}</th>
      <td className="py-2 pr-3 tabular-nums">{c.staff}</td>
      <td className="py-2 pr-3 tabular-nums text-[#0E7C66]">{c.set_up}</td>
      <td className="py-2 tabular-nums text-[#8A5A00]">{c.not_set_up}</td>
    </tr>
  );
  return (
    <Card id="two-step" className="scroll-mt-24 max-w-4xl p-5" role="region" aria-label={t('set.two.title')}>
      <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><Fingerprint className="size-4 text-brand" aria-hidden />{t('set.two.title')}</h2>
      <p className="mt-1 text-[13px] text-muted">{t('set.two.lead')}</p>
      {!d ? <Skeleton className="mt-4 h-24 rounded-xl" /> : (
        <div className="mt-4 space-y-4">
          <p role="status" className={d.on ? 'rounded-xl bg-[#E8F7EF] px-4 py-3 text-[14px] font-semibold text-[#0E7C66]' : 'rounded-xl bg-[#FCEFDF] px-4 py-3 text-[14px] font-semibold text-[#7A4A12]'}>
            {d.on ? t('set.two.onNow', { since: day(d.since), until: day(d.grace_ends) }) : t('set.two.offNow')}
          </p>
          <div className="flex items-center gap-3">
            <Switch checked={d.on} onChange={(v) => save.mutate(v)} label={t('set.two.switch')} disabled={save.isPending} />
            <span className="text-[14px] font-semibold text-ink">{t('set.two.switch')}</span>
          </div>
          <ul className="list-disc space-y-1 pl-5 text-[13px] text-muted">
            <li>{t('set.two.ruleStaff', { n: d.grace_days })}</li>
            <li>{t('set.two.ruleNoGrace')}</li>
            <li>{t('set.two.ruleLearners')}</li>
          </ul>
          <div className="overflow-x-auto">
            <table className="w-full max-w-lg text-[14px]">
              <thead><tr className="text-left text-[12px] text-muted"><th className="py-1 pr-3 font-medium">{t('set.two.who')}</th><th className="py-1 pr-3 font-medium">{t('set.two.staff')}</th><th className="py-1 pr-3 font-medium">{t('set.two.setUp')}</th><th className="py-1 font-medium">{t('set.two.notYet')}</th></tr></thead>
              <tbody>{row(t('set.two.everyone'), d.everyone)}{row(t('set.two.hq'), d.hq)}</tbody>
            </table>
          </div>
        </div>
      )}
    </Card>
  );
}
