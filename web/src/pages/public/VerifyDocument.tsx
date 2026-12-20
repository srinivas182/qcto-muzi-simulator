import { useEffect, useState } from 'react';
import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, FileSearch, FileX2, SearchX } from 'lucide-react';
import { Card, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Sig = { role: string; at: string | null; line: string | null; map: string | null };
type Check = { number: string; title: string; academy: string; issued_on: string; status: 'valid' | 'withdrawn'; withdrawn_on: string | null; signatures?: Sig[]; full?: boolean };

/**
 * SF-3a: the page behind each document's QR code. Anyone (a SETA verifier, an employer) can check a letter or
 * statement is genuine. It shows the document type, number, academy and date only — never the learner's details.
 */
export default function VerifyDocument() {
  const { code = '' } = useParams();
  const { t, needStaff, locale } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const q = useQuery({ queryKey: ['verify', code], retry: false, queryFn: async () => (await api<{ data: Check }>(`/verify/${encodeURIComponent(code)}`)).data });
  const date = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'long', year: 'numeric' });
  const d = q.data;
  return (
    <main className="mx-auto w-full max-w-lg flex-1 px-4 py-12">
      <h1 className="text-[24px] font-bold tracking-tight text-ink">{t('vfy.title')}</h1>
      <p className="mt-1 text-[15px] text-muted">{t('vfy.lead')}</p>
      <Card className="mt-6 p-6" role="region" aria-label={t('vfy.result')}>
        {q.isPending ? <Skeleton className="h-32" /> : !d ? (
          <div className="flex items-start gap-3"><SearchX className="mt-0.5 size-6 shrink-0 text-muted" aria-hidden /><div><p className="text-[16px] font-bold text-ink">{t('vfy.notFound')}</p><p className="mt-1 text-[14px] text-muted">{t('vfy.notFoundHint')}</p></div></div>
        ) : (
          <>
            <div className="flex items-start gap-3">
              {d.status === 'valid'
                ? <CheckCircle2 className="mt-0.5 size-7 shrink-0 text-[#1F7A4D]" aria-hidden />
                : <FileX2 className="mt-0.5 size-7 shrink-0 text-[#B42318]" aria-hidden />}
              <div>
                <p className="text-[18px] font-bold text-ink">{t(d.status === 'valid' ? 'vfy.valid' : 'vfy.withdrawn')}</p>
                {d.status === 'withdrawn' && d.withdrawn_on && <p className="text-[14px] text-muted">{t('vfy.withdrawnOn', { date: date(d.withdrawn_on) })}</p>}
              </div>
            </div>
            <dl className="mt-5 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-[14px]">
              <dt className="text-muted">{t('vfy.document')}</dt><dd className="font-semibold text-ink">{d.title}</dd>
              <dt className="text-muted">{t('vfy.number')}</dt><dd className="font-semibold tabular-nums text-ink">{d.number}</dd>
              <dt className="text-muted">{t('vfy.academy')}</dt><dd className="text-ink">{d.academy}</dd>
              <dt className="text-muted">{t('vfy.issued')}</dt><dd className="text-ink">{date(d.issued_on)}</dd>
            </dl>
            {(d.signatures ?? []).length > 0 && (
              <section className="mt-5 border-t border-line pt-4" aria-label={t('vfy.signatures')}>
                <h2 className="text-[14px] font-bold text-ink">{t('vfy.signatures')}</h2>
                <ul className="mt-2 space-y-2 text-[13px]">
                  {(d.signatures ?? []).map((g, i) => (
                    <li key={i} className="rounded-lg bg-surface-2 p-2.5">
                      <p className="font-semibold text-ink">{t('vfy.signedAt', { role: g.role, at: g.at ?? '—' })}</p>
                      {g.line && <p className="mt-0.5 text-muted">{g.line}</p>}
                      {g.map && <a href={g.map} target="_blank" rel="noopener noreferrer" className="mt-1 inline-block font-semibold text-brand underline">{t('vfy.map')}</a>}
                    </li>
                  ))}
                </ul>
                {d.full && <p className="mt-2 text-[12px] text-muted">{t('vfy.staffNote')}</p>}
              </section>
            )}
            <CheckCopy code={code} />
            <p className="mt-5 text-[13px] text-muted">{t('vfy.compare')}</p>
          </>
        )}
      </Card>
    </main>
  );
}

/** 5c-S: anyone can check that a PDF they were given is exactly the document that was signed (its fingerprint). */
function CheckCopy({ code }: { code: string }) {
  const { t } = useI18n();
  const [result, setResult] = useState<boolean | null | undefined>(undefined);
  const [busy, setBusy] = useState(false);
  const pick = async (f: File | undefined) => {
    if (!f) return;
    setBusy(true);
    const body = new FormData();
    body.append('file', f);
    try { setResult((await api<{ data: { matches: boolean | null } }>(`/verify/${encodeURIComponent(code)}/file`, { method: 'POST', body })).data.matches); } catch { setResult(undefined); }
    setBusy(false);
  };
  return (
    <section className="mt-5 border-t border-line pt-4" aria-label={t('vfy.checkCopy')}>
      <h2 className="text-[14px] font-bold text-ink">{t('vfy.checkCopy')}</h2>
      <p className="mt-0.5 text-[13px] text-muted">{t('vfy.checkCopyHint')}</p>
      <label className="mt-2 inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-line px-4 text-[14px] font-semibold text-ink hover:bg-surface-2">
        <FileSearch className="size-4" aria-hidden />{t('vfy.checkCopy')}
        <input type="file" accept="application/pdf" className="sr-only" disabled={busy} onChange={(e) => void pick(e.target.files?.[0])} />
      </label>
      {result === true && <p role="status" className="mt-2 flex items-center gap-1.5 text-[14px] font-semibold text-[#1F7A4D]"><CheckCircle2 className="size-4" />{t('vfy.matches')}</p>}
      {result === false && <p role="alert" className="mt-2 flex items-center gap-1.5 text-[14px] font-semibold text-[#B42318]"><FileX2 className="size-4" />{t('vfy.changed')}</p>}
      {result === null && <p className="mt-2 text-[13px] text-muted">{t('vfy.noPrint')}</p>}
    </section>
  );
}
