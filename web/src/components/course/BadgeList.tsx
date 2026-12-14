import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Award, Share2 } from 'lucide-react';
import type { UnitBadgeItem } from '@simuwork/core';
import { cx } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { shareBadge } from '../../lib/share';

/** J2: the learner's unit badges on their programme page, to share or stop sharing. */
export function BadgeList({ eid }: { eid: string }) {
  const { t } = useI18n();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['badges', eid], queryFn: async () => (await api<{ data: UnitBadgeItem[] }>(`/learn/enrolments/${eid}/badges`)).data });
  const toggle = useMutation({
    mutationFn: (b: UnitBadgeItem) => api(`/learn/enrolments/${eid}/badges/${b.id}`, { method: 'PATCH', body: { shared: !b.shared } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['badges', eid] }),
  });
  const list = q.data ?? [];
  if (list.length === 0) return null;
  return (
    <section className="mt-6" aria-label={t('pth.badges')}>
      <h2 className="text-[16px] font-bold text-ink">{t('pth.badges')}</h2>
      <ul className="mt-2 grid gap-2 sm:grid-cols-2">
        {list.map((b) => (
          <li key={b.id} className={cx('flex items-center gap-3 rounded-2xl border p-3', b.shared ? 'border-[#C9A24B]/50 bg-[#FFF8E6] dark:bg-[#C9A24B]/10' : 'border-line bg-surface')}>
            <span className="grid size-10 shrink-0 place-items-center rounded-full bg-nav ring-2 ring-[#C9A24B]"><Award className="size-5 text-[#F2D27A]" /></span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-[14px] font-semibold text-ink">{b.title}</span>
              <span className="block text-[12px] text-muted">{b.unit === 999 /* P5-2 Ready badge */ ? '' : t('pth.badge.unit', { n: b.unit })}{b.credits ? ` · ${t('pth.badge.credits', { n: b.credits })}` : ''}{b.shared ? '' : ` · ${t('pth.badgeHidden')}`}</span>
            </span>
            {b.shared && <button type="button" onClick={() => void shareBadge(t('pth.shareText', { unit: b.title }), b.url)} aria-label={`${t('pth.badgeShare')}: ${b.title}`} className="grid size-9 place-items-center rounded-lg text-brand hover:bg-surface-2"><Share2 className="size-4" /></button>}
            <button type="button" onClick={() => toggle.mutate(b)} className="text-[12px] font-semibold text-muted hover:text-ink">{b.shared ? t('pth.badgeStop') : t('pth.badgeStart')}</button>
          </li>
        ))}
      </ul>
    </section>
  );
}
