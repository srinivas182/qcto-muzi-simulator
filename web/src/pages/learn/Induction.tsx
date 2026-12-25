import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CheckCircle2, Download } from 'lucide-react';
import { Button, Card, cx, Field, Skeleton, useToast } from '../../components/ui';
import { api, API_BASE, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';
import { signingLocation } from '../../lib/signingLocation';
import { CheckInPhone } from '../../components/learn/CheckInPhone';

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
  const q = useQuery({ queryKey: key, retry: false, queryFn: async () => (await api<{ data: View }>(`/learn/enrolments/${eid}/induction`)).data });
  const [ticks, setTicks] = useState<Record<number, boolean>>({});
  const [name, setName] = useState('');
  const [gap, setGap] = useState<number | null>(null);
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
      {/* OB-17 (Varad #5): a link to another learner's checklist (or one that no longer exists) says so, instead of loading forever. */}
      {q.isError ? (
        <Card className="mt-4 p-5" role="alert">
          <p className="font-semibold text-ink">{t('nph.indNotFound')}</p>
          <p className="mt-1 text-[14px] text-muted">{t('nph.indNotFoundBody')}</p>
          <Link to="/learn/documents" className="mt-3 inline-block text-[14px] font-semibold text-brand hover:underline">{t('nav.learn.documents')}</Link>
        </Card>
      ) : !v ? <Skeleton className="mt-4 h-80" /> : (
        <>
          <p className="mt-1 text-[15px] text-muted">{v.programme}</p>
          {v.status === 'pending' ? (
            <Card className="mt-5 p-5">
              {/* 5c-3 (Srini: "make it professional"): what induction is, progress, large tick cards, and "not covered yet". */}
              <p className="text-[14px] text-muted">{t('ind.what')}</p>
              {(() => { const n = v.items.filter((_, i) => ticks[i] === true).length; const pct = Math.round((100 * n) / Math.max(1, v.items.length)); return (
                <div className="mt-4">
                  <p className="text-[13px] font-semibold text-ink">{t('ind.progress', { n, total: v.items.length })}</p>
                  <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('ind.progress', { n, total: v.items.length })}>
                    <div className="h-full rounded-full bg-[#0B7A5C] transition-[width]" style={{ width: `${pct}%` }} />
                  </div>
                </div>
              ); })()}
              <ul className="mt-4 space-y-2.5">
                {v.items.map((item, i) => (
                  <li key={i}>
                    <label className={cx('flex cursor-pointer items-start gap-3 rounded-xl border-2 p-3.5 text-[14px] text-ink transition-colors', ticks[i] ? 'border-[#0B7A5C]/50 bg-[#E7F6F0]' : 'border-line hover:border-brand/40')}>
                      <input type="checkbox" className="sr-only" checked={ticks[i] === true} onChange={(e) => setTicks({ ...ticks, [i]: e.target.checked })} />
                      <span aria-hidden className={cx('mt-0.5 grid size-6 shrink-0 place-items-center rounded-full border-2', ticks[i] ? 'border-[#0B7A5C] bg-[#0B7A5C] text-white' : 'border-line text-transparent')}><CheckCircle2 className="size-4" /></span>
                      <span className="flex-1">{item}</span>
                    </label>
                    {!ticks[i] && (
                      <button type="button" onClick={() => setGap(gap === i ? null : i)} className="ml-12 mt-1 text-[12px] font-semibold text-muted underline hover:text-ink">{t('ind.notCovered')}</button>
                    )}
                    {gap === i && !ticks[i] && <p role="status" className="ml-12 mt-1 rounded-lg bg-[#FFF4E0] px-3 py-2 text-[12px] text-[#8A5A00]">{t('ind.notCoveredHint')}</p>}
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
          {/* 5c-4: register the phone for check-in while the facilitator is there to approve it */}
          <CheckInPhone />
        </>
      )}
    </div>
  );
}
