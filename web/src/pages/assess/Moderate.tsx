import { lazy, Suspense, useState } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Download, Gavel } from 'lucide-react';
import type { ModerationItem, ModerationReport } from '@simuwork/core';
import { Badge, Card, cx, EmptyState, inputClass, PageHeader, Skeleton } from '../../components/ui';
import { API_BASE, api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Tab = 'open' | 'done' | 'report' | 'coverage';
const Coverage = lazy(() => import('./Coverage')); // U7-4a
const iso = (d: Date) => d.toLocaleDateString('en-CA');

/** Internal moderation (Sprint 5.4): the sample to moderate, what was moderated, and the report. */
export default function Moderate() {
  const { t } = useI18n();
  const [tab, setTab] = useState<Tab>('open');
  return (
    <div className="sw-in max-w-5xl">
      <PageHeader title={t('mo.title')} lead={t('mo.lead')} />
      <div role="tablist" className="mb-4 inline-flex rounded-xl bg-surface-2 p-1">
        {(['open', 'done', 'coverage', 'report'] as Tab[]).map((k) => (
          <button key={k} role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={cx('h-9 rounded-lg px-4 text-[13px] font-semibold transition', tab === k ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>{t(`mo.tab.${k}`)}</button>
        ))}
      </div>
      {tab === 'report' ? <Report /> : tab === 'coverage' ? <Suspense fallback={null}><Coverage /></Suspense> : <Items status={tab} />}
    </div>
  );
}

export function ReasonBadge({ reason }: { reason: ModerationItem['reason'] }) {
  const { t } = useI18n();
  return <Badge tone={reason === 'appeal' ? 'danger' : reason === 'not_yet' ? 'warning' : 'neutral'}>{t(`mo.reason.${reason}`)}</Badge>;
}

function Items({ status }: { status: 'open' | 'done' }) {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['moderation', status], queryFn: () => api<{ data: ModerationItem[] }>(`/moderation?status=${status}`) });
  if (!q.data) return <Skeleton className="h-64" />;
  if (q.data.data.length === 0) return <EmptyState icon={<Gavel className="size-6" />} title={t('mo.empty')} body={t(`mo.empty.${status}`)} />;
  return (
    <Card className="divide-y divide-line">
      {q.data.data.map((m) => (
        <Link key={m.id} to={`/moderate/${m.id}`} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-surface-2">
          <div className="min-w-0 flex-1"><p className="truncate font-semibold text-ink">{m.learner}</p><p className="truncate text-[13px] text-muted">{m.task?.title} · {t('mo.by', { name: m.assessor ?? '—' })}</p></div>
          <ReasonBadge reason={m.reason} />
          {m.result && <Badge tone={m.result === 'competent' ? 'success' : 'warning'}>{t(m.result === 'competent' ? 'rv.competent' : 'rv.notYet')}</Badge>}
          {m.status !== 'open' && <Badge tone={m.status === 'agreed' ? 'success' : 'danger'}>{t(`mo.status.${m.status}`)}</Badge>}
          <span className="w-16 text-right text-[12px] text-muted">{new Date(m.decided_at ?? m.at).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' })}</span>
        </Link>
      ))}
    </Card>
  );
}

function Report() {
  const { t } = useI18n();
  const [from, setFrom] = useState(() => iso(new Date(Date.now() - 90 * 86_400_000)));
  const [to, setTo] = useState(() => iso(new Date()));
  const q = useQuery({ queryKey: ['moderation-report', from, to], queryFn: () => api<{ data: ModerationReport }>(`/moderation/report?from=${from}&to=${to}`) });
  const r = q.data?.data;
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <label className="text-[13px] font-semibold text-ink">{t('mo.from')}<input type="date" className={cx(inputClass, 'mt-1 h-10')} value={from} onChange={(e) => setFrom(e.target.value)} /></label>
        <label className="text-[13px] font-semibold text-ink">{t('mo.to')}<input type="date" className={cx(inputClass, 'mt-1 h-10')} value={to} onChange={(e) => setTo(e.target.value)} /></label>
        <a className="inline-flex h-10 items-center gap-2 rounded-xl border border-line px-4 text-[13px] font-semibold text-ink" href={`${API_BASE}/moderation/report?from=${from}&to=${to}&format=csv`}><Download className="size-4" />{t('mo.csv')}</a>
      </div>
      {!r ? <Skeleton className="h-48" /> : (
        <>
          <Card className="overflow-x-auto p-0">
            <table className="w-full text-[13px]">
              <thead><tr className="border-b border-line text-left text-[12px] text-muted">
                {(['assessor', 'judgements', 'notYet', 'sampled', 'agreed', 'sentBack', 'agreement'] as const).map((h) => <th key={h} className="px-4 py-2 font-semibold">{t(`mo.col.${h}`)}</th>)}
              </tr></thead>
              <tbody className="divide-y divide-line">
                {r.assessors.map((a) => (
                  <tr key={a.assessor}><td className="px-4 py-2 font-semibold text-ink">{a.assessor}</td><td className="px-4 py-2">{a.judgements}</td><td className="px-4 py-2">{a.not_yet}</td><td className="px-4 py-2">{a.sampled}</td>
                    <td className="px-4 py-2">{a.agreed}</td><td className="px-4 py-2">{a.sent_back}</td>
                    <td className="px-4 py-2">{a.agreement === null ? '—' : <Badge tone={a.agreement >= 80 ? 'success' : 'warning'}>{a.agreement}%</Badge>}</td></tr>
                ))}
              </tbody>
            </table>
          </Card>
          <p className="text-[13px] text-ink">{t('mo.appeals', { made: r.appeals.made, upheld: r.appeals.upheld, back: r.appeals.sent_back, open: r.appeals.open })}</p>
        </>
      )}
    </div>
  );
}
