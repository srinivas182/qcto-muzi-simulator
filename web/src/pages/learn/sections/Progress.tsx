import { useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ChevronRight, ClipboardCheck, IdCard, Languages, Medal, MessageSquareText, Target, Wifi } from 'lucide-react';
import type { LearnRewards } from '@simuwork/core';
import { Reminders } from '../../../components/course/Reminders';
import { reviewMode } from '../../../components/course/ReviewPanel';
import { useChangeLocale } from '../../../components/shell/Menus';
import { Card, cx, Skeleton, Switch } from '../../../components/ui';
import { api } from '../../../lib/api';
import { dataSaver } from '../../../lib/attempts';
import { LOCALES, useI18n, type Locale } from '../../../lib/i18n';
import { SectionPage } from './useEnrolment';

/**
 * Learner menu "Me" (U5-1b, preview L2): my skills by outcome, my marks (every attempt and assessment), my skills
 * passport, reminders, language and data saver, each one tap away.
 */
export default function Progress() {
  const { t } = useI18n();
  return <SectionPage title={t('lsec.progress')} lead={t('lsec.progressLead')}>{(e) => <Me eid={e.id} />}</SectionPage>;
}

const TONE = { strong: 'bg-[#E7F6F0] text-[#0B7A5C]', growing: 'bg-[#FFF1DB] text-[#B45309]', weak: 'bg-[#FDE8E7] text-[#B42318]', untried: 'bg-surface-2 text-muted' } as const;
const ORDER = { strong: 0, growing: 1, weak: 2, untried: 3 } as const;

function Row({ to, icon, title, lead, children }: { to: string; icon: ReactNode; title: string; lead: string; children?: ReactNode }) {
  return (
    <Link to={to} className="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3.5 hover:border-brand">
      <span className="shrink-0">{icon}</span>
      <span className="min-w-0 flex-1"><span className="flex items-center gap-2 font-semibold text-ink">{title}{children}</span><span className="block text-[13px] text-muted">{lead}</span></span>
      <ChevronRight className="size-4 shrink-0 text-muted" aria-hidden />
    </Link>
  );
}

function Me({ eid }: { eid: string }) {
  const { t, locale } = useI18n();
  const change = useChangeLocale(true);
  const [saver, setSaver] = useState(dataSaver.get);
  const [review, setReview] = useState(reviewMode.get);
  const q = useQuery({ queryKey: ['learn-rewards', eid], queryFn: () => api<{ data: LearnRewards }>(`/learn/enrolments/${eid}/rewards`) });
  const r = q.data?.data;
  const skills = r ? [...r.strengths].filter((o) => o.status !== 'untried').sort((a, b) => ORDER[a.status] - ORDER[b.status]).slice(0, 4) : [];
  const weakest = r ? [...r.strengths].filter((o) => o.status !== 'untried').sort((a, b) => (a.ratio ?? 0) - (b.ratio ?? 0))[0] : undefined;
  const earned = r?.badges.filter((b) => b.earned).length ?? 0;
  return (
    <div className="grid gap-3 lg:max-w-3xl">
      <Card className="p-5" aria-label={t('lh4.mySkills')}>
        <div className="flex items-baseline justify-between gap-2"><h2 className="font-semibold text-ink">{t('lh4.mySkills')}</h2>
          {r && <span className="text-[12px] text-muted">{t('lh4.canDoOf', { n: r.strengths.filter((o) => o.status === 'strong').length, total: r.strengths.length })}</span>}</div>
        {!r ? <Skeleton className="mt-3 h-24 rounded-xl" /> : skills.length === 0 ? <p className="mt-2 text-[13px] text-muted">{t('lh4.noSkills')}</p> : (
          <ul className="mt-3 grid gap-2">
            {skills.map((o) => (
              <li key={o.outcome} className="flex items-start gap-2.5">
                <span className={cx('shrink-0 rounded-md px-2 py-0.5 text-[12px] font-bold', TONE[o.status])}>{t(`lh4.st.${o.status}`)}</span>
                <span className="text-[14px] leading-snug text-ink">{o.text}</span>
              </li>
            ))}
          </ul>
        )}
        {weakest && <Link to={`/learn/enrolments/${eid}/simulators/${weakest.practise}?run=practice`} className="mt-3 inline-flex items-center gap-2 rounded-xl border border-line px-3.5 py-2 text-[13px] font-semibold text-ink hover:border-brand"><Target className="size-4 text-[#B42318]" />{t('lh4.weakest')}</Link>}
      </Card>
      <Row to={`/learn/enrolments/${eid}/report`} icon={<ClipboardCheck className="size-5 text-brand" />} title={t('lh4.myMarks')} lead={t('lh4.myMarksLead')} />
      <Row to={`/learn/enrolments/${eid}/assessments`} icon={<ClipboardCheck className="size-5 text-[#7C3AED]" />} title={t('as.title')} lead={t('as.cardLead')} />
      <Row to={`/learn/enrolments/${eid}/rewards`} icon={<Medal className="size-5 text-[#E5A100]" />} title={t('lh4.passport')} lead={t('lh4.badges', { n: earned })} />
      <Reminders className="" />
      <Card className="p-5">
        <p className="flex items-center gap-2 font-semibold text-ink"><Languages className="size-5 text-brand" />{t('common.language')}</p>
        <div className="mt-3 flex flex-wrap gap-2" role="group" aria-label={t('common.language')}>
          {(Object.keys(LOCALES) as Locale[]).map((l) => (
            <button key={l} onClick={() => change(l)} aria-pressed={l === locale} className={cx('rounded-full border px-3.5 py-1.5 text-[13px] font-semibold', l === locale ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink hover:border-brand')}>{LOCALES[l]}</button>
          ))}
        </div>
      </Card>
      <Card className="flex items-center gap-4 p-5">
        <Wifi className="size-5 shrink-0 text-brand" />
        <div className="flex-1"><p className="font-semibold text-ink">{t('lp.dataSaver')}</p><p className="text-[13px] text-muted">{t('lh4.saverLead')}</p></div>
        <Switch checked={saver} onChange={(v) => { setSaver(v); dataSaver.set(v); }} label={t('lp.dataSaver')} />
      </Card>
      {/* U5-4c (preview R1): trainers and experts testing the course turn on review mode on their device. */}
      <Card className="flex items-center gap-4 p-5">
        <MessageSquareText className="size-5 shrink-0 text-[#3730A3]" />
        <div className="flex-1"><p className="font-semibold text-ink">{t('rv2.mode')}</p><p className="text-[13px] text-muted">{t('rv2.modeLead')}</p></div>
        <Switch checked={review} onChange={(v) => { setReview(v); reviewMode.set(v); }} label={t('rv2.mode')} />
      </Card>
      <Row to="/learn/details" icon={<IdCard className="size-5 text-brand" />} title={t('lh3.myDetails')} lead={t('lh4.detailsLead')} />
    </div>
  );
}
