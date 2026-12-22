import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ShieldCheck } from 'lucide-react';
import { Card, Skeleton, Switch, useToast } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Data = { server: boolean; on: boolean; changed: { by: string | null; at: string | null } | null };

/**
 * OPS-1: HQ → Settings → Sign-in codes. While the server has a test code, every one-time code is the same and none is
 * sent; HQ turns that off here (no server access needed) before real learners sign in.
 */
export function TestCodesCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-test-codes'], queryFn: async () => (await api<{ data: Data }>('/platform/settings/test-codes')).data });
  const save = useMutation({
    mutationFn: async (on: boolean) => (await api<{ data: Data }>('/platform/settings/test-codes', { method: 'PUT', body: { on } })).data,
    onSuccess: (d) => { qc.setQueryData(['settings-test-codes'], d); toast(t('set.codes.saved')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const d = q.data;
  return (
    <Card id="codes" className="scroll-mt-24 max-w-4xl p-5" role="region" aria-label={t('set.codes.title')}>
      <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><ShieldCheck className="size-4 text-brand" aria-hidden />{t('set.codes.title')}</h2>
      <p className="mt-1 text-[13px] text-muted">{t('set.codes.lead')}</p>
      {!d ? <Skeleton className="mt-4 h-24 rounded-xl" /> : !d.server ? <p className="mt-4 text-[14px] text-ink">{t('set.codes.noServer')}</p> : (
        <div className="mt-4 space-y-3">
          <p role="status" className={d.on ? 'rounded-xl bg-[#FCEFDF] px-4 py-3 text-[14px] font-semibold text-[#7A4A12]' : 'rounded-xl bg-[#E8F7EF] px-4 py-3 text-[14px] font-semibold text-[#0E7C66]'}>
            {t(d.on ? 'set.codes.onNow' : 'set.codes.offNow')}
          </p>
          <div className="flex items-center gap-3"><Switch checked={d.on} onChange={(v) => save.mutate(v)} label={t('set.codes.use')} disabled={save.isPending} /><span className="text-[14px] font-semibold text-ink">{t('set.codes.use')}</span></div>
          {d.on && <p className="text-[13px] text-muted">{t('set.codes.check')}</p>}
        </div>
      )}
    </Card>
  );
}
