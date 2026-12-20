import { useEffect } from 'react';
import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, FileX2, SearchX } from 'lucide-react';
import { Card, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Check = { number: string; title: string; academy: string; issued_on: string; status: 'valid' | 'withdrawn'; withdrawn_on: string | null };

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
            <p className="mt-5 text-[13px] text-muted">{t('vfy.compare')}</p>
          </>
        )}
      </Card>
    </main>
  );
}
