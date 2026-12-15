import { useState } from 'react';
import { Link } from 'react-router';
import { Briefcase, Check, Dumbbell, Lock, MousePointerClick, Sparkles } from 'lucide-react';
import { DIFFICULTIES, simulatorPath, type Difficulty, type LearnActivity } from '@simuwork/core';
import { Card, cx } from '../ui';
import { guided } from '../../lib/guided';
import { useI18n } from '../../lib/i18n';

type Tab = 'guided' | 'practice' | 'job';

/**
 * W9: a programme's simulators in three sections. Guided ("show me how"), Practice (on your own, with hints)
 * and Real job (scored, easy to tough). Each section starts with the scenario picked for this learner, which
 * differs between sections, so they meet a different job each time; real jobs in a skill family open after a
 * practice pass in that family.
 */
export function SimulatorSections({ eid, activities }: { eid: string; activities: LearnActivity[] }) {
  const { t } = useI18n();
  const sims = activities.filter((a) => a.kind === 'scenario');
  const [tab, setTab] = useState<Tab>(() => (sims.some((s) => s.practice?.passed) ? 'job' : sims.some((s) => s.practice) ? 'practice' : 'guided'));
  if (sims.length === 0) return null;
  const path = simulatorPath(eid, sims);
  const watched = new Set(guided.watched(eid));
  const picked = path[tab];
  const ordered = [...sims].sort((a, b) => Number(picked.has(b.id)) - Number(picked.has(a.id)));
  const tabs: { id: Tab; icon: typeof Dumbbell; label: string }[] = [
    { id: 'guided', icon: MousePointerClick, label: t('lp.sec.guided') },
    { id: 'practice', icon: Dumbbell, label: t('lp.sec.practice') },
    { id: 'job', icon: Briefcase, label: t('lp.sec.job') },
  ];

  const row = (a: LearnActivity) => {
    const locked = tab === 'job' && !path.open.has(a.id);
    const r = tab === 'practice' ? a.practice : tab === 'job' ? a.job : null;
    const status = tab === 'guided' ? (watched.has(a.id) ? t('lp.sec.watched') : null)
      : locked ? t('lp.sec.locked')
        : r ? (r.passed ? t('lp.sec.passed', { n: r.best }) : t('lp.sec.best', { n: r.best })) : t('lp.sec.new');
    const body = (
      <>
        <span className={cx('grid size-9 shrink-0 place-items-center rounded-xl', locked ? 'bg-surface-2 text-muted' : 'bg-brand-soft text-brand')}>
          {locked ? <Lock className="size-4" /> : (r?.passed || (tab === 'guided' && watched.has(a.id))) ? <Check className="size-4" /> : tab === 'guided' ? <MousePointerClick className="size-4" /> : tab === 'practice' ? <Dumbbell className="size-4" /> : <Briefcase className="size-4" />}
        </span>
        <span className="min-w-0 flex-1">
          <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-[15px] font-semibold text-ink">{a.title}
            {picked.has(a.id) && !locked && <span className="inline-flex items-center gap-1 rounded-md bg-[#FFF8E6] px-1.5 py-0.5 text-[11.5px] font-semibold text-[#8A5A00]"><Sparkles className="size-3" />{t('lp.sec.picked')}</span>}
          </span>
          <span className="block text-[13px] text-muted">{[t('lp.minutes', { n: a.minutes }), status].filter(Boolean).join(' · ')}</span>
        </span>
      </>
    );
    return (
      <li key={a.id}>
        {locked
          ? <div aria-disabled className="flex min-h-16 items-center gap-3 px-4 py-3 opacity-70">{body}</div>
          : <Link to={`/learn/enrolments/${eid}/simulators/${a.id}?run=${tab}`} className="flex min-h-16 items-center gap-3 px-4 py-3 hover:bg-surface-2">{body}</Link>}
      </li>
    );
  };

  const level = (a: LearnActivity): Difficulty => a.difficulty ?? 'easy';
  const lead: Record<Tab, string> = { guided: t('lp.sec.lead.guided'), practice: t('lp.sec.lead.practice'), job: t('lp.sec.lead.job') };
  const levelName: Record<Difficulty, string> = { easy: t('lp.sec.easy'), medium: t('lp.sec.medium'), tough: t('lp.sec.tough'), expert: t('lp.sec.expert') };
  return (
    <Card className="mt-4 overflow-hidden p-0">
      <div className="border-b border-line px-4 pt-4">
        <h2 className="text-[17px] font-bold text-ink">{t('lp.sec.title')}</h2>
        <p className="mt-0.5 text-[13px] text-muted">{lead[tab]}</p>
        <div role="tablist" aria-label={t('lp.sec.title')} className="mt-3 flex gap-1">
          {tabs.map(({ id, icon: Icon, label }) => (
            <button key={id} role="tab" type="button" aria-selected={tab === id} onClick={() => setTab(id)}
              className={cx('-mb-px inline-flex h-10 items-center gap-1.5 border-b-2 px-3 text-[14px] font-semibold', tab === id ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink')}>
              <Icon className="size-4" />{label}
            </button>
          ))}
        </div>
      </div>
      <div role="tabpanel">
        {tab === 'job' ? DIFFICULTIES.map((d) => {
          const list = ordered.filter((a) => level(a) === d);
          if (list.length === 0) return null;
          return (
            <section key={d} aria-label={levelName[d]}>
              <h3 className="bg-surface-2 px-4 py-1.5 text-[12.5px] font-semibold text-muted">{levelName[d]}</h3>
              <ol className="divide-y divide-line">{list.map(row)}</ol>
            </section>
          );
        }) : <ol className="divide-y divide-line">{ordered.map(row)}</ol>}
      </div>
    </Card>
  );
}
