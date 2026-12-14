import { useState } from 'react';
import { Link, Outlet, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Award, BookOpen, Box, CalendarCheck, Check, ChevronDown, ClipboardCheck, Flame, Layers, ListChecks, Play, RotateCcw, Sparkles, Timer, Trophy } from 'lucide-react';
import type { LearnActivity, LearnHomeData, LearnPath, PathMock, PathNext, PathRecap, PathUnit } from '@simuwork/core';
import { BadgeList } from '../../components/course/BadgeList';
import { RecapCard } from '../../components/course/RecapCard';
import { Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Filter = 'all' | 'lessons' | 'simulators' | 'todo';
const itemHref = (eid: string, a: { kind: string; id: string }) => `/learn/enrolments/${eid}/${a.kind === 'lesson' ? 'lessons' : 'simulators'}/${a.id}`;
const practiceHref = (eid: string, kind: 'practice' | 'recap' | 'mock', n: number) => `/learn/enrolments/${eid}/practice/${kind}/${n}`;
const nextHref = (eid: string, n: PathNext) => (n.kind === 'practice' ? practiceHref(eid, 'practice', n.unit) : n.kind === 'recap' ? practiceHref(eid, 'recap', n.checkpoint) : n.kind === 'mock' ? practiceHref(eid, 'mock', 1) : itemHref(eid, n));

export function usePath(eid: string) {
  return useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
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
          {p ? <Contents key={eid} eid={eid} path={p} current={aid ?? null} /> : <div className="space-y-2 p-5"><Skeleton className="h-12" /><Skeleton className="h-12" /><Skeleton className="h-12" /></div>}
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
  const withCurrent = current ? units.find((u) => [...u.lessons, ...u.simulators].some((a) => a.id === current))?.number : undefined;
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
          ? <Module key={`u${s.number}`} eid={eid} u={s} open={open.has(s.number)} onToggle={() => toggle(s.number)} filter={filter} current={current} />
          : filter === 'all' || filter === 'todo' ? (s.done && filter === 'todo' ? null : s.type === 'mock' ? <Mock key="mock" eid={eid} m={s} /> : <Recap key={`r${s.number}`} eid={eid} r={s} />) : null)}
      </ol>
    </>
  );
}

function Module({ eid, u, open, onToggle, filter, current }: { eid: string; u: PathUnit; open: boolean; onToggle: () => void; filter: Filter; current: string | null }) {
  const { t } = useI18n();
  const keep = (a: LearnActivity) => filter === 'all' || (filter === 'lessons' && a.kind === 'lesson') || (filter === 'simulators' && a.kind === 'scenario') || (filter === 'todo' && a.status !== 'done');
  const items = [...u.lessons, ...u.simulators].filter(keep);
  const showCheck = !!u.check && (filter === 'all' || (filter === 'todo' && !u.check.done));
  const empty = u.lessons.length + u.simulators.length === 0 && !u.check;
  if (filter !== 'all' && items.length === 0 && !showCheck) return null;
  const title = u.number === 0 ? t('pth.more') : u.title ?? t('pth.unit', { n: u.number });
  const counts = [
    u.lessons.length > 0 && t('cp.lessons', { n: u.lessons.length }),
    u.simulators.length > 0 && t('cp.simulators', { n: u.simulators.length }),
    u.check && t('cp.check'),
    u.credits && `${u.credits} cr`,
  ].filter(Boolean).join(' · ');
  return (
    <li className={cx('border-b border-line', open && !empty && 'bg-brand-soft/30')}>
      <button type="button" onClick={onToggle} aria-expanded={open} className="flex w-full items-center gap-3 px-5 py-3 text-left hover:bg-surface-2">
        <span className={cx('grid size-7 shrink-0 place-items-center rounded-full border-2 text-[12px] font-bold',
          u.done ? 'border-[#0B7A5C] bg-[#0B7A5C] text-white' : empty ? 'border-dashed border-line text-muted' : u.started ? 'border-brand text-brand' : 'border-line text-ink')}>
          {u.done ? <Check className="size-4" /> : u.number || '+'}
        </span>
        <span className="min-w-0 flex-1">
          <span className={cx('block text-[13px] font-semibold leading-snug', empty ? 'text-muted' : 'text-ink')}>{title}</span>
          <span className="block text-[11px] text-muted">{empty ? t('cp.soon') : counts}{!empty && !u.done && u.percent > 0 ? ` · ${u.percent}%` : ''}</span>
        </span>
        <ChevronDown className={cx('size-4 shrink-0 text-muted transition', open && 'rotate-180')} />
      </button>
      {open && (
        empty ? <p className="px-5 pb-3 pl-[3.75rem] text-[12px] text-muted">{t('cp.soonBody')}</p> : (
          <ul className="pb-2">
            {items.map((a) => <Item key={a.id} eid={eid} a={a} current={a.id === current} />)}
            {showCheck && u.check && (
              <li>
                <Link to={practiceHref(eid, 'practice', u.number)} className="flex items-center gap-2.5 py-2 pl-[3.75rem] pr-5 text-[13px] text-ink hover:bg-surface-2">
                  <span className={cx('size-4 shrink-0 rounded-full border-2', u.check.done ? 'border-[#0B7A5C] bg-[#0B7A5C]' : 'border-line')} aria-hidden />
                  <span className="min-w-0 flex-1 truncate">{t('pth.checkTitle', { n: u.check.questions })}</span>
                  <ClipboardCheck className="size-3.5 shrink-0 text-muted" aria-hidden />
                </Link>
              </li>
            )}
          </ul>
        )
      )}
    </li>
  );
}

function Item({ eid, a, current }: { eid: string; a: LearnActivity; current: boolean }) {
  const { t } = useI18n();
  const Icon = a.kind === 'lesson' ? BookOpen : Box;
  return (
    <li>
      <Link to={itemHref(eid, a)} aria-current={current ? 'page' : undefined}
        className={cx('flex items-center gap-2.5 py-2 pl-[3.75rem] pr-5 text-[13px] hover:bg-surface-2', current ? 'border-l-[3px] border-brand bg-brand-soft pl-[3.55rem] font-bold text-brand' : 'text-ink')}>
        <span className={cx('size-4 shrink-0 rounded-full border-2', a.status === 'done' ? 'border-[#0B7A5C] bg-[#0B7A5C]' : a.status === 'started' || current ? 'border-brand' : 'border-line')}
          aria-label={t(`lp.status.${a.status}`)} />
        <span className="min-w-0 flex-1 truncate">{a.title}</span>
        <span className="flex shrink-0 items-center gap-1 text-[11px] text-muted"><Icon className="size-3.5" aria-label={t(a.kind === 'lesson' ? 'lp.lesson' : 'lp.simulator')} />{a.minutes}m</span>
      </Link>
    </li>
  );
}

/** P3-3: the mock summative. */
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
  const p = usePath(eid).data?.data;
  const activities = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const sims = (activities.data?.data.activities ?? []).filter((a) => a.kind === 'scenario').length;
  const n = p?.next;
  const nextTitle = !n ? null : n.kind === 'practice' ? t('pth.nextPractice', { n: n.unit }) : n.kind === 'recap' ? t('pth.nextRecap', { n: n.checkpoint }) : n.kind === 'mock' ? t('pth.mock') : n.title;
  const tile = (to: string, Icon: typeof Trophy, title: string, lead: string, tone = 'text-brand') => (
    <Link to={to} className="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3.5 hover:border-brand">
      <Icon className={cx('size-5 shrink-0', tone)} />
      <span className="min-w-0 flex-1"><span className="block font-semibold text-ink">{title}</span><span className="block text-[13px] text-muted">{lead}</span></span>
    </Link>
  );
  return (
    <div className="mx-auto max-w-3xl">
      {!p ? <Skeleton className="h-28 rounded-3xl" /> : n ? (
        <Link to={nextHref(eid, n)} className="relative flex items-center gap-5 overflow-hidden rounded-3xl bg-nav p-6 text-white hover:brightness-110">
          <div aria-hidden className="absolute -right-10 -top-16 size-56 rounded-full bg-brand opacity-50 blur-[70px]" />
          <span className="relative grid size-14 shrink-0 place-items-center rounded-full bg-white/15"><Play className="size-7" /></span>
          <span className="relative min-w-0 flex-1">
            <span className="block text-[12px] font-bold uppercase tracking-wide text-white/70">{t('pth.upNext')}{'unit' in n && n.unit > 0 ? ` · ${t('pth.unit', { n: n.unit })}` : ''}</span>
            <span className="block text-[20px] font-bold leading-snug">{nextTitle}</span>
            <span className="block text-[13px] text-white/75">{t('pth.minutes', { n: n.minutes })}</span>
          </span>
          <span className="relative rounded-xl bg-white px-4 py-2 text-[14px] font-bold text-nav">{'started' in n && n.started ? t('pth.continue') : t('pth.start')}</span>
        </Link>
      ) : (
        <p className="flex items-center gap-2 rounded-2xl bg-[#E6F4EC] p-5 text-[15px] font-semibold text-[#1E7A46]"><Sparkles className="size-5" />{t('pth.allDone')}</p>
      )}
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
