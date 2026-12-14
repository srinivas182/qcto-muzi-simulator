/**
 * P2d-2 "Practise my weak spots": the coding mistakes a learner meets most, in the coach's own words, each with the
 * job to practise it on. "Practise with AI" opens that job in practice with a new AI job aimed at the mistake.
 * Its own lazy chunk, with the workbench's English.
 */
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Sparkles } from 'lucide-react';
import type { LearnWeakSpot } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import enCode from 'virtual:locale/en/code';
import { api } from '../../lib/api';
import { registerEnglish, useI18n } from '../../lib/i18n';

registerEnglish(enCode);

export default function WeakSpots({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-weak-spots', eid], queryFn: () => api<{ data: { available: boolean; spots: LearnWeakSpot[] } }>(`/learn/enrolments/${eid}/weak-spots`), staleTime: 60_000 });
  const spots = q.data?.data.spots ?? [];
  if (!q.data?.data.available || spots.length === 0) return null;
  return (
    <section className="mb-4 rounded-2xl border border-[#d8b4fe] bg-[#faf5ff] p-4 dark:bg-[#7e22ce]/10" aria-labelledby="weak-spots">
      <h2 id="weak-spots" className="flex items-center gap-2 text-[16px] font-bold text-ink"><Sparkles className="size-5 text-[#7e22ce]" />{t('code.weak.title')}</h2>
      <p className="mt-0.5 text-[13px] text-muted">{t('code.weak.lead')}</p>
      <ul className="mt-3 space-y-2">
        {spots.map((s) => (
          <li key={`${s.language}-${s.tag}`} className="flex flex-wrap items-center gap-3 rounded-xl bg-surface px-3 py-2.5">
            <div className="min-w-0 flex-1">
              <p className="text-[13.5px] text-ink">{t(`code.coach.${s.tag}` as MessageKey)}</p>
              <p className="mt-0.5 text-[12px] text-muted">{t('code.weak.seen', { n: s.count, job: s.title })}</p>
            </div>
            <Link to={`/learn/enrolments/${eid}/simulators/${s.activity_id}?run=practice&ai=${encodeURIComponent(s.tag)}`}
              className="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#7e22ce] px-3 text-[13px] font-semibold text-white hover:bg-[#6b21a8]">
              <Sparkles className="size-4" />{t('code.weak.practise')}
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}
