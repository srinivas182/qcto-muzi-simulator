import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { Bell, ChevronRight } from 'lucide-react';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { Popover } from './Menus';

type Alert = { kind: 'help' | 'practical_review' | 'phones' | 'countersign' | 'applications' | 'practical_replies'; count: number; to: string; cohort: string | null };

/**
 * OB-17 (Varad, 25 Dec 2026): the staff bell: check-in phones to approve, induction checklists to countersign and new
 * applications, each with where to go. Checked every minute.
 */
export function StaffBell() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['staff-alerts'], refetchInterval: (r) => (r.state.data?.items.some((a) => a.kind === 'help') ? 15_000 : 60_000), staleTime: 10_000, retry: false, // HELP-2: quicker while someone asks for help
    queryFn: async () => (await api<{ data: { items: Alert[]; total: number } }>('/staff/alerts')).data });
  const total = q.data?.total ?? 0;
  const items = q.data?.items ?? [];
  const label = (a: Alert) => t(a.kind === 'help' ? 'sba.help' : a.kind === 'practical_review' ? 'sba.practicalReview' : a.kind === 'phones' ? 'sba.phones' : a.kind === 'countersign' ? 'sba.countersign' : a.kind === 'practical_replies' ? 'sba.practical' : 'sba.applications', { n: a.count });
  return (
    <Popover
      button={(open, toggle) => (
        <button onClick={toggle} aria-expanded={open} aria-haspopup="menu" aria-label={total > 0 ? t('sba.bellN', { n: total }) : t('sba.bell')}
          className="relative inline-flex size-9 items-center justify-center rounded-xl text-muted hover:bg-surface-2 hover:text-ink">
          <Bell className="size-[18px]" aria-hidden />
          {total > 0 && <span className="absolute right-1 top-1 grid min-w-4 place-items-center rounded-full bg-[#DC2626] px-1 text-[10px] font-bold leading-4 text-white">{total > 99 ? '99+' : total}</span>}
        </button>
      )}
    >
      {(close) => (
        <div className="w-80 max-w-[85vw] p-1.5">
          <p className="px-1 pb-2 text-[13px] font-bold text-ink">{t('sba.title')}</p>
          {items.length === 0 ? <p className="px-1 pb-2 text-[13px] text-muted">{t('sba.none')}</p> : (
            <ul className="grid max-h-80 gap-1 overflow-y-auto">
              {items.map((a) => (
                <li key={`${a.kind}-${a.to}`}>
                  <Link to={a.to} onClick={close} className={`flex items-center gap-2 rounded-lg px-2 py-2 hover:bg-surface-2${a.kind === 'help' ? ' bg-[#FFF7E6]' : ''}`}>
                    <span className="min-w-0 flex-1">
                      <span className="block text-[14px] font-semibold text-ink">{label(a)}</span>
                      {a.cohort && <span className="block truncate text-[12px] text-muted">{a.cohort}</span>}
                    </span>
                    <ChevronRight className="size-4 shrink-0 text-muted" aria-hidden />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </Popover>
  );
}
