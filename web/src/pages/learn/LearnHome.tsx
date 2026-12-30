import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, Box, Check, MessageSquare, ClipboardCheck, ClipboardList, FileText, Lock, Monitor, Play, PlayCircle, QrCode, Radio, Sparkles, Target, Users, Wifi, X } from 'lucide-react';
import type { CourseAssessmentStage, LearnEnrolment, LearnHomeData, LearnPath, LearnRewards, PathUnit, TopicStep } from '@simuwork/core';
import { useMessages } from '../../components/shell/LearnerBar';
import { ChallengeCard } from '../../components/course/ChallengeCard';
import { InductionPrompt } from '../../components/learn/InductionPrompt';
import { TopicSummary } from '../../components/course/TopicSummary';
import { STEP_ICON, STEP_TONE, stepHref, useStepLabel, useSteps } from '../../lib/steps';
import { useSignedIn } from '../../app/access';
import { Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { StillHere } from '../../components/learn/StillHere';
import { greetingKey } from '../../lib/time';
import { intlLocale } from '@simuwork/core';

const itemHref = (eid: string, a: { kind: string; id: string }) => `/learn/enrolments/${eid}/${a.kind === 'lesson' ? 'lessons' : 'simulators'}/${a.id}`;

/**
 * Learner home (Srini, 13 Dec 2026: "like the leaders"; U1-3, 16 Dec 2026: the approved v3 dashboard). One Continue at
 * the top that opens the next step of the topic path, a new challenge when one is open, what is coming up (the next
 * steps), today's goal and streak, and skills by outcome with what to practise. Joining a class by code stays.
 */
export default function LearnHome() {
  const session = useSignedIn();
  const { t } = useI18n();
  const [now] = useState(() => new Date());
  const first = session.user.name.split(' ')[0] ?? session.user.name;
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const data = home.data?.data;
  // The programme the learner is busiest with: started, with something to do next.
  const main = data ? (data.enrolments.find((e) => e.started && e.next) ?? data.enrolments.find((e) => e.started) ?? data.enrolments[0] ?? null) : null;

  return (
    <div className="sw-in mx-auto max-w-[1180px]">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <h1 className="text-[28px] font-bold tracking-tight text-ink">{t(greetingKey(now.getHours()), { name: first })}</h1>
        <div className="flex flex-wrap items-center gap-2">
        <Link to="/learn/documents" className="flex items-center gap-1.5 rounded-full border border-line bg-surface px-3.5 py-1.5 text-[13px] font-semibold text-ink hover:border-brand/50"><FileText className="size-4 text-brand" aria-hidden />{t('wal.entry')}</Link>
        {data?.learner && data.learner.qcto_missing > 0 && (
          <Link to="/learn/details" className="flex items-center gap-2 rounded-full border border-[#F5C26B] bg-[#FFF7E6] px-3.5 py-1.5 text-[13px] text-[#7A4A00] hover:brightness-[0.98] dark:border-[#9A5B00] dark:bg-[#9A5B00]/20 dark:text-[#F5C26B]">
            <ClipboardList className="size-4 shrink-0" />
            <span><span className="font-semibold">{t('lh.detailsTitle')}</span> {t('lh.detailsBody', { n: data.learner.qcto_missing })}</span>
            <ArrowRight className="size-3.5 shrink-0" />
          </Link>
        )}
        </div>
      </div>

      <InductionPrompt />
      <StillHere />
      {data?.learner?.check_in_phone && <PhoneApprovedNotice phone={data.learner.check_in_phone} />}
      {data?.enrolments.filter((e) => e.class).map((e) => (
        <Link key={e.id} to={`/learn/enrolments/${e.id}/simulators/${e.class!.activity_id}?class=${e.class!.id}&mode=${e.class!.mode}`} className="mt-5 flex items-center gap-3 rounded-2xl border-2 border-[#16A34A] bg-[#ECFDF3] px-4 py-3 text-[#14532D] hover:brightness-95">
          <Radio className="size-6 shrink-0 animate-pulse" />
          <span className="flex-1"><span className="block text-[12px] font-bold uppercase tracking-wide">{t('sim.classNow')}</span><span className="block font-semibold">{e.class!.title}</span></span>
          <span className="font-bold">{t('sim.joinClass')}</span>
        </Link>
      ))}

      {!data ? <Skeleton className="mt-6 h-44 rounded-3xl" /> : !main ? <div className="mt-6"><Welcome /></div> : (
        // U5-1 (approved preview L1, 15 Dec 2026): left, Continue, the challenge and what is coming up, my courses;
        // right, today's goal, my skills and the skills passport.
        <div className="mt-5 grid gap-5 lg:grid-cols-[1fr_380px]">
          <div className="flex min-w-0 flex-col gap-5">
            <Hero e={main} />
            {main.started && (
              <div className="grid items-start gap-5 md:grid-cols-2 [&>*:only-child]:md:col-span-2">
                <Challenge eid={main.id} />
                <ComingUp e={main} />
              </div>
            )}
            {/* U5-1b (preview L2): on a phone, today's goal comes straight after the challenge and Coming up. */}
            {main.started && <div className="lg:hidden"><Today e={main} /></div>}
            <MyCourses enrolments={data.enrolments} />
          </div>
          {main.started && <div className="flex flex-col gap-5"><div className="hidden lg:block"><Today e={main} /></div><Skills eid={main.id} /></div>}
        </div>
      )}

      <JoinByCode />
    </div>
  );
}

const CARD = 'rounded-2xl border border-line bg-surface p-5';
const EYEBROW = 'text-[12px] font-bold uppercase tracking-wide text-muted';

/** The topic's units by number, for titles. */
function useUnits(eid: string) {
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  const units = new Map((path.data?.data.stops ?? []).filter((s): s is PathUnit => s.type === 'unit').map((u) => [u.number, u]));
  return { path: path.data?.data ?? null, units };
}

/**
 * U5-1: Continue where you left off. The programme on the left; on the right the topic, the next step, the topic's step
 * pills (done, now, to do) and one big Continue, with the course outline beside it.
 */
function Hero({ e }: { e: LearnEnrolment }) {
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const toast = useToast();
  const qc = useQueryClient();
  const steps = useSteps(e.id);
  const label = useStepLabel();
  const { units } = useUnits(e.id);
  const start = useMutation({
    mutationFn: () => api(`/learn/enrolments/${e.id}/start`, { method: 'POST' }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['learn-home'] }); toast(t('lh.started')); },
    onError: (err) => (err instanceof ApiError && err.errors.induction ? navigate(`/learn/enrolments/${e.id}/induction`) : toast(t('common.error'), 'error')), // 5c-3
  });
  const date = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'long', year: 'numeric' });
  const step = steps?.find((s) => !s.done && !s.locked) ?? null;
  const topic = step ? (steps ?? []).filter((s) => s.unit === step.unit) : [];
  const unit = step ? units.get(step.unit) : undefined;
  const n = e.next;
  const Icon = step ? STEP_ICON[step.kind] : Play;
  return (
    <section aria-label={t('lh.continue')} className="grid overflow-hidden rounded-2xl border-2 border-brand bg-surface md:grid-cols-[260px_1fr]">
      <div className="relative flex min-h-36 flex-col justify-end overflow-hidden bg-gradient-to-br from-[#0F2A3D] to-[#123247] p-5 text-white">
        <Monitor aria-hidden className="mb-2 size-12 text-[#93C5FD]" />
        <p className="text-[13px] text-white/80">{e.programme.title}</p>
        <p className="text-[12px] text-white/60">{e.cohort.name}{e.cohort.facilitators.length > 0 && <> · <Users className="inline size-3.5" aria-hidden /> {e.cohort.facilitators.join(', ')}</>}</p>
        <span className="mt-3 block h-1.5 overflow-hidden rounded-full bg-white/15"><span className="block h-full rounded-full bg-[#93C5FD]" style={{ width: `${e.progress}%` }} /></span>
        <span className="mt-1 text-[12px] text-white/70">{t('lh4.done', { n: e.progress })}</span>
      </div>
      <div className="p-5 sm:p-6">
        <p className={EYEBROW}>{t(e.progress > 0 || (n?.started ?? false) ? 'lh4.continue' : 'lh.startHere')}</p>
        {e.started && step ? (
          <>
            <h2 className="mt-1.5 text-[22px] font-bold leading-tight text-ink">{step.unit > 0 ? t('lh4.topic', { n: step.unit, title: unit?.title ?? '' }) : label(step)}</h2>
            <p className="mt-1 flex flex-wrap items-center gap-1.5 text-[14px] text-muted">
              {t('lh4.next')} <Icon className="size-4 text-brand" aria-hidden /><b className="font-semibold text-ink">{label(step)}</b>
              {step.minutes ? <span>· {t('lh4.about', { n: step.minutes })}</span> : null}
            </p>
            {topic.length > 1 && <TopicSummary steps={topic} />}
            <div className="mt-4 flex flex-wrap gap-2.5">
              <Link to={stepHref(e.id, step)} className="inline-flex items-center gap-2 rounded-xl bg-brand px-6 py-3 text-[16px] font-bold text-white hover:brightness-110"><Play className="size-4" />{t(e.progress > 0 ? 'pth.continue' : 'pth.start')}</Link>
              <Link to={`/learn/enrolments/${e.id}`} className="inline-flex items-center gap-2 rounded-xl border border-line px-5 py-3 text-[15px] font-semibold text-ink hover:border-brand">{t('lh4.outline')}</Link>
            </div>
          </>
        ) : e.started && n ? (
          <>
            <h2 className="mt-1.5 text-[22px] font-bold leading-tight text-ink">{n.title}</h2>
            <div className="mt-4 flex flex-wrap gap-2.5">
              <Link to={itemHref(e.id, n)} className="inline-flex items-center gap-2 rounded-xl bg-brand px-6 py-3 text-[16px] font-bold text-white hover:brightness-110"><Play className="size-4" />{t(n.started ? 'pth.continue' : 'pth.start')}</Link>
              <Link to={`/learn/enrolments/${e.id}`} className="inline-flex items-center gap-2 rounded-xl border border-line px-5 py-3 text-[15px] font-semibold text-ink hover:border-brand">{t('lh4.outline')}</Link>
            </div>
          </>
        ) : e.started ? (
          steps ? <p className="mt-2 flex items-center gap-2 text-[15px] text-muted"><Sparkles className="size-5 shrink-0" />{t('lh.comingSoon')}</p> : <Skeleton className="mt-3 h-16 rounded-xl" />
        ) : (
          <>
            <h2 className="mt-1.5 text-[22px] font-bold leading-tight text-ink">{e.programme.title}</h2>
            <Button className="mt-4" size="lg" icon={<PlayCircle className="size-5" />} loading={start.isPending} onClick={() => start.mutate()}>{t('lh.start')}</Button>
            {e.seat_returns_on && <p className="mt-2 text-[13px] text-muted">{t('lh.startBy', { date: date(e.seat_returns_on) })}</p>}
          </>
        )}
      </div>
    </section>
  );
}

/** U1-3/U5-1: the new challenge (a harder real job, three days after passing one). */
function Challenge({ eid }: { eid: string }) {
  const { path } = useUnits(eid);
  return path ? <ChallengeCard eid={eid} path={path} className="" /> : null;
}

/** U5-1: coming up: the mid-course and final assessments (when they open), then the next steps. */
function ComingUp({ e }: { e: LearnEnrolment }) {
  const { t } = useI18n();
  const steps = useSteps(e.id);
  const label = useStepLabel();
  const assess = useQuery({ queryKey: ['learn-course-assessments', e.id], queryFn: async () => (await api<{ data: CourseAssessmentStage[] }>(`/learn/enrolments/${e.id}/course-assessments`)).data });
  const at = steps ? steps.findIndex((s) => !s.done && !s.locked) : -1;
  const next: TopicStep[] = steps && at >= 0 ? steps.slice(at + 1).filter((s) => !s.done).slice(0, 2) : [];
  const stages = (assess.data ?? []).filter((s) => s.available && !s.passed).slice(0, 1);
  // U5-1b: the latest message from the facilitator for this programme.
  const box = useMessages();
  const message = (box.data?.items ?? []).find((m) => m.enrolment_id === e.id) ?? null;
  return (
    <section aria-label={t('lh3.comingUp')} className={CARD}>
      <h2 className={EYEBROW}>{t('lh3.comingUp')}</h2>
      <ul className="mt-3 grid gap-3">
        {stages.map((s) => (
          <li key={s.stage}><Link to={`/learn/enrolments/${e.id}/assess/${s.stage}`} className="flex items-start gap-3 hover:text-brand">
            <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-[#F3E8FF] text-[#7C3AED]"><ClipboardCheck className="size-4" /></span>
            <span><span className="block text-[14px] font-semibold text-ink">{t(s.stage === 'mid' ? 'ca.mid' : 'ca.final')}</span>
              <span className="block text-[12px] text-muted">{s.next_try_at ? t('lh4.tryAgain') : t('lh4.assessWhen', { n: s.units.at(-1) ?? 1, min: s.minutes })}</span></span>
          </Link></li>
        ))}
        {message && (
          <li className="flex items-start gap-3">
            <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-surface-2 text-muted"><MessageSquare className="size-4" /></span>
            <span className="min-w-0"><span className="block text-[14px] font-semibold text-ink">{t('lh4.msgFrom', { name: message.from ?? t('lh4.facilitator') })}</span>
              <span className="block text-[12px] text-muted">“{message.body}”</span></span>
          </li>
        )}
        {next.map((s) => {
          const Icon = STEP_ICON[s.kind];
          const row = (
            <>
              <span className={cx('grid size-8 shrink-0 place-items-center rounded-lg', STEP_TONE[s.kind])}><Icon className="size-4" /></span>
              <span className="min-w-0"><span className="block truncate text-[14px] font-semibold text-ink">{label(s)}</span>
                <span className="block text-[12px] text-muted">{s.unit > 0 ? `${t('pth.unit', { n: s.unit })} · ` : ''}{s.minutes ? t('lp.minutes', { n: s.minutes }) : ''}</span></span>
              {s.locked && <Lock className="ml-auto size-4 shrink-0 text-muted" aria-label={t('lh3.locked')} />}
            </>
          );
          return <li key={s.key}>{s.locked ? <div className="flex items-start gap-3 opacity-70">{row}</div> : <Link to={stepHref(e.id, s)} className="flex items-start gap-3 hover:text-brand">{row}</Link>}</li>;
        })}
        {stages.length === 0 && next.length === 0 && !message && <li className="text-[13px] text-muted">{steps ? t('lh2.allDone') : '…'}</li>}
      </ul>
    </section>
  );
}

/** U5-1: my courses, each with its ring. */
function MyCourses({ enrolments }: { enrolments: LearnEnrolment[] }) {
  const { t, locale } = useI18n();
  const [now] = useState(() => Date.now());
  return (
    <section aria-label={t('lh4.myCourses')} className={CARD}>
      <h2 className={EYEBROW}>{t('lh4.myCourses')}</h2>
      <ul className="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {enrolments.map((e) => {
          const notYet = new Date(e.starts_on).getTime() > now;
          return (
            <li key={e.id}><Link to={`/learn/enrolments/${e.id}`} className="flex items-center gap-3 hover:text-brand">
              <Ring percent={e.progress} done={e.progress >= 100} />
              <div className="min-w-0"><h3 className="text-[15px] font-bold leading-snug text-ink">{e.programme.title}</h3>
                <span className="block text-[12px] text-muted">{e.cohort.name} · {e.progress >= 100 ? t('lh4.passed') : notYet ? t('lh.startsOn', { date: new Date(e.starts_on).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' }) }) : e.days_left !== null ? t('lh.daysLeft', { n: e.days_left }) : t('lh.noEnd')}</span></div>
            </Link></li>
          );
        })}
      </ul>
    </section>
  );
}

function Ring({ percent, done = false }: { percent: number; done?: boolean }) {
  const r = 22;
  const c = 2 * Math.PI * r;
  return (
    <span className="relative size-14 shrink-0" role="img" aria-label={`${percent}%`}>
      <svg viewBox="0 0 54 54" className="absolute inset-0 -rotate-90" aria-hidden>
        <circle cx="27" cy="27" r={r} fill="none" strokeWidth="5" className="stroke-surface-2" />
        <circle cx="27" cy="27" r={r} fill="none" strokeWidth="5" strokeLinecap="round" className={done ? 'stroke-[#0B7A5C]' : 'stroke-brand'} strokeDasharray={c} strokeDashoffset={c * (1 - percent / 100)} />
      </svg>
      <span className="absolute inset-0 grid place-items-center text-[13px] font-bold text-ink">{done ? <Check className="size-5 text-[#0B7A5C]" /> : `${percent}%`}</span>
    </span>
  );
}

/** U5-1: today's goal in minutes, the streak, the days of this week. */
function Today({ e }: { e: LearnEnrolment }) {
  const { t } = useI18n();
  const r = e.rewards;
  const d = r?.today;
  const minutes = d?.minutes ?? 0;
  const goal = d?.goal_minutes ?? 15;
  const days = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];
  const today = (new Date().getDay() + 6) % 7;
  return (
    <section aria-label={t('lh3.today')} className={CARD}>
      <h2 className={EYEBROW}>{t('lh4.todayGoal')}</h2>
      <div className="mt-3 flex items-center gap-4">
        <MinutesRing done={minutes} goal={goal} />
        <div><p className="text-[16px] font-bold text-ink">{t('lh4.minutes', { n: minutes, goal })}</p>
          <p className="text-[13px] text-muted">{minutes >= goal ? t('lh3.goalMet') : r && r.streak.days > 0 ? t('lh4.keepStreak', { n: goal - minutes, days: r.streak.days }) : t('lh4.moreToGoal', { n: goal - minutes })}</p></div>
      </div>
      <ol aria-label={t('lh4.week')} className="mt-3 flex gap-1.5">
        {days.map((x, i) => <li key={i} className={cx('grid size-7 place-items-center rounded-full text-[11px] font-bold', d?.week?.[i] ? 'bg-[#E7F6F0] text-[#0B7A5C]' : i === today ? 'bg-[#FFF1DB] text-[#B45309]' : 'bg-surface-2 text-muted')}>{x}</li>)}
      </ol>
    </section>
  );
}

function MinutesRing({ done, goal }: { done: number; goal: number }) {
  const { t } = useI18n();
  const r = 26;
  const c = 2 * Math.PI * r;
  const f = Math.min(1, done / Math.max(1, goal));
  return (
    <span className="relative size-[68px] shrink-0" role="img" aria-label={t('lh4.ring', { n: done, goal })}>
      <svg viewBox="0 0 64 64" className="absolute inset-0 -rotate-90" aria-hidden>
        <circle cx="32" cy="32" r={r} fill="none" strokeWidth="7" className="stroke-surface-2" />
        <circle cx="32" cy="32" r={r} fill="none" strokeWidth="7" strokeLinecap="round" className={f >= 1 ? 'stroke-[#0B7A5C]' : 'stroke-[#F59E0B]'} strokeDasharray={c} strokeDashoffset={c * (1 - f)} />
      </svg>
      <span className="absolute inset-0 grid place-items-center text-[14px] font-bold text-ink">{done}/{goal}</span>
    </span>
  );
}

const SKILL_ORDER = { strong: 0, growing: 1, weak: 2, untried: 3 } as const;
const SKILL_TONE = { weak: 'bg-[#FDE8E7] text-[#B42318]', growing: 'bg-[#FFF1DB] text-[#B45309]', untried: 'bg-surface-2 text-muted', strong: 'bg-[#E7F6F0] text-[#0B7A5C]' } as const;
const BADGE_ICON: Record<string, string> = { first_run: '🚀', three_stars: '⭐', first_time_fix: '🎯', real_job: '💼', safety_first: '🛡️', customer_champion: '🤝', streak_7: '🔥', job_ready: '🏅', always_there: '📅' };

/** U5-1: my skills by outcome (Can do, Practise, Needs help), Practise my weakest skill, and the skills passport. */
function Skills({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-rewards', eid], queryFn: () => api<{ data: LearnRewards }>(`/learn/enrolments/${eid}/rewards`) });
  const r = q.data?.data;
  if (!r) return null;
  const tried = r.strengths.filter((o) => o.status !== 'untried');
  const list = [...tried].sort((a, b) => SKILL_ORDER[a.status] - SKILL_ORDER[b.status]).slice(0, 4);
  const weakest = [...tried].sort((a, b) => (a.ratio ?? 0) - (b.ratio ?? 0))[0] ?? r.strengths[0];
  const earned = r.badges.filter((b) => b.earned);
  return (
    <>
      <section aria-label={t('lh3.skills')} className={CARD}>
        <div className="flex items-baseline justify-between gap-2"><h2 className={EYEBROW}>{t('lh4.mySkills')}</h2>
          <span className="text-[12px] text-muted">{t('lh4.canDoOf', { n: r.strengths.filter((o) => o.status === 'strong').length, total: r.strengths.length })}</span></div>
        {list.length === 0 ? <p className="mt-3 text-[13px] text-muted">{t('lh4.noSkills')}</p> : (
          <ul className="mt-3 grid gap-2.5">
            {list.map((o) => (
              <li key={o.outcome} className="flex items-start gap-2.5">
                <span className={cx('shrink-0 rounded-md px-2 py-0.5 text-[12px] font-bold', SKILL_TONE[o.status])}>{t(`lh4.st.${o.status}`)}</span>
                <span className="min-w-0 text-[13px] leading-snug text-ink">{o.text}</span>
              </li>
            ))}
          </ul>
        )}
        {weakest && <Link to={`/learn/enrolments/${eid}/simulators/${weakest.practise}?run=practice`} className="mt-4 inline-flex items-center gap-2 rounded-xl border border-line px-3.5 py-2 text-[13px] font-semibold text-ink hover:border-brand"><Target className="size-4 text-[#B42318]" />{t('lh4.weakest')}</Link>}
        <Link to="/learn/progress" className="ml-3 inline-flex items-center gap-1 text-[12px] font-semibold text-brand hover:underline">{t('lh3.allSkills')}</Link>
      </section>
      <Link to={`/learn/enrolments/${eid}/rewards`} aria-label={t('lh4.passport')} className={cx(CARD, 'block hover:border-brand')}>
        <h2 className={EYEBROW}>{t('lh4.passport')}</h2>
        <p className="mt-1 text-[13px] text-muted">{t('lh4.badges', { n: earned.length })}</p>
        <p className="mt-2 flex gap-1.5 text-[28px] leading-none">{r.badges.slice(0, 6).map((b) => <span key={b.id} className={b.earned ? '' : 'opacity-25 grayscale'} aria-hidden>{BADGE_ICON[b.id] ?? '🏅'}</span>)}</p>
      </Link>
    </>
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

/**
 * OB-14 (Varad, 25 Dec 2026): "Your check-in phone is approved", on the learner home after the facilitator approves it
 * (also sent by SMS or WhatsApp and email). Varad, 30 Dec 2026: its "Open check-in" link read as if a class were open
 * while every register was closed. It is shown once now (the next visit no longer shows it) and has no link: checking in
 * starts from the code on the class screen.
 */
function PhoneApprovedNotice({ phone }: { phone: { status: 'active' | 'pending'; at: string } }) {
  const { t } = useI18n();
  const key = 'sw.phoneSeen';
  const [seen, setSeen] = useState(() => { try { return localStorage.getItem(key); } catch { return null; } });
  const [now] = useState(() => Date.now());
  const recent = now - new Date(phone.at).getTime() < 7 * 24 * 3600 * 1000;
  const show = phone.status === 'active' && recent && seen !== phone.at;
  // Shown once: remember it as soon as it is on screen, so the next visit does not show it again.
  useEffect(() => { if (show) { try { localStorage.setItem(key, phone.at); } catch { /* private mode */ } } }, [show, phone.at]);
  if (!show) return null;
  const close = () => setSeen(phone.at);
  return (
    <div role="status" className="mt-5 flex items-start gap-3 rounded-2xl border border-[#16A34A]/40 bg-[#E8F7EF] p-4 text-[#0E5A3A] dark:bg-[#0E3B28] dark:text-[#C8F0DA]">
      <QrCode className="mt-0.5 size-5 shrink-0" aria-hidden />
      <div className="min-w-0 flex-1">
        <p className="font-semibold">{t('ph.approvedTitle')}</p>
        <p className="mt-0.5 text-[14px]">{t('ph.approvedBody')}</p>
      </div>
      <button type="button" onClick={close} aria-label={t('common.close')} className="-m-1 rounded-lg p-1 hover:bg-black/5"><X className="size-4" aria-hidden /></button>
    </div>
  );
}
