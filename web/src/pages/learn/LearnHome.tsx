import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, Box, CalendarClock, ClipboardCheck, ClipboardList, Flame, Layers, Lock, MapPin, Play, PlayCircle, QrCode, Radio, Sparkles, Star, Target, Users, Wifi } from 'lucide-react';
import type { LearnAssessmentItem, LearnEnrolment, LearnHomeData, LearnPath, LearnRewards, LearnToday, TopicStep } from '@simuwork/core';
import { ChallengeCard } from '../../components/course/ChallengeCard';
import { STEP_ICON, STEP_TONE, stepHref, useStepLabel, useSteps } from '../../lib/steps';
import { useSignedIn } from '../../app/access';
import { Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { greetingKey } from '../../lib/time';

const itemHref = (eid: string, a: { kind: string; id: string }) => `/learn/enrolments/${eid}/${a.kind === 'lesson' ? 'lessons' : 'simulators'}/${a.id}`;

/**
 * Learner home (Srini, 13 Dec 2026: "like the leaders"; U1-3, 16 Dec 2026: the approved v3 dashboard). One Continue at
 * the top that opens the next step of the topic path, a new challenge when one is open, what is coming up (the next
 * steps), today's goal and streak, and skills by outcome with what to practise. Joining a class by code stays.
 */
export default function LearnHome() {
  const session = useSignedIn();
  const { t, locale } = useI18n();
  const [now] = useState(() => new Date());
  const first = session.user.name.split(' ')[0] ?? session.user.name;
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const data = home.data?.data;
  // The programme the learner is busiest with: started, with something to do next.
  const main = data ? (data.enrolments.find((e) => e.started && e.next) ?? data.enrolments.find((e) => e.started) ?? data.enrolments[0] ?? null) : null;

  return (
    <div className="sw-in mx-auto max-w-6xl">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-[13px] font-semibold text-muted">{now.toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long' })}</p>
          <h1 className="mt-1 text-[28px] font-bold tracking-tight text-ink">{t(greetingKey(now.getHours()), { name: first })}</h1>
        </div>
        {data?.learner && data.learner.qcto_missing > 0 && (
          <Link to="/learn/details" className="flex items-center gap-2 rounded-full border border-[#F5C26B] bg-[#FFF7E6] px-3.5 py-1.5 text-[13px] text-[#7A4A00] hover:brightness-[0.98] dark:border-[#9A5B00] dark:bg-[#9A5B00]/20 dark:text-[#F5C26B]">
            <ClipboardList className="size-4 shrink-0" />
            <span><span className="font-semibold">{t('lh.detailsTitle')}</span> {t('lh.detailsBody', { n: data.learner.qcto_missing })}</span>
            <ArrowRight className="size-3.5 shrink-0" />
          </Link>
        )}
      </div>

      {data?.enrolments.filter((e) => e.class).map((e) => (
        <Link key={e.id} to={`/learn/enrolments/${e.id}/simulators/${e.class!.activity_id}?class=${e.class!.id}&mode=${e.class!.mode}`} className="mt-5 flex items-center gap-3 rounded-2xl border-2 border-[#16A34A] bg-[#ECFDF3] px-4 py-3 text-[#14532D] hover:brightness-95">
          <Radio className="size-6 shrink-0 animate-pulse" />
          <span className="flex-1"><span className="block text-[12px] font-bold uppercase tracking-wide">{t('sim.classNow')}</span><span className="block font-semibold">{e.class!.title}</span></span>
          <span className="font-bold">{t('sim.joinClass')}</span>
        </Link>
      ))}

      {!data ? <Skeleton className="mt-6 h-44 rounded-3xl" /> : !main ? <div className="mt-6"><Welcome /></div> : (
        <>
          <Hero e={main} />
          {main.started && <Challenge eid={main.id} />}
          <div className="mt-7 grid gap-6 lg:grid-cols-[2fr_1fr]">
            <div className="min-w-0">
              {main.started && <ComingUp e={main} />}
              <h2 className={cx('text-[16px] font-bold text-ink', main.started && 'mt-7')}>{t('lh2.programmes')}</h2>
              <div className="mt-3 grid gap-4 sm:grid-cols-2">{data.enrolments.map((e) => <ProgrammeCard key={e.id} e={e} />)}</div>
            </div>
            {main.started && <div className="flex flex-col gap-6"><Today e={main} /><Skills eid={main.id} /></div>}
          </div>
        </>
      )}

      <JoinByCode />
    </div>
  );
}

function Hero({ e }: { e: LearnEnrolment }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const steps = useSteps(e.id);
  const label = useStepLabel();
  const start = useMutation({
    mutationFn: () => api(`/learn/enrolments/${e.id}/start`, { method: 'POST' }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['learn-home'] }); toast(t('lh.started')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const date = (d: string) => new Date(d).toLocaleDateString(locale, { day: 'numeric', month: 'long', year: 'numeric' });
  // U1-3: Continue opens the next step of the topic path (lesson, guided, practice, real job or quiz).
  const step = steps?.find((s) => !s.done && !s.locked) ?? null;
  const n = e.next;
  const Icon = step ? STEP_ICON[step.kind] : Play;
  return (
    <section aria-label={t('lh.continue')} className="relative mt-6 overflow-hidden rounded-3xl bg-nav p-6 text-white sm:p-7">
      <div aria-hidden className="absolute -right-16 -top-24 size-72 rounded-full bg-brand opacity-60 blur-[90px]" />
      <div className="relative flex flex-col gap-6 sm:flex-row sm:items-center">
        <div className="min-w-0 flex-1">
          <p className="text-[12px] font-bold uppercase tracking-wide text-[#A5B4FC]">
            {t(e.progress > 0 || (n?.started ?? false) ? 'lh.continue' : 'lh.startHere')} · {e.programme.title}{step && step.unit > 0 ? ` · ${t('pth.unit', { n: step.unit })}` : ''}
          </p>
          {e.started && step ? (
            <>
              <p className="mt-1.5 flex items-center gap-2 text-[24px] font-bold leading-tight"><Icon className="size-6 shrink-0" aria-hidden />{label(step)}</p>
              <p className="mt-1 text-[14px] text-white/75">{t('lh3.stepOf', { n: step.index })}{step.minutes ? ` · ${t('lp.minutes', { n: step.minutes })}` : ''}{step.level ? ` · ${t('cp.step.level', { n: step.level })}` : ''}</p>
              <div className="mt-5 flex flex-wrap gap-2.5">
                <Link to={stepHref(e.id, step)} className="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-2.5 text-[15px] font-bold text-nav hover:brightness-95"><Play className="size-4" />{t(e.progress > 0 ? 'pth.continue' : 'pth.start')}</Link>
                <Link to={`/learn/enrolments/${e.id}`} className="inline-flex items-center gap-2 rounded-xl bg-white/12 px-5 py-2.5 text-[15px] font-semibold text-white hover:bg-white/20">{t('lh2.openCourse')}</Link>
              </div>
            </>
          ) : e.started && n ? (
            <>
              <p className="mt-1.5 text-[24px] font-bold leading-tight">{n.title}</p>
              <div className="mt-5 flex flex-wrap gap-2.5">
                <Link to={itemHref(e.id, n)} className="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-2.5 text-[15px] font-bold text-nav hover:brightness-95"><Play className="size-4" />{t(n.started ? 'pth.continue' : 'pth.start')}</Link>
                <Link to={`/learn/enrolments/${e.id}`} className="inline-flex items-center gap-2 rounded-xl bg-white/12 px-5 py-2.5 text-[15px] font-semibold text-white hover:bg-white/20">{t('lh2.openCourse')}</Link>
              </div>
            </>
          ) : e.started ? (
            steps ? <p className="mt-2 flex items-center gap-2 text-[16px] text-white/85"><Sparkles className="size-5 shrink-0" />{t('lh.comingSoon')}</p> : <Skeleton className="mt-3 h-16 rounded-xl bg-white/10" />
          ) : (
            <>
              <p className="mt-1.5 text-[24px] font-bold leading-tight">{e.programme.title}</p>
              <Button className="mt-5" size="lg" icon={<PlayCircle className="size-5" />} loading={start.isPending} onClick={() => start.mutate()}>{t('lh.start')}</Button>
              {e.seat_returns_on && <p className="mt-2 text-[13px] text-white/70">{t('lh.startBy', { date: date(e.seat_returns_on) })}</p>}
            </>
          )}
        </div>
        <Ring percent={e.progress} label={t('lh.progress')} />
      </div>
    </section>
  );
}

/** U1-3: a new challenge (a harder real job, three days after passing one) right under Continue. */
function Challenge({ eid }: { eid: string }) {
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  return path.data ? <ChallengeCard eid={eid} path={path.data.data} /> : null;
}

function Ring({ percent, label }: { percent: number; label: string }) {
  const r = 34;
  const c = 2 * Math.PI * r;
  return (
    <div className="flex shrink-0 flex-col items-center" role="img" aria-label={`${label}: ${percent}%`}>
      <span className="relative size-24">
        <svg viewBox="0 0 80 80" className="absolute inset-0 -rotate-90" aria-hidden>
          <circle cx="40" cy="40" r={r} fill="none" strokeWidth="8" className="stroke-white/15" />
          <circle cx="40" cy="40" r={r} fill="none" strokeWidth="8" strokeLinecap="round" stroke="#A5B4FC" strokeDasharray={c} strokeDashoffset={c * (1 - percent / 100)} />
        </svg>
        <span className="absolute inset-0 grid place-items-center text-[20px] font-bold">{percent}%</span>
      </span>
      <span className="mt-1 text-[12px] text-white/70">{label}</span>
    </div>
  );
}

function ProgrammeCard({ e }: { e: LearnEnrolment }) {
  const { t, locale } = useI18n();
  const [now] = useState(() => Date.now());
  const notYet = new Date(e.starts_on).getTime() > now;
  const date = (d: string) => new Date(d).toLocaleDateString(locale, { day: 'numeric', month: 'long', year: 'numeric' });
  return (
    <Link to={`/learn/enrolments/${e.id}`} className="group flex gap-4 rounded-2xl border border-line bg-surface p-5 transition hover:border-brand hover:shadow-sm">
      <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-soft font-mono text-[14px] font-bold text-brand">{e.programme.prefix}</span>
      <span className="min-w-0 flex-1">
        <h3 className="text-[16px] font-bold leading-snug text-ink">{e.programme.title}</h3>
        <span className="block text-[12px] text-muted">{e.cohort.name} · {t('lh.version', { n: e.version })}</span>
        <span className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[12px] text-muted">
          <span className="flex items-center gap-1"><MapPin className="size-3.5" />{e.cohort.centre}</span>
          {e.cohort.facilitators.length > 0 && <span className="flex items-center gap-1"><Users className="size-3.5" />{e.cohort.facilitators.map((f) => <span key={f}>{f}</span>)}</span>}
          <span className="flex items-center gap-1"><CalendarClock className="size-3.5" />{notYet ? t('lh.startsOn', { date: date(e.starts_on) }) : e.days_left !== null ? t('lh.daysLeft', { n: e.days_left }) : t('lh.noEnd')}</span>
        </span>
        <span className="mt-3 block h-2 overflow-hidden rounded-full bg-surface-2"><span className="block h-full rounded-full bg-brand" style={{ width: `${e.progress}%` }} /></span>
        <span className="mt-1.5 flex justify-between gap-2 text-[12px] text-muted">
          <span className="truncate">{e.next ? t('lh2.next', { title: e.next.title }) : e.started ? t('lh2.allDone') : t('lh2.notStarted')}</span>
          <span className="shrink-0 font-semibold text-ink">{e.progress}%</span>
        </span>
      </span>
    </Link>
  );
}

/** U1-3: the next steps after Continue, in path order, with their kind and level (locked ones show why). */
function ComingUp({ e }: { e: LearnEnrolment }) {
  const { t } = useI18n();
  const steps = useSteps(e.id);
  const label = useStepLabel();
  if (!steps) return <Skeleton className="h-40 rounded-2xl" />;
  const at = steps.findIndex((s) => !s.done && !s.locked);
  const items: TopicStep[] = at < 0 ? [] : steps.slice(at + 1).filter((s) => !s.done).slice(0, 4);
  if (items.length === 0) return null;
  return (
    <>
      <h2 className="text-[16px] font-bold text-ink">{t('lh3.comingUp')}</h2>
      <Card className="mt-3 overflow-hidden p-0">
        <ul className="divide-y divide-line">
          {items.map((s) => {
            const Icon = STEP_ICON[s.kind];
            const body = (
              <>
                <span className={cx('grid size-9 shrink-0 place-items-center rounded-xl', STEP_TONE[s.kind])}><Icon className="size-4" /></span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold text-ink">{label(s)}</span>
                  <span className="block text-[12px] text-muted">{s.unit > 0 ? `${t('pth.unit', { n: s.unit })} · ` : ''}{t('lh3.stepOf', { n: s.index })}{s.minutes ? ` · ${t('lp.minutes', { n: s.minutes })}` : ''}{s.level ? ` · ${t('cp.step.level', { n: s.level })}` : ''}</span>
                </span>
                {s.locked && <Lock className="size-4 shrink-0 text-muted" aria-label={t('lh3.locked')} />}
              </>
            );
            return <li key={s.key}>{s.locked ? <div className="flex items-center gap-3 px-4 py-3 opacity-70">{body}</div> : <Link to={stepHref(e.id, s)} className="flex items-center gap-3 px-4 py-3 hover:bg-surface-2">{body}</Link>}</li>;
          })}
        </ul>
      </Card>
    </>
  );
}

/** U1-3: today's goal (a ring), the streak, the weekly goal and stars, flashcards due and open assessments. */
function Today({ e }: { e: LearnEnrolment }) {
  const { t, locale } = useI18n();
  const today = useQuery({ queryKey: ['learn-today', e.id, locale], queryFn: async () => (await api<{ data: LearnToday }>(`/learn/enrolments/${e.id}/today?locale=${locale}`)).data });
  const tasks = useQuery({ queryKey: ['learn-assessments', e.id], queryFn: () => api<{ data: LearnAssessmentItem[] }>(`/learn/enrolments/${e.id}/assessments`) });
  const open = (tasks.data?.data ?? []).filter((x) => x.result !== 'competent').slice(0, 3);
  const r = e.rewards;
  const stat = (Icon: typeof Flame, value: string, label: string, tone: string) => (
    <div className="rounded-xl bg-surface-2 px-3 py-2.5"><span className="flex items-center gap-1.5 text-[18px] font-bold text-ink"><Icon className={cx('size-4', tone)} />{value}</span><span className="text-[12px] text-muted">{label}</span></div>
  );
  return (
    <aside aria-label={t('lh3.today')}>
      <h2 className="text-[16px] font-bold text-ink">{t('lh3.today')}</h2>
      <Card className="mt-3 p-4">
        {r?.today && (
          <div className="mb-3 flex items-center gap-3">
            <DayRing done={r.today.done} goal={r.today.goal} />
            <p className="text-[14px] text-ink">{r.today.done >= r.today.goal ? t('lh3.goalMet') : t('lh3.goalLeft', { n: r.today.goal - r.today.done })}</p>
          </div>
        )}
        {r && (
          <div className="grid grid-cols-3 gap-2">
            {stat(Flame, String(r.streak.days), t('lh2.streak'), 'text-[#F97316]')}
            {stat(Target, `${r.week.done}/${r.week.goal}`, t('lh2.goal'), 'text-brand')}
            {stat(Star, String(r.stars.earned), t('lh2.stars'), 'text-[#E5A100]')}
          </div>
        )}
        {today.data && today.data.cards_due > 0 && (
          <Link to={`/learn/enrolments/${e.id}/cards`} className="mt-3 flex items-center gap-3 rounded-xl bg-nav px-3.5 py-3 text-white hover:brightness-110">
            <Layers className="size-5 shrink-0" />
            <span className="flex-1"><span className="block text-[14px] font-semibold">{t('pth.cards', { n: today.data.cards_due })}</span><span className="block text-[12px] text-white/70">{t('lsec.cardsLead')}</span></span>
            <ArrowRight className="size-4" />
          </Link>
        )}
        {today.data && (
          <p className="mt-3 text-[12px] text-muted">{t('pth.weekLessons', { n: today.data.week.lessons })} · {t('pth.weekSims', { n: today.data.week.simulators })}</p>
        )}
        <p className="mt-4 text-[13px] font-bold text-ink">{t('lh2.assessments')}</p>
        {open.length === 0 ? <p className="mt-1 text-[13px] text-muted">{t('lh2.noAssessments')}</p> : (
          <ul className="mt-1.5 grid gap-1.5">
            {open.map((x) => (
              <li key={x.id}>
                <Link to={`/learn/enrolments/${e.id}/assessments`} className="flex items-center gap-2.5 rounded-xl px-2 py-1.5 hover:bg-surface-2">
                  <ClipboardCheck className="size-4 shrink-0 text-brand" />
                  <span className="min-w-0 flex-1 truncate text-[13px] text-ink">{x.title}</span>
                  {x.result === 'not_yet' && <span className="text-[11px] font-semibold text-[#B42318]">{t('lh2.tryAgain')}</span>}
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </aside>
  );
}

function DayRing({ done, goal }: { done: number; goal: number }) {
  const { t } = useI18n();
  const r = 20;
  const c = 2 * Math.PI * r;
  const f = Math.min(1, done / Math.max(1, goal));
  return (
    <span className="relative size-14 shrink-0" role="img" aria-label={t('lh3.ring', { done, goal })}>
      <svg viewBox="0 0 48 48" className="absolute inset-0 -rotate-90" aria-hidden>
        <circle cx="24" cy="24" r={r} fill="none" strokeWidth="6" className="stroke-surface-2" />
        <circle cx="24" cy="24" r={r} fill="none" strokeWidth="6" strokeLinecap="round" className={f >= 1 ? 'stroke-[#0B7A5C]' : 'stroke-brand'} strokeDasharray={c} strokeDashoffset={c * (1 - f)} />
      </svg>
      <span className="absolute inset-0 grid place-items-center text-[13px] font-bold text-ink">{done}/{goal}</span>
    </span>
  );
}

const SKILL_ORDER = { weak: 0, growing: 1, untried: 2, strong: 3 } as const;
const SKILL_TONE = { weak: 'bg-[#FDE8E7] text-[#B42318]', growing: 'bg-[#FFF1DB] text-[#B45309]', untried: 'bg-surface-2 text-muted', strong: 'bg-[#E7F6F0] text-[#0B7A5C]' } as const;

/** U1-3: skills by outcome, the ones that need work first, each with the simulator that trains it. */
function Skills({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-rewards', eid], queryFn: () => api<{ data: LearnRewards }>(`/learn/enrolments/${eid}/rewards`) });
  const list = [...(q.data?.data.strengths ?? [])].sort((a, b) => SKILL_ORDER[a.status] - SKILL_ORDER[b.status]).slice(0, 4);
  if (!q.data || list.length === 0) return null;
  return (
    <section aria-label={t('lh3.skills')}>
      <h2 className="text-[16px] font-bold text-ink">{t('lh3.skills')}</h2>
      <Card className="mt-3 p-4">
        <ul className="grid gap-2.5">
          {list.map((o) => (
            <li key={o.outcome} className="flex items-start gap-2.5">
              <span className={cx('shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold', SKILL_TONE[o.status])}>{t(`rw.st.${o.status}`)}</span>
              <span className="min-w-0 flex-1 text-[13px] leading-snug text-ink">{o.text}</span>
              {o.status !== 'strong' && <Link to={`/learn/enrolments/${eid}/simulators/${o.practise}?run=practice`} className="shrink-0 text-[12px] font-semibold text-brand hover:underline">{t('rw.practise')}</Link>}
            </li>
          ))}
        </ul>
        <Link to="/learn/progress" className="mt-3 inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline">{t('lh3.allSkills')}<ArrowRight className="size-3.5" /></Link>
      </Card>
    </section>
  );
}

function Welcome() {
  const { t } = useI18n();
  return (
    <Card className="relative overflow-hidden p-0">
      <div className="relative h-40 overflow-hidden bg-nav">
        <div aria-hidden className="absolute -left-10 top-6 size-56 rounded-full bg-brand opacity-60 blur-[70px]" />
        <div aria-hidden className="absolute -right-6 -top-10 size-48 rounded-full bg-accent opacity-40 blur-[70px]" />
        <div aria-hidden className="absolute inset-0 flex items-center justify-center gap-5">
          {[Box, PlayCircle, Sparkles].map((Icon, i) => (
            <span key={i} className="flex size-16 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white backdrop-blur-md" style={{ transform: `translateY(${i === 1 ? -10 : 6}px) rotate(${(i - 1) * 6}deg)` }}><Icon className="size-7" /></span>
          ))}
        </div>
      </div>
      <div className="p-6">
        <p className="text-[15px] text-ink">{t('lh.none')}</p>
        <p className="mt-3 flex items-center gap-2 text-[13px] text-muted"><Wifi className="size-4" /> {t('home.learnTip')}</p>
      </div>
    </Card>
  );
}

function JoinByCode() {
  const { t } = useI18n();
  const navigate = useNavigate();
  const [code, setCode] = useState('');
  const submit = (e: FormEvent) => { e.preventDefault(); if (code.trim().length >= 6) void navigate(`/learn/join/${code.trim().toUpperCase()}`); };
  return (
    <form onSubmit={submit} className="mt-8 flex flex-col gap-3 rounded-2xl border border-dashed border-line p-5 sm:flex-row sm:items-center">
      <QrCode className="size-6 shrink-0 text-muted" />
      <div className="flex-1"><p className="text-[14px] font-semibold text-ink">{t('lh.joinTitle')}</p><p className="text-[13px] text-muted">{t('lh.joinBody')}</p></div>
      <label className="sr-only" htmlFor="join-code">{t('lh.joinCode')}</label>
      <input id="join-code" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} maxLength={12} placeholder="ABCD2345" className={`${inputClass} font-mono tracking-widest sm:w-40`} />
      <Button type="submit" variant="secondary" disabled={code.trim().length < 6}>{t('join.button')}</Button>
    </form>
  );
}
