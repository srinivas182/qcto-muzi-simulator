import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CheckCircle2, Download } from 'lucide-react';
import { Button, Card, Field, Skeleton, useToast } from '../../components/ui';
import { api, API_BASE, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';
import { signingLocation } from '../../lib/signingLocation';

type View = { status: 'pending' | 'learner_signed' | 'complete'; programme: string; full_name: string; items: string[]; learner_signed_at: string | null; staff_signed_at: string | null };

/**
 * SF-3c: the learner reads each induction item, ticks it to confirm it was covered, and signs by typing their full
 * name. The academy countersigns; the signed checklist can then be downloaded.
 */
export default function Induction() {
  const { eid = '' } = useParams();
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['learn-induction', eid];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: View }>(`/learn/enrolments/${eid}/induction`)).data });
  const [ticks, setTicks] = useState<Record<number, boolean>>({});
  const [name, setName] = useState('');
  const sign = useMutation({
    mutationFn: async (v: View) => (await api<{ data: View }>(`/learn/enrolments/${eid}/induction`, { method: 'POST', body: { ticks: v.items.map((_, i) => ticks[i] === true), name, ...(await signingLocation()) } })).data, // 5c-S
    onSuccess: (d) => { qc.setQueryData(key, d); void qc.invalidateQueries({ queryKey: ['learn-inductions'] }); toast(t('ind.signed')); }, // OB-5b: the page then offers Home and the download
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const v = q.data;
  const allTicked = v ? v.items.every((_, i) => ticks[i] === true) : false;
  // OB-5b: the typed name must match the learner profile (the server checks it too); say so before they tap Sign.
  const norm = (s: string) => s.trim().toLowerCase().replace(/\s+/g, ' ');
  const matches = v ? norm(name) === norm(v.full_name) : false;
  return (
    <div className="sw-in mx-auto max-w-2xl">
      <Link to="/learn" className="inline-flex items-center gap-1.5 text-[14px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('ind.back')}</Link>
      <h1 className="mt-3 text-[26px] font-bold tracking-tight text-ink">{t('ind.title')}</h1>
      {!v ? <Skeleton className="mt-4 h-80" /> : (
        <>
          <p className="mt-1 text-[15px] text-muted">{v.programme}</p>
          {v.status === 'pending' ? (
            <Card className="mt-5 p-5">
              <p className="text-[14px] text-muted">{t('ind.lead')}</p>
              <ul className="mt-4 space-y-2.5">
                {v.items.map((item, i) => (
                  <li key={i}>
                    <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 text-[14px] text-ink has-[:checked]:border-brand/50 has-[:checked]:bg-brand-soft">
                      <input type="checkbox" className="mt-0.5 size-4 shrink-0" checked={ticks[i] === true} onChange={(e) => setTicks({ ...ticks, [i]: e.target.checked })} />
                      <span>{item}</span>
                    </label>
                  </li>
                ))}
              </ul>
              <div className="mt-5 space-y-3 border-t border-line pt-4">
                <Field label={t('ind.name')} hint={t('ind.nameHint', { name: v.full_name })} error={name.trim().length >= 3 && !matches ? t('ind.nameMismatch', { name: v.full_name }) : undefined} value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" />
                <Button loading={sign.isPending} disabled={!allTicked || !matches} onClick={() => sign.mutate(v)}>{t('ind.sign')}</Button>
                {!allTicked && <p className="text-[13px] text-muted">{t('ind.tickAll')}</p>}
              </div>
            </Card>
          ) : (
            <Card className="mt-5 p-5" role="status">
              <p className="flex items-center gap-2 text-[16px] font-bold text-ink"><CheckCircle2 className="size-5 text-[#1F7A4D]" aria-hidden />{t(v.status === 'complete' ? 'ind.complete' : 'ind.waiting')}</p>
              {v.learner_signed_at && <p className="mt-1 text-[14px] text-muted">{t('ind.signedOn', { date: new Date(v.learner_signed_at).toLocaleString(intlLocale(locale)) })}</p>}
              <Link to="/learn" className="mr-2 mt-4 inline-flex h-10 items-center gap-2 rounded-xl bg-brand px-4 text-[14px] font-semibold text-white">{t('ind.back')}</Link>
              {v.status === 'complete' ? (
                <a href={`${API_BASE}/enrolments/${eid}/induction.pdf`} className="mt-4 inline-flex h-10 items-center gap-2 rounded-xl border border-line px-4 text-[14px] font-semibold text-ink hover:bg-surface-2"><Download className="size-4" aria-hidden />{t('ind.download')}</a>
              ) : (
                <span aria-disabled="true" title={t('ind.waiting')} className="mt-4 inline-flex h-10 cursor-not-allowed items-center gap-2 rounded-xl border border-line px-4 text-[14px] font-semibold text-muted opacity-60"><Download className="size-4" aria-hidden />{t('ind.download')}</span>
              )}
            </Card>
          )}
        </>
      )}
    </div>
  );
}
