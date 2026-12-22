import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Badge, Card, PageHeader, Skeleton, cx } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { relativeTime } from '../../lib/time';

type Row = { id: string; question: string; answer: string | null; answered: boolean; asked_at: string };
type Meta = { available: boolean; last_30_days: number; unanswered_30_days: number };

/** LP-2: what visitors asked "Ask Julo" on the platform website, and the answers. Nothing about who asked is kept. */
export default function WebsiteQuestions() {
  const { t, locale, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const [show, setShow] = useState<'all' | 'unanswered'>('all');
  const q = useQuery({ queryKey: ['hq-website-questions', show], queryFn: () => api<{ data: Row[]; meta: Meta }>(`/platform/website-questions${show === 'unanswered' ? '?show=unanswered' : ''}`) });
  const meta = q.data?.meta;
  return (
    <div className="sw-in">
      <PageHeader title={t('wd.wq.title')} lead={t('wd.wq.lead')} />
      {meta && !meta.available && <p role="status" className="mb-4 rounded-xl bg-[#FCEFDF] px-4 py-3 text-[14px] font-semibold text-[#7A4A12]">{t('wd.wq.off')}</p>}
      {meta && (
        <div className="mb-4 flex flex-wrap items-center gap-2">
          <Badge tone="neutral">{t('wd.wq.asked', { n: meta.last_30_days })}</Badge>
          <Badge tone={meta.unanswered_30_days > 0 ? 'warning' : 'success'}>{t('wd.wq.unanswered', { n: meta.unanswered_30_days })}</Badge>
          <div role="radiogroup" aria-label={t('wd.wq.title')} className="ml-auto inline-flex rounded-xl bg-surface-2 p-1">
            {(['all', 'unanswered'] as const).map((s) => (
              <button key={s} type="button" role="radio" aria-checked={show === s} onClick={() => setShow(s)}
                className={cx('h-9 rounded-lg px-3 text-[13px] font-semibold', show === s ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>{t(s === 'all' ? 'wd.wq.all' : 'wd.wq.onlyUnanswered')}</button>
            ))}
          </div>
        </div>
      )}
      <p className="mb-3 text-[13px] text-muted">{t('wd.wq.hint')}</p>
      {q.isLoading ? <Skeleton className="h-64" /> : (q.data?.data ?? []).length === 0 ? <Card className="p-6 text-[14px] text-muted">{t('wd.wq.empty')}</Card> : (
        <ul className="grid gap-3">
          {(q.data?.data ?? []).map((r) => (
            <li key={r.id}><Card className="p-4">
              <div className="flex flex-wrap items-start gap-2">
                <p className="min-w-0 flex-1 font-semibold text-ink">{r.question}</p>
                <Badge tone={r.answered ? 'success' : 'warning'}>{t(r.answered ? 'wd.wq.answered' : 'wd.wq.notAnswered')}</Badge>
                <span className="text-[12.5px] text-muted">{relativeTime(r.asked_at, locale)}</span>
              </div>
              {r.answer && <p className="mt-2 text-[14px] text-muted">{r.answer}</p>}
            </Card></li>
          ))}
        </ul>
      )}
    </div>
  );
}
