import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, BookOpen, Box, CalendarClock, ClipboardCheck, ClipboardList, Flame, Layers, MapPin, Play, PlayCircle, QrCode, Radio, Sparkles, Star, Target, Users, Wifi } from 'lucide-react';
import type { LearnActivity, LearnAssessmentItem, LearnEnrolment, LearnHomeData, LearnPath, LearnToday, PathUnit } from '@simuwork/core';
import { useSignedIn } from '../../app/access';
import { Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { greetingKey } from '../../lib/time';

const itemHref = (eid: string, a: { kind: string; id: string }) => `/learn/enrolments/${eid}/${a.kind === 'lesson' ? 'lessons' : 'simulators'}/${a.id}`;

/**
 * Learner home (Srini, 13 Dec 2026: "like the leaders"): one clear Continue at the top, a compact card per programme,
 * what is up next, and this week (streak, goal, stars, flashcards due, assessments). Joining a class by code stays.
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
          <div className="mt-7 grid gap-6 lg:grid-cols-[2fr_1fr]">
            <div className="min-w-0">
              <h2 className="text-[16px] font-bold text-ink">{t('lh2.programmes')}</h2>
              <div className="mt-3 grid gap-4 sm:grid-cols-2">{data.enrolments.map((e) => <ProgrammeCard key={e.id} e={e} />)}</div>
              {main.started && <UpNext e={main} />}
            </div>
            {main.started && <ThisWeek e={main} />}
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
  const today = useQuery({ queryKey: ['learn-today', e.id, locale], enabled: e.started, queryFn: async () => (await api<{ data: LearnToday }>(`/learn/enrolments/${e.id}/today?locale=${locale}`)).data });
  const start = useMutation({
    mutationFn: () => api(`/learn/enrolments/${e.id}/start`, { method: 'POST' }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['learn-home'] }); toast(t('lh.started')); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const date = (d: string) => new Date(d).toLocaleDateString(locale, { day: 'numeric', month: 'long', year: 'numeric' });
  const unit = today.data?.next && 'unit' in today.data.next ? today.data.next.unit : 0;
  const n = e.next;
  return (
    <section aria-label={t('lh.continue')} className="relative mt-6 overflow-hidden rounded-3xl bg-nav p-6 text-white sm:p-7">
      <div aria-hidden className="absolute -right-16 -top-24 size-72 rounded-full bg-brand opacity-60 blur-[90px]" />
      <div className="relative flex flex-col gap-6 sm:flex-row sm:items-center">
        <div className="min-w-0 flex-1">
          <p className="text-[12px] font-bold uppercase tracking-wide text-[#A5B4FC]">
            {t(n && (n.started || e.progress > 0) ? 'lh.continue' : 'lh.startHere')} · {e.programme.title}{unit > 0 ? ` · ${t('pth.unit', { n: unit })}` : ''}
          </p>
          {n ? (
            <>
              <p className="mt-1.5 text-[24px] font-bold leading-tight">{n.title}</p>
              <p className="mt-1 text-[14px] text-white/75">{t(n.kind === 'lesson' ? 'lp.lesson' : 'lp.simulator')} · {t('lp.minutes', { n: n.minutes })}</p>
              <div className="mt-5 flex flex-wrap gap-2.5">
                <Link to={itemHref(e.id, n)} className="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-2.5 text-[15px] font-bold text-nav hover:brightness-95"><Play className="size-4" />{t(n.started ? 'pth.continue' : 'pth.start')}</Link>
                <Link to={`/learn/enrolments/${e.id}`} className="inline-flex items-center gap-2 rounded-xl bg-white/12 px-5 py-2.5 text-[15px] font-semibold text-white hover:bg-white/20">{t('lh2.openCourse')}</Link>
              </div>
            </>
          ) : e.started ? (
            <p className="mt-2 flex items-center gap-2 text-[16px] text-white/85"><Sparkles className="size-5 shrink-0" />{t('lh.comingSoon')}</p>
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

/** The next few things in the programme, in path order, so the learner sees what comes after the Continue card. */
function UpNext({ e }: { e: LearnEnrolment }) {
  const { t } = useI18n();
  const path = useQuery({ queryKey: ['learn-path', e.id], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${e.id}/path`) });
  const units = (path.data?.data.stops ?? []).filter((s): s is PathUnit => s.type === 'unit');
  const items: (LearnActivity & { unit: number })[] = units.flatMap((u) => [...u.lessons, ...u.simulators].map((a) => ({ ...a, unit: u.number }))).filter((a) => a.status !== 'done').slice(0, 4);
  if (!path.data) return <Skeleton className="mt-6 h-40 rounded-2xl" />;
  if (items.length === 0) return null;
  return (
    <>
      <h2 className="mt-7 text-[16px] font-bold text-ink">{t('lh2.upNextIn', { title: e.programme.title })}</h2>
      <Card className="mt-3 overflow-hidden p-0">
        <ul className="divide-y divide-line">
          {items.map((a) => (
            <li key={a.id}>
              <Link to={itemHref(e.id, a)} className="flex items-center gap-3 px-4 py-3 hover:bg-surface-2">
                <span className={cx('grid size-9 shrink-0 place-items-center rounded-xl', a.kind === 'lesson' ? 'bg-brand-soft text-brand' : 'bg-nav text-white')}>{a.kind === 'lesson' ? <BookOpen className="size-4" /> : <Box className="size-4" />}</span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold text-ink">{a.title}</span>
                  <span className="block text-[12px] text-muted">{t(a.kind === 'lesson' ? 'lp.lesson' : 'lp.simulator')} · {t('lp.minutes', { n: a.minutes })}{a.unit > 0 ? ` · ${t('pth.unit', { n: a.unit })}` : ''}</span>
                </span>
                {a.status === 'started' && <span className="rounded-full bg-brand-soft px-2.5 py-0.5 text-[12px] font-semibold text-brand">{t('lsec.started')}</span>}
              </Link>
            </li>
          ))}
        </ul>
      </Card>
    </>
  );
}

function ThisWeek({ e }: { e: LearnEnrolment }) {
  const { t, locale } = useI18n();
  const today = useQuery({ queryKey: ['learn-today', e.id, locale], queryFn: async () => (await api<{ data: LearnToday }>(`/learn/enrolments/${e.id}/today?locale=${locale}`)).data });
  const tasks = useQuery({ queryKey: ['learn-assessments', e.id], queryFn: () => api<{ data: LearnAssessmentItem[] }>(`/learn/enrolments/${e.id}/assessments`) });
  const open = (tasks.data?.data ?? []).filter((x) => x.result !== 'competent').slice(0, 3);
  const r = e.rewards;
  const stat = (Icon: typeof Flame, value: string, label: string, tone: string) => (
    <div className="rounded-xl bg-surface-2 px-3 py-2.5"><span className="flex items-center gap-1.5 text-[18px] font-bold text-ink"><Icon className={cx('size-4', tone)} />{value}</span><span className="text-[12px] text-muted">{label}</span></div>
  );
  return (
    <aside aria-label={t('lh2.thisWeek')}>
      <h2 className="text-[16px] font-bold text-ink">{t('lh2.thisWeek')}</h2>
      <Card className="mt-3 p-4">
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
