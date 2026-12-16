import { useEffect } from 'react';
import { Link } from 'react-router';
import { Briefcase } from 'lucide-react';
import { challenges, type LearnPath } from '@simuwork/core';
import { useToast } from '../ui';
import { useI18n } from '../../lib/i18n';

/**
 * U2-1 (Srini, 15 Dec 2026): after a real job is passed, a new, slightly harder one in the same skill opens three
 * days later. Open: a card to take it (and a one-time pop-up); not yet: when it opens.
 */
export function ChallengeCard({ eid, path, className = 'mt-4' }: { eid: string; path: LearnPath; className?: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const sims = path.stops.flatMap((s) => (s.type === 'unit' ? s.simulators : []));
  const list = challenges(sims);
  const open = list.find((c) => c.open) ?? null;
  const next = open ? null : list[0] ?? null;
  useEffect(() => {
    if (!open) return;
    const key = `sw-challenge-${eid}`;
    try {
      if (localStorage.getItem(key) === open.activity.id) return;
      localStorage.setItem(key, open.activity.id);
    } catch { /* show it this time */ }
    toast(t('cp.ch.popup', { n: open.level }));
  }, [open, eid, toast, t]);
  if (open) {
    return (
      <div className={`${className} rounded-2xl border-[1.5px] border-[#F59E0B] bg-[#FFF8E6] p-4`}>
        <p className="flex items-center gap-2 text-[13px] font-bold text-[#8A4B0F]"><Briefcase className="size-4" />{t('cp.ch.title')} · {t('cp.ch.level', { n: open.level })}</p>
        <p className="mt-1 text-[15px] font-semibold text-ink">{t('cp.ch.lead', { title: open.activity.title })}</p>
        <Link to={`/learn/enrolments/${eid}/simulators/${open.activity.id}?run=job`} className="mt-3 inline-flex items-center gap-2 rounded-xl bg-brand px-4 py-2 text-[14px] font-bold text-white hover:brightness-110">{t('cp.ch.take')}</Link>
      </div>
    );
  }
  if (!next) return null;
  const days = Math.max(1, Math.ceil((Date.parse(next.opens_at) - Date.now()) / 86_400_000));
  return <p className={`${className} flex items-center gap-2 rounded-2xl border border-line bg-surface p-3 text-[13px] text-muted`}><Briefcase className="size-4 shrink-0" />{t('cp.ch.soon', { n: next.level, days })}</p>;
}
