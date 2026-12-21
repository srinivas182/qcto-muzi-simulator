import { useEffect } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ExternalLink } from 'lucide-react';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Card, PageHeader, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { relativeTime } from '../../lib/time';

type Row = { id: string; name: string; url: string; layout: string | null; live: boolean; published_at: string | null; changes_waiting: boolean };

/** WT-4: HQ sees every academy's website: its address, design and whether it is live or has changes waiting. */
export default function Websites() {
  const { t, locale, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const q = useQuery({ queryKey: ['hq-websites'], queryFn: async () => (await api<{ data: Row[] }>('/platform/websites')).data });
  const design = (l: string | null) => (l === null ? '—' : ['jacaranda', 'editorial', 'vivid', 'corporate', 'night'].includes(l) ? t(`wd.n.${l}` as MessageKey) : t(`wb.layout.${l}` as MessageKey));
  return (
    <div className="sw-in">
      <PageHeader title={t('wd.hq.title')} lead={t('wd.hq.lead')} />
      {q.isLoading ? <Skeleton className="h-64" /> : (
        <Card className="overflow-x-auto">
          <table className="w-full text-[14px]">
            <thead><tr className="border-b border-line text-left text-[13px] text-muted"><th className="p-3 font-semibold">{t('wd.hq.academy')}</th><th className="p-3 font-semibold">{t('wd.hq.design')}</th><th className="p-3 font-semibold">{t('wd.hq.status')}</th><th className="p-3 font-semibold">{t('wd.hq.published')}</th><th className="p-3" /></tr></thead>
            <tbody>
              {(q.data ?? []).map((r) => (
                <tr key={r.id} className="border-b border-line last:border-0">
                  <td className="p-3"><span className="font-semibold text-ink">{r.name}</span><span className="block text-[12.5px] text-muted">{r.url.replace('https://', '')}</span></td>
                  <td className="p-3">{design(r.layout)}</td>
                  <td className="p-3"><span className="flex flex-wrap gap-1.5">{r.live ? <Badge tone="success">{t('wd.hq.live')}</Badge> : <Badge tone="warning">{t('wd.hq.off')}</Badge>}{r.changes_waiting && <Badge tone="brand">{t('wd.hq.waiting')}</Badge>}</span></td>
                  <td className="p-3 text-muted">{r.published_at ? relativeTime(r.published_at, locale) : '—'}</td>
                  <td className="p-3 text-right"><a href={r.url} target="_blank" rel="noopener" className="inline-flex min-h-10 items-center gap-1.5 rounded-lg px-2 font-medium text-[var(--brand-primary)] hover:underline">{t('wd.hq.open')}<ExternalLink className="size-3.5" aria-hidden /></a></td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
      )}
    </div>
  );
}
