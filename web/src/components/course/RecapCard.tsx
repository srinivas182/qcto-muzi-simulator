import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { BookOpen, Gamepad2, Layers, Sparkles } from 'lucide-react';
import type { LearnRecap } from '@simuwork/core';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** The recap on the learner's class page (W4): cards to review, what I learned this week, what to practise next. */
export function RecapCard({ eid }: { eid: string }) {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['recap', eid, locale], queryFn: () => api<{ data: LearnRecap }>(`/learn/enrolments/${eid}/recap?locale=${locale}`) });
  const r = q.data?.data;
  if (!r) return null;
  const toReview = r.cards.due + r.cards.new;
  return (
    <section aria-labelledby="recap-h" className="mt-4 overflow-hidden rounded-2xl border border-line bg-surface">
      <h2 id="recap-h" className="flex items-center gap-2 px-4 pt-4 text-[16px] font-bold text-ink"><Sparkles className="size-5 text-brand" />{t('rc.title')}</h2>
      <div className="grid gap-3 p-4 sm:grid-cols-2">
        <Link to={`/learn/enrolments/${eid}/cards`} className="flex items-center gap-3 rounded-xl bg-nav p-4 text-white hover:brightness-110">
          <span className="grid size-11 place-items-center rounded-xl bg-white/10"><Layers className="size-6" /></span>
          <span className="flex-1">
            <span className="block text-[15px] font-bold">{toReview > 0 ? t('rc.cardsDue', { n: toReview }) : t('rc.cardsNone')}</span>
            <span className="block text-[12px] text-white/75">{t('rc.cardsLine', { learned: r.cards.learned, total: r.cards.total })}</span>
          </span>
        </Link>
        {r.next && (
          <div className="rounded-xl border border-brand/30 bg-brand-soft p-4">
            <p className="text-[12px] font-bold uppercase tracking-wide text-brand">{t('rc.next')}</p>
            <p className="mt-0.5 text-[14px] text-ink">{r.next.text}</p>
            <div className="mt-2 flex flex-wrap gap-2">
              {r.next.simulator && <Link to={`/learn/enrolments/${eid}/simulators/${r.next.simulator.id}`} className="inline-flex items-center gap-1 rounded-full bg-brand px-3 py-1 text-[13px] font-semibold text-white"><Gamepad2 className="size-3.5" />{r.next.simulator.title}</Link>}
              {r.next.lesson && <Link to={`/learn/enrolments/${eid}/lessons/${r.next.lesson.id}`} className="inline-flex items-center gap-1 rounded-full border border-line bg-surface px-3 py-1 text-[13px] font-semibold text-ink"><BookOpen className="size-3.5" />{r.next.lesson.title}</Link>}
            </div>
          </div>
        )}
      </div>
      {r.learned.length > 0 && (
        <div className="border-t border-line px-4 py-3">
          <p className="text-[12px] font-bold uppercase tracking-wide text-muted">{t('rc.learned')}</p>
          <ul className="mt-1.5 space-y-1">{r.learned.flatMap((l) => l.points.slice(0, 2).map((p, k) => <li key={`${l.lesson_id}-${k}`} className="text-[14px] text-ink">• {p}</li>))}</ul>
        </div>
      )}
    </section>
  );
}
