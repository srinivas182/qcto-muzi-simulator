import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Download, FileText, PenLine } from 'lucide-react';
import { Button, Card, Skeleton, useToast } from '../../components/ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core';
import { intlLocale } from '@simuwork/core';

export type WalletDoc = { key: 'letter' | 'induction' | 'work_experience' | 'sor'; state: 'ready' | 'waiting' | 'to_sign' | 'withdrawn'; url: string | null; sign?: string | null;
  number?: string; issued_at?: string | null; days?: number; mentor_signed?: boolean };
export type WalletRow = { enrolment_id: string; programme: string; class: string; status: string; documents: WalletDoc[] };

/** SF-4e-2: the learner's own documents from the academy, class by class, ready to download. */
export default function Documents() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const q = useQuery({ queryKey: ['learn-documents'], queryFn: async () => (await api<{ data: WalletRow[] }>('/learn/documents')).data });
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  return (
    <div className="sw-in mx-auto max-w-2xl">
      <Link to="/learn" className="inline-flex items-center gap-1.5 text-[14px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('wal.back')}</Link>
      <h1 className="mt-3 text-[26px] font-bold tracking-tight text-ink">{t('wal.title')}</h1>
      <p className="mt-1 text-[15px] text-muted">{t('wal.lead')}</p>
      {!q.data ? <Skeleton className="mt-5 h-64" /> : q.data.length === 0 ? <Card className="mt-5 p-5 text-[14px] text-muted">{t('wal.empty')}</Card> : q.data.map((r) => (
        <Card key={r.enrolment_id} className="mt-5 p-5" role="region" aria-label={`${r.programme} · ${r.class}`}>
          <h2 className="text-[16px] font-bold text-ink">{r.programme}</h2>
          <p className="text-[13px] text-muted">{r.class}</p>
          <ul className="mt-3 divide-y divide-line">
            {r.documents.map((d) => (
              <li key={d.key} className="flex items-start gap-3 py-3" aria-label={t(`wal.d.${d.key}` as MessageKey)}>
                <FileText className={`mt-0.5 size-5 shrink-0 ${d.state === 'ready' ? 'text-brand' : 'text-muted'}`} aria-hidden />
                <div className="min-w-0 flex-1">
                  <p className="text-[14px] font-semibold text-ink">{t(`wal.d.${d.key}` as MessageKey)}</p>
                  <p className="text-[12px] text-muted">
                    {d.state === 'ready' ? [d.number, d.issued_at ? date(d.issued_at) : null].filter(Boolean).join(' · ') || t('wal.s.ready') : t(`wal.s.${d.state}` as MessageKey)}
                  </p>
                  {d.key === 'work_experience' && d.days !== undefined && (
                    <p className="text-[12px] text-muted">{t('wal.days', { n: d.days })} · {t(d.mentor_signed ? 'wal.mentorSigned' : 'wal.mentorNot')}</p>
                  )}
                </div>
                {d.state === 'ready' && d.url && (
                  <Button size="sm" variant="secondary" icon={<Download className="size-4" />} aria-label={t('wal.downloadLabel', { name: t(`wal.d.${d.key}` as MessageKey) })}
                    onClick={() => void downloadFile(d.url!, `${d.number ?? d.key}.pdf`).catch(() => toast(t('common.error'), 'error'))}>{t('wal.download')}</Button>
                )}
                {d.state === 'to_sign' && d.sign && <Link to={d.sign} className="inline-flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-[13px] font-semibold text-white"><PenLine className="size-4" aria-hidden />{t('wal.sign')}</Link>}
              </li>
            ))}
          </ul>
        </Card>
      ))}
    </div>
  );
}
