import { useQuery } from '@tanstack/react-query';
import { HardDrive } from 'lucide-react';
import { Card } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** How much of the provider's photo storage is used (Sprint 5.6). */
export function StorageCard() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['assessment-settings'], queryFn: () => api<{ data: { storage?: { used_bytes: number; quota_bytes: number } } }>('/academy/assessment') });
  const s = q.data?.data.storage;
  if (!s) return null;
  const pct = Math.min(100, Math.round((100 * s.used_bytes) / Math.max(1, s.quota_bytes)));
  const mb = (b: number) => (b / 1024 / 1024).toFixed(b < 10 * 1024 * 1024 ? 1 : 0);
  return (
    <Card className="mt-6 p-5">
      <div className="flex items-start gap-3">
        <HardDrive className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="flex-1">
          <p className="font-semibold text-ink">{t('sr.storage.title')}</p>
          <p className="mt-1 text-[13px] text-muted">{t('sr.storage.used', { used: mb(s.used_bytes), quota: mb(s.quota_bytes), pct })}</p>
          <div className="mt-2 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('sr.storage.title')}>
            <div className={`h-full rounded-full ${pct >= 90 ? 'bg-[#C92A2F]' : 'bg-brand'}`} style={{ width: `${pct}%` }} />
          </div>
        </div>
      </div>
    </Card>
  );
}
