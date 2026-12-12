import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Award, BookOpen, Box, ClipboardCheck, Layers } from 'lucide-react';
import type { LearnToday } from '@simuwork/core';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** J1 "Today": recap cards due, credits and units so far, and this week in numbers (counts only). */
export function TodayCard({ eid }: { eid: string }) {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['learn-today', eid, locale], queryFn: async () => (await api<{ data: LearnToday }>(`/learn/enrolments/${eid}/today?locale=${locale}`)).data });
  const d = q.data;
  if (!d) return null;
  const stat = (Icon: typeof BookOpen, text: string) => (
    <span className="flex items-center gap-1.5 rounded-lg bg-surface-2 px-2.5 py-1.5 text-[13px] text-ink"><Icon className="size-4 text-brand" />{text}</span>
  );
  return (
    <section aria-label={t('pth.today')} className="mt-4 rounded-2xl border border-line p-4">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
        <h3 className="text-[15px] font-bold text-ink">{t('pth.today')}</h3>
        {d.credits.total > 0 && <span className="flex items-center gap-1 text-[13px] font-semibold text-ink"><Award className="size-4 text-[#C9A24B]" />{t('pth.credits', { earned: d.credits.earned, total: d.credits.total })}</span>}
        {d.units > 0 && <span className="text-[13px] text-muted">{t('pth.units', { done: d.units_done, total: d.units })}</span>}
      </div>
      {d.cards_due > 0 && (
        <Link to={`/learn/enrolments/${eid}/cards`} className="mt-3 flex items-center gap-2 rounded-xl bg-nav px-3.5 py-2.5 text-[14px] font-semibold text-white hover:brightness-110">
          <Layers className="size-4" />{t('pth.cards', { n: d.cards_due })}
        </Link>
      )}
      <p className="mt-3 text-[12px] font-semibold text-muted">{t('pth.week')}</p>
      <div className="mt-1.5 flex flex-wrap gap-2">
        {stat(BookOpen, t('pth.weekLessons', { n: d.week.lessons }))}
        {stat(Box, t('pth.weekSims', { n: d.week.simulators }))}
        {d.week.practice !== null && stat(ClipboardCheck, t('pth.weekPractice', { n: d.week.practice }))}
      </div>
    </section>
  );
}
