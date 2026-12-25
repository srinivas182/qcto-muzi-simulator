import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Award, BriefcaseBusiness, ClipboardSignature, Download, Eye, FileText, Mail, PenLine, QrCode } from 'lucide-react';
import { Button, Card, cx, Skeleton, useToast } from '../../components/ui';
import { api, apiBlobGet, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core';
import { intlLocale } from '@simuwork/core';

export type WalletDoc = { key: 'letter' | 'induction' | 'work_experience' | 'sor'; state: 'ready' | 'waiting' | 'to_sign' | 'withdrawn'; url: string | null; sign?: string | null;
  number?: string; issued_at?: string | null; days?: number; mentor_signed?: boolean };
export type WalletRow = { enrolment_id: string; programme: string; class: string; status: string; documents: WalletDoc[] };

const KIND_ICON = { letter: Mail, induction: ClipboardSignature, work_experience: BriefcaseBusiness, sor: Award } as const;
const BADGE: Record<WalletDoc['state'], string> = { ready: 'bg-[#E7F6F0] text-[#0B7A5C]', to_sign: 'bg-brand-soft text-brand', waiting: 'bg-[#FFF4E0] text-[#8A5A00]', withdrawn: 'bg-[#FDECEC] text-[#B42318]' };

/**
 * SF-4e-2: the learner's own documents from the academy, class by class. 5c-3 (Srini: "make it more professional, now
 * it's a plain download box"): a card per document with its kind, number, date and status, View (opens it), Download,
 * and Sign when it waits for the learner.
 */
export default function Documents() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const q = useQuery({ queryKey: ['learn-documents'], queryFn: async () => (await api<{ data: WalletRow[] }>('/learn/documents')).data });
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  const all = (q.data ?? []).flatMap((r) => r.documents);
  const count = (st: WalletDoc['state']) => all.filter((d) => d.state === st).length;
  const view = async (d: WalletDoc) => {
    const w = window.open('', '_blank');
    try { const url = URL.createObjectURL(await apiBlobGet(d.url!)); if (w) w.location.href = url; else window.location.href = url; } catch { w?.close(); toast(t('common.error'), 'error'); }
  };
  return (
    <div className="sw-in mx-auto max-w-3xl">
      <Link to="/learn" className="inline-flex items-center gap-1.5 text-[14px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('wal.back')}</Link>
      <h1 className="mt-3 text-[26px] font-bold tracking-tight text-ink">{t('wal.title')}</h1>
      <p className="mt-1 text-[15px] text-muted">{t('wal.lead')}</p>
      {all.length > 0 && <p className="mt-3 text-[13px] font-semibold text-ink">{t('wal.summary', { ready: count('ready'), sign: count('to_sign'), wait: count('waiting') })}</p>}
      {!q.data ? <Skeleton className="mt-5 h-64" /> : q.data.length === 0 ? <Card className="mt-5 p-5 text-[14px] text-muted">{t('wal.empty')}</Card> : q.data.map((r) => (
        <Card key={r.enrolment_id} className="mt-5 p-5" role="region" aria-label={`${r.programme} · ${r.class}`}>
          <h2 className="text-[16px] font-bold text-ink">{r.programme}</h2>
          <p className="text-[13px] text-muted">{r.class}</p>
          <ul className="mt-4 grid gap-3 sm:grid-cols-2">
            {r.documents.map((d) => {
              const Icon = KIND_ICON[d.key] ?? FileText;
              const name = t(`wal.d.${d.key}` as MessageKey);
              return (
                <li key={d.key} aria-label={name} className={cx('flex flex-col rounded-xl border p-4', d.state === 'to_sign' ? 'border-brand/50' : 'border-line')}>
                  <div className="flex items-start gap-3">
                    <span className={cx('grid size-10 shrink-0 place-items-center rounded-xl', d.state === 'ready' ? 'bg-brand-soft text-brand' : 'bg-surface-2 text-muted')}><Icon className="size-5" aria-hidden /></span>
                    <div className="min-w-0 flex-1">
                      <p className="text-[14px] font-semibold leading-snug text-ink">{name}</p>
                      <span className={cx('mt-1 inline-block rounded-full px-2 py-0.5 text-[11px] font-bold', BADGE[d.state])}>{t(`wal.badge.${d.state}` as MessageKey)}</span>
                    </div>
                  </div>
                  <p className="mt-2 text-[12px] text-muted">
                    {d.state === 'ready' ? [d.number, d.issued_at ? date(d.issued_at) : null].filter(Boolean).join(' · ') || t('wal.s.ready') : t(d.key === 'induction' && d.state === 'waiting' ? 'wal.s.inductionWaiting' : `wal.s.${d.state}` as MessageKey)}
                  </p>
                  {d.key === 'work_experience' && d.days !== undefined && (
                    <p className="text-[12px] text-muted">{t('wal.days', { n: d.days })} · {t(d.mentor_signed ? 'wal.mentorSigned' : 'wal.mentorNot')}</p>
                  )}
                  <div className="mt-auto flex flex-wrap gap-2 pt-3">
                    {d.state === 'ready' && d.url && (
                      <>
                        <Button size="sm" icon={<Eye className="size-4" />} onClick={() => void view(d)}>{t('wal.view')}</Button>
                        <Button size="sm" variant="secondary" icon={<Download className="size-4" />} aria-label={t('wal.downloadLabel', { name })}
                          onClick={() => void downloadFile(d.url!, `${d.number ?? d.key}.pdf`).catch(() => toast(t('common.error'), 'error'))}>{t('wal.download')}</Button>
                      </>
                    )}
                    {d.state === 'to_sign' && d.sign && <Link to={d.sign} className="inline-flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-[13px] font-semibold text-white"><PenLine className="size-4" aria-hidden />{t('wal.sign')}</Link>}
                  </div>
                </li>
              );
            })}
          </ul>
        </Card>
      ))}
      {all.some((d) => d.state === 'ready') && <p className="mt-4 flex items-center gap-2 text-[12px] text-muted"><QrCode className="size-4" aria-hidden />{t('wal.genuine')}</p>}
    </div>
  );
}
