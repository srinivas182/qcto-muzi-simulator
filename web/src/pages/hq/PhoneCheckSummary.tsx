import { useEffect } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Badge, Card, PageHeader, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Row = { id: string; name: string; invalid: number; fixable: number };

/** OPS-2: HQ sees how many phone numbers each academy can't reach. Counts only (POPIA): academies fix their own. */
export default function PhoneCheckSummary() {
  const { t, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const q = useQuery({ queryKey: ['hq-phone-check'], queryFn: async () => (await api<{ data: Row[] }>('/platform/phone-check')).data });
  return (
    <div className="sw-in">
      <PageHeader title={t('nav.hq.phonecheck')} lead={t('pck.hq.lead')} />
      {q.isLoading ? <Skeleton className="h-64" /> : (
        <Card className="overflow-x-auto">
          <table className="w-full text-[14px]">
            <thead><tr className="border-b border-line text-left text-[13px] text-muted"><th className="p-3 font-semibold">{t('pck.hq.academy')}</th><th className="p-3 font-semibold">{t('pck.hq.invalid')}</th><th className="p-3 font-semibold">{t('pck.hq.fixable')}</th></tr></thead>
            <tbody>
              {(q.data ?? []).map((r) => (
                <tr key={r.id} className="border-b border-line last:border-0">
                  <td className="p-3 font-semibold text-ink">{r.name}</td>
                  <td className="p-3">{r.invalid > 0 ? <Badge tone="danger">{r.invalid}</Badge> : r.fixable === 0 ? <Badge tone="success">{t('pck.hq.allGood')}</Badge> : '0'}</td>
                  <td className="p-3">{r.fixable > 0 ? <Badge tone="warning">{r.fixable}</Badge> : '0'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
      )}
    </div>
  );
}
