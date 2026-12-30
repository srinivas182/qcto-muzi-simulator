import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, FileSignature } from 'lucide-react';
import { Button, Card, Field, useToast } from './ui';
import { ApiError } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { intlLocale } from '@simuwork/core';

export type StatementToSign = { workplace_id: string; learner: string; employer: string; confirmed_days: number; confirmed_hours: number; signed_at: string | null; signed_days: number | null; sign_as?: string | null };

/**
 * SF-4b: the workplace mentor signs the learner's Statement of Work Experience by typing their name. It covers the
 * days confirmed so far; when more days are confirmed later, the mentor can sign again.
 */
export function StatementSign({ queryKey, load, sign }: { queryKey: readonly unknown[]; load: () => Promise<StatementToSign[]>; sign: (workplaceId: string, name: string) => Promise<StatementToSign[]> }) {
  const { t, needStaff, locale } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const q = useQuery({ queryKey, queryFn: load });
  if (!q.data || q.data.length === 0) return null;
  return (
    <section aria-label={t('mst.title')} className="space-y-3">
      <h2 className="flex items-center gap-2 text-[17px] font-bold text-ink"><FileSignature className="size-5 text-brand" aria-hidden />{t('mst.title')}</h2>
      {q.data.map((s) => <One key={s.workplace_id} s={s} queryKey={queryKey} sign={sign} locale={locale} />)}
    </section>
  );
}

function One({ s, queryKey, sign, locale }: { s: StatementToSign; queryKey: readonly unknown[]; sign: (workplaceId: string, name: string) => Promise<StatementToSign[]>; locale: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [name, setName] = useState('');
  const [failed, setFailed] = useState<string | null>(null);
  const go = useMutation({
    mutationFn: () => { setFailed(null); return sign(s.workplace_id, name); },
    onSuccess: (list) => { qc.setQueryData(queryKey, list); toast(t('mst.signed')); setName(''); },
    onError: (e) => setFailed(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error')),
  });
  const upToDate = s.signed_at !== null && s.signed_days === s.confirmed_days;
  const hours = Math.round(s.confirmed_hours * 10) / 10;
  return (
    <Card className="space-y-3 p-5">
      <p className="text-[14px] text-ink">{t('mst.covers', { learner: s.learner, employer: s.employer, days: s.confirmed_days, hours })}</p>
      {upToDate ? (
        <p role="status" className="flex items-center gap-2 text-[14px] font-semibold text-[#1F7A4D]"><CheckCircle2 className="size-4" aria-hidden />{t('mst.done', { date: new Date(s.signed_at!).toLocaleDateString(intlLocale(locale)) })}</p>
      ) : (
        <>
          {s.signed_at && <p className="text-[13px] text-muted">{t('mst.again', { n: s.confirmed_days - (s.signed_days ?? 0) })}</p>}
          <p className="text-[13px] text-muted">{t('mst.declare')}</p>
          <Field label={t('mst.name')} value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" />
          {s.sign_as && <p className="text-[13px] text-muted">{t('mst.signAs', { name: s.sign_as })}</p>}
          {failed && <p role="alert" className="text-[13px] text-[#C92A2F]">{failed}</p>}
          <Button loading={go.isPending} disabled={name.trim().length < 3} onClick={() => go.mutate()}>{t('mst.sign')}</Button>
        </>
      )}
    </Card>
  );
}
