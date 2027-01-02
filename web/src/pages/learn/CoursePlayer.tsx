import { useState } from 'react';
import { TopicSummary } from '../../components/course/TopicSummary';
import { Link, Outlet, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Award, Box, CalendarCheck, Check, ChevronDown, ClipboardCheck, Flame, Layers, ListChecks, Lock, Play, RotateCcw, Sparkles, Timer, Trophy } from 'lucide-react';
import { stepNeighbours, topicSteps, type CourseAssessmentStage, type LearnActivity, type LearnHomeData, type LearnPath, type PathMock, type PathRecap, type PathUnit, type TopicStep, intlLocale } from '@simuwork/core';
import { BadgeList } from '../../components/course/BadgeList';
import { RecapCard } from '../../components/course/RecapCard';
import { STEP_ICON, STEP_TONE, stepHref, useStepLabel, useSteps } from '../../lib/steps';
import { guided } from '../../lib/guided';
import { Button, Card, cx, Skeleton } from '../../components/ui';
import { ChallengeCard } from '../../components/course/ChallengeCard';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Filter = 'all' | 'lessons' | 'simulators' | 'todo';
const practiceHref = (eid: string, kind: 'practice' | 'recap' | 'mock', n: number) => `/learn/enrolments/${eid}/practice/${kind}/${n}`;

export function usePath(eid: string) {
  return useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
}

/**
 * Varad, 2 Jan 2027: the contents kept "loading" when the programme could not be read. Now it says so, with the
 * reason and a way to try again, instead of grey boxes for ever.
 */
function LoadFailed({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  const { t } = useI18n();
  const reason = error instanceof ApiError ? error.message : null;
  return (
    <div role="alert" className="space-y-2 p-5 text-[13px]">
      <p className="font-semibold text-ink">{t('cp.loadFailed')}</p>
      {reason && <p className="text-muted">{reason}</p>}
      <Button size="sm" variant="secondary" onClick={onRetry}>{t('common.tryAgain')}</Button>
    </div>
  );
}

/**
 * The course player (Srini, 13 Dec 2026, "like the leaders"): the programme on the left, every module expanding and
 * collapsing with what is done; whatever the learner opens loads on the right (a lesson in place; a simulator in its
 * own full screen). On a phone the open lesson comes first and the module's contents follow it.
 */
export default function CoursePlayer() {
  const { eid = '', aid } = useParams();
  const { t } = useI18n();
  const path = usePath(eid);
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const e = home.data?.data.enrolments.find((x) => x.id === eid);
  const p = path.data?.data;

  return (
    <div className="sw-in">
      <div className={cx('gap-6 lg:grid lg:grid-cols-[340px_1fr] lg:items-start', aid ? 'flex flex-col-reverse' : 'flex flex-col')}>
        <aside aria-label={t('cp.contents')} className="overflow-hidden rounded-2xl border border-line bg-surface lg:sticky lg:top-20 lg:max-h-[calc(100dvh-6rem)] lg:overflow-y-auto">
          <div className="border-b border-line px-5 pb-4 pt-5">
            {e && <p className="text-[12px] font-bold uppercase tracking-wide text-muted">{e.programme.prefix} · {t('lh.version', { n: e.version })} · {e.cohort.centre}</p>}
            <h1 className="mt-1 text-[19px] font-bold leading-snug text-ink">{e?.programme.title ?? t('lp.title')}</h1>
            {p ? (
              <>
                <div className="mt-3 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={p.progress} aria-valuemin={0} aria-valuemax={100} aria-label={t('lh.progress')}>
                  <div className="h-full rounded-full bg-brand" style={{ width: `${p.progress}%` }} />
                </div>
                <p className="mt-1.5 flex justify-between gap-2 text-[12px] text-muted">
                  <span>{p.progress}%{p.units > 0 ? ` · ${t('pth.units', { done: p.units_done, total: p.units })}` : ''}</span>
                  {p.credits.total > 0 && <span className="flex items-center gap-1"><Award className="size-3.5 text-[#C9A24B]" />{p.credits.earned} / {p.credits.total} cr</span>}
                </p>
              </>
            ) : <Skeleton className="mt-3 h-8" />}
          </div>
          {p ? <Contents key={eid} eid={eid} path={p} current={aid ? `lesson:${aid}` : null} />
            : path.isError ? <LoadFailed error={path.error} onRetry={() => void path.refetch()} />
            : <div className="space-y-2 p-5"><Skeleton className="h-12" /><Skeleton className="h-12" /><Skeleton className="h-12" /></div>}
        </aside>
        <section className="min-w-0">
          <Outlet />
        </section>
      </div>
    </div>
  );
}

function Contents({ eid, path, current }: { eid: string; path: LearnPath; current: string | null }) {
  const { t } = useI18n();
  const units = path.stops.filter((s): s is PathUnit => s.type === 'unit');
  const assess = useQuery({ queryKey: ['learn-course-assessments', eid], queryFn: async () => (await api<{ data: CourseAssessmentStage[] }>(`/learn/enrolments/${eid}/course-assessments`)).data });
  const mid = assess.data?.find((x) => x.stage === 'mid' && x.available);
  const final = assess.data?.find((x) => x.stage === 'final' && x.available);
  const withCurrent = current ? units.find((u) => u.lessons.some((a) => `lesson:${a.id}` === current))?.number : undefined;
  const nextUnit = path.next && 'unit' in path.next ? path.next.unit : undefined;
  const start = withCurrent ?? nextUnit ?? units.find((u) => !u.done)?.number;
  const [open, setOpen] = useState<Set<number>>(() => new Set(start !== undefined ? [start] : []));
  const [filter, setFilter] = useState<Filter>('all');
  const allOpen = open.size >= units.length && units.length > 0;
  const toggle = (n: number) => setOpen((s) => { const x = new Set(s); if (x.has(n)) x.delete(n); else x.add(n); return x; });
  const filters: Filter[] = ['all', 'lessons', 'simulators', 'todo'];
  return (
    <>
      <div className="flex flex-wrap items-center gap-1.5 border-b border-line px-5 py-3">
        <div role="radiogroup" aria-label={t('cp.show')} className="flex flex-wrap gap-1.5">
          {filters.map((f) => (
            <button key={f} type="button" role="radio" aria-checked={filter === f} onClick={() => setFilter(f)}
              className={cx('rounded-full px-3 py-1 text-[12px] font-semibold transition', filter === f ? 'bg-brand-soft text-brand' : 'bg-surface-2 text-muted hover:text-ink')}>{t(`cp.f.${f}`)}</button>
          ))}
        </div>
        <button type="button" onClick={() => setOpen(allOpen ? new Set() : new Set(units.map((u) => u.number)))} className="ml-auto text-[12px] font-semibold text-muted hover:text-ink">
          {t(allOpen ? 'cp.collapseAll' : 'cp.expandAll')}
        </button>
      </div>
      <ol>
        {path.stops.map((s) => s.type === 'unit'
          ? [<Module key={`u${s.number}`} eid={eid} u={s} open={open.has(s.number)} onToggle={() => toggle(s.number)} filter={filter} current={current} />,
            mid && mid.units.at(-1) === s.number && (filter === 'all' || filter === 'todo') ? <AssessStop key="mid" eid={eid} s={mid} /> : null]
          : filter === 'all' || filter === 'todo' ? (s.done && filter === 'todo' ? null : s.type === 'mock' ? <Mock key="mock" eid={eid} m={s} /> : <Recap key={`r${s.number}`} eid={eid} r={s} />) : null)}
        {final && (filter === 'all' || filter === 'todo') && <AssessStop eid={eid} s={final} />}
      </ol>
    </>
  );
}

function Module({ eid, u, open, onToggle, filter, current }: { eid: string; u: PathUnit; open: boolean; onToggle: () => void; filter: Filter; current: string | null }) {
  const { t } = useI18n();
  // U1-1: the topic as numbered steps in order: lessons, then guided → practice → real job per skill, then the quiz.
  const steps = topicSteps(eid, u, new Set(guided.watched(eid)));
  const keep = (s: TopicStep) => filter === 'all' || (filter === 'lessons' && s.kind === 'lesson') || (filter === 'todo' && !s.done);
  const items = filter === 'simulators' ? [] : steps.filter(keep);
  // "Simulators" lists every scenario in the topic (not only the ones picked for each step), to open any of them.
  const sims = filter === 'simulators' ? u.simulators : [];
  const empty = steps.length === 0;
  if (filter !== 'all' && items.length + sims.length === 0) return null;
  const title = u.number === 0 ? t('pth.more') : u.title ?? t('pth.unit', { n: u.number });
  const done = steps.filter((s) => s.done).length;
  const counts = [steps.length > 0 && t('cp.step.count', { done, n: steps.length }), u.credits && `${u.credits} cr`].filter(Boolean).join(' · ');
  return (
    <li className={cx('border-b border-line', open && !empty && 'bg-brand-soft/30')}>
      <button type="button" onClick={onToggle} aria-expanded={open} className="flex w-full items-center gap-3 px-5 py-3 text-left hover:bg-surface-2">
        <span className={cx('grid size-7 shrink-0 place-items-center rounded-full border-2 text-[12px] font-bold',
          u.done ? 'border-[#0B7A5C] bg-[#0B7A5C] text-white' : empty ? 'border-dashed border-line text-muted' : u.started ? 'border-brand text-brand' : 'border-line text-ink')}>
          {u.done ? <Check className="size-4" /> : u.number || '+'}
        </span>
        <span className="min-w-0 flex-1">
          <span className={cx('block text-[13px] font-semibold leading-snug', empty ? 'text-muted' : 'text-ink')}>{title}</span>
          <span className="block text-[11px] text-muted">{empty ? t('cp.soon') : counts}</span>
        </span>
        <ChevronDown className={cx('size-4 shrink-0 text-muted transition', open && 'rotate-180')} />
      </button>
      {open && (
        empty ? <p className="px-5 pb-3 pl-[3.75rem] text-[12px] text-muted">{t('cp.soonBody')}</p> : (
          <ol className="pb-2">
            {items.map((s) => <Step key={s.key} eid={eid} s={s} current={s.key === current} />)}
            {sims.map((a) => (
              <li key={a.id}>
                <Link to={`/learn/enrolments/${eid}/simulators/${a.id}`} className="flex items-center gap-2.5 py-2 pl-[3.75rem] pr-5 text-[13px] text-ink hover:bg-surface-2">
                  <Box className="size-4 shrink-0 text-muted" aria-hidden />
                  <span className="min-w-0 flex-1 truncate">{a.title}</span>
                  {(a.job?.passed || a.practice?.passed) && <Check className="size-4 shrink-0 text-[#0B7A5C]" aria-label={t('lp.status.done')} />}
                </Link>
              </li>
            ))}
          </ol>
        )
      )}
    </li>
  );
}

function Step({ eid, s, current }: { eid: string; s: TopicStep; current: boolean }) {
  const { t } = useI18n();
  const Icon = s.locked ? Lock : STEP_ICON[s.kind];
  const name = s.kind === 'quiz' ? t('cp.step.quiz') : s.title;
  return (
    <li>
      <Link to={stepHref(eid, s)} aria-current={current ? 'page' : undefined}
        className={cx('flex items-center gap-2.5 py-2 pl-5 pr-5 text-[13px] hover:bg-surface-2', current ? 'border-l-[3px] border-brand bg-brand-soft pl-[1.05rem] font-bold text-brand' : 'text-ink', s.locked && 'text-muted')}>
        <span className="w-8 shrink-0 text-right text-[11px] font-bold tabular-nums text-muted">{s.unit > 0 ? `${s.unit}.${s.index}` : s.index}</span>
        <span className={cx('grid size-6 shrink-0 place-items-center rounded-md', STEP_TONE[s.kind])} aria-hidden><Icon className="size-3.5" /></span>
        <span className="min-w-0 flex-1">
          <span className="block text-[10.5px] font-bold uppercase tracking-wide text-muted">{t(`cp.step.${s.kind}`)}{s.level ? ` · ${t('cp.step.level', { n: s.level })}` : ''}</span>
          <span className="block truncate">{name}</span>
        </span>
        {s.done ? <Check className="size-4 shrink-0 text-[#0B7A5C]" aria-label={t('lp.status.done')} />
          : s.locked ? <span className="sr-only">{t('cp.step.locked')}</span>
          : <span className="shrink-0 text-[11px] text-muted">{s.minutes}m</span>}
      </Link>
    </li>
  );
}

/** P3-3: the mock summative. */
/** U2-2: the mid-course (after the first half of the units) and final assessments in the outline. */
function AssessStop({ eid, s }: { eid: string; s: CourseAssessmentStage }) {
  const { t, locale } = useI18n();
  const status = s.passed ? t('ca.passedBest', { n: s.best ?? 0 })
    : s.next_try_at ? t('ca.tryAgainOn', { date: new Date(s.next_try_at).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'long' }) })
    : `${t('ca.partA', { n: s.questions, min: s.minutes })} ${t('ca.partB', { n: s.jobs })}`;
  return (
    <li className="border-b border-line">
      <Link to={`/learn/enrolments/${eid}/assess/${s.stage}`} className="flex items-center gap-3 px-5 py-3 hover:bg-surface-2">
        <span className={cx('grid size-7 shrink-0 place-items-center rounded-full text-white', s.passed ? 'bg-[#0B7A5C]' : 'bg-[#7C3AED]')}>{s.passed ? <Check className="size-4" /> : <ClipboardCheck className="size-3.5" />}</span>
        <span className="min-w-0 flex-1"><span className="block text-[13px] font-bold text-ink">{t(s.stage === 'mid' ? 'ca.mid' : 'ca.final')}</span><span className="block text-[11px] text-muted">{status}</span></span>
      </Link>
    </li>
  );
}

function Mock({ eid, m }: { eid: string; m: PathMock }) {
  const { t } = useI18n();
  return (
    <li className="border-b border-line">
      <Link to={practiceHref(eid, 'mock', 1)} className="flex items-center gap-3 px-5 py-2.5 hover:bg-surface-2">
        <span className={cx('grid size-7 shrink-0 place-items-center rounded-full text-white', m.done ? 'bg-[#0B7A5C]' : 'bg-nav')}>{m.done ? <Check className="size-4" /> : <Timer className="size-3.5" />}</span>
        <span className="min-w-0 flex-1"><span className="block text-[13px] font-semibold text-ink">{t('pth.mock')}</span><span className="block text-[11px] text-muted">{t('pth.mockLead', { n: m.questions, minutes: m.minutes })}</span></span>
      </Link>
    </li>
  );
}

function Recap({ eid, r }: { eid: string; r: PathRecap }) {
  const { t } = useI18n();
  return (
    <li className="border-b border-line">
      <Link to={practiceHref(eid, 'recap', r.number)} className="flex items-center gap-3 px-5 py-2.5 hover:bg-surface-2">
        <span className={cx('grid size-7 shrink-0 place-items-center rounded-full', r.done ? 'bg-[#0B7A5C] text-white' : 'bg-[#FFF1D6] text-[#9A5B00]')}>{r.done ? <Check className="size-4" /> : <RotateCcw className="size-3.5" />}</span>
        <span className="min-w-0 flex-1"><span className="block text-[13px] font-semibold text-ink">{t('pth.recap', { n: r.number })}</span><span className="block text-[11px] text-muted">{t('pth.recapLead', { units: r.covers.join(', '), n: r.questions })}</span></span>
      </Link>
    </li>
  );
}

/** The right side before anything is opened: what to do next, and the rest of the programme. */
export function CourseOverview() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const pathQ = usePath(eid);
  const p = pathQ.data?.data;
  const activities = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const sims = (activities.data?.data.activities ?? []).filter((a) => a.kind === 'scenario').length;
  // U1-1: Continue opens the first step not yet done, and shows where it sits in its topic.
  const steps = useSteps(eid);
  const label = useStepLabel();
  const n = steps ? stepNeighbours(steps, null).resume : null;
  const topic = n ? (steps ?? []).filter((s) => s.unit === n.unit) : [];
  const unitTitle = n ? (p?.stops.find((s): s is PathUnit => s.type === 'unit' && s.number === n.unit)?.title ?? null) : null;
  const tile = (to: string, Icon: typeof Trophy, title: string, lead: string, tone = 'text-brand') => (
    <Link to={to} className="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3.5 hover:border-brand">
      <Icon className={cx('size-5 shrink-0', tone)} />
      <span className="min-w-0 flex-1"><span className="block font-semibold text-ink">{title}</span><span className="block text-[13px] text-muted">{lead}</span></span>
    </Link>
  );
  return (
    <div className="mx-auto max-w-3xl">
      {pathQ.isError || activities.isError ? <Card className="p-0"><LoadFailed error={pathQ.error ?? activities.error} onRetry={() => { void pathQ.refetch(); void activities.refetch(); }} /></Card>
        : !p || !steps ? <Skeleton className="h-28 rounded-3xl" /> : n ? (
        <div className="relative overflow-hidden rounded-3xl bg-nav p-6 text-white">
          <div aria-hidden className="absolute -right-10 -top-16 size-56 rounded-full bg-brand opacity-50 blur-[70px]" />
          <p className="relative text-[12px] font-bold uppercase tracking-wide text-white/70">
            {t('pth.upNext')}{n.unit > 0 ? ` · ${t('cp.step.where', { unit: n.unit, n: n.index, total: topic.length })}` : ''}
          </p>
          {unitTitle && <p className="relative mt-1 text-[13px] text-white/75">{unitTitle}</p>}
          <p className="relative mt-1 text-[20px] font-bold leading-snug">{label(n)}</p>
          <p className="relative text-[13px] text-white/75">{t('pth.minutes', { n: n.minutes })}</p>
          <div className="relative"><TopicSummary steps={topic} dark /></div>
          <Link to={stepHref(eid, n)} className="relative mt-4 inline-flex items-center gap-2 rounded-xl bg-white px-5 py-2.5 text-[15px] font-bold text-nav hover:brightness-95">
            <Play className="size-4" />{steps.some((s) => s.done) ? t('pth.continue') : t('pth.start')}
          </Link>
        </div>
      ) : (
        <p className="flex items-center gap-2 rounded-2xl bg-[#E6F4EC] p-5 text-[15px] font-semibold text-[#1E7A46]"><Sparkles className="size-5" />{t('pth.allDone')}</p>
      )}
      {p && <ChallengeCard eid={eid} path={p} />}
      <p className="mt-3 text-[13px] text-muted lg:hidden">{t('cp.pickBelow')}</p>
      <p className="mt-3 hidden text-[13px] text-muted lg:block">{t('cp.pickLeft')}</p>
      <div className="mt-6"><RecapCard eid={eid} /></div>
      <h2 className="mt-6 text-[16px] font-bold text-ink">{t('pth.other')}</h2>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        {tile(`/learn/enrolments/${eid}/mastery`, Award, t('pth.mastery'), t('pth.masteryLead'))}
        {tile(`/learn/simulate?e=${eid}`, Box, t('lsec.simulate'), t('cp.simsLead', { n: sims }))}
        {tile(`/learn/enrolments/${eid}/cards`, Layers, t('lsec.cards'), t('lsec.cardsLead'))}
        {tile(`/learn/enrolments/${eid}/assessments`, ClipboardCheck, t('as.title'), t('as.cardLead'))}
        {tile(`/learn/enrolments/${eid}/report`, Trophy, t('rep.title'), t('rep.cardLead'))}
        {sims >= 2 && tile(`/learn/enrolments/${eid}/rush`, Flame, t('rush.title'), t('rush.lead'), 'text-[#F97316]')}
        {tile(`/learn/enrolments/${eid}/attendance`, CalendarCheck, t('ck.title'), t('ck.cardLead'))}
        {tile(`/learn/enrolments/${eid}/checklist`, ListChecks, t('jr.title'), t('jr.cardLead'))}
      </div>
      <Card className="mt-6 p-5"><BadgeList eid={eid} /></Card>
    </div>
  );
}
