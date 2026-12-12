import { useCallback, useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, ArrowRight, CheckCircle2, Compass, CircleDashed, Clock, LifeBuoy, ListChecks, Lock, Play, RotateCcw, ShieldCheck, Trophy, UserPlus } from 'lucide-react';
import { useParams, useSearchParams } from 'react-router';
import { scoreRun, starsFor, type LearnScenario, type SimScore, type SimState } from '@simuwork/core';
import { Confetti, Stars } from '../../components/rewards/Rewards';
import { SimRunner } from '../../components/sim/SimRunner';
import { canExplore, Explore } from '../../components/sim/Explore';
import { Card, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { usePublicTenant } from '../../lib/session';

interface CatalogueSim { code: string; title: string; summary: string | null; minutes: number; scene: string; level: 'open' | 'free' | 'locked' }
interface Taster {
  academy: string; programme: { title: string; slug: string }; others?: { title: string; slug: string }[]; scenario: LearnScenario;
  /** C6a: the taster's code, and the programme's jobs by skill family with what a visitor may do with each. */
  featured?: string; catalogue?: { family: string; sims: CatalogueSim[] }[];
}
type Result = { score: number; stars: number; completed: boolean; passed: boolean; steps: SimScore['steps']; guided: boolean };

/**
 * W6.2, redesigned in W7: "Try a simulator" from an academy's website. A visitor plays one simulator in practice
 * mode without signing up; nothing is saved. The page wears the academy's brand like its website does: a header
 * that leads back to the site, the job card the visitor is about to do, then an honest result, step by step, and
 * the way to apply for the whole programme.
 * W8: every programme has its own taster at /try/<programme>. It starts guided ("Show me how": the part to use is
 * outlined and each step says why), then invites the visitor to do it on their own for a score.
 */
export default function Try() {
  const { t, locale } = useI18n();
  const tenant = usePublicTenant();
  const { slug } = useParams();
  // C6a: ?sim=<code> plays another job of the programme that HQ offers without sign-up.
  const sim = useSearchParams()[0].get('sim') ?? '';
  const q = useQuery({ queryKey: ['taster', locale, slug ?? '', sim], retry: false,
    queryFn: () => api<{ data: Taster }>(`/site/taster?locale=${locale}${slug ? `&programme=${encodeURIComponent(slug)}` : ''}${slug && sim ? `&sim=${encodeURIComponent(sim)}` : ''}`) });
  const [run, setRun] = useState(0);
  const [playing, setPlaying] = useState(false);
  const [guided, setGuided] = useState(true);
  const [exploring, setExploring] = useState(false);
  const [done, setDone] = useState<Result | null>(null);
  const sc = q.data?.data.scenario;
  const onDone = useCallback((s: SimState) => {
    if (!sc) return;
    const r = scoreRun(sc.content, s.events, 'practice', s.variant);
    setDone({ score: r.score, stars: starsFor(r.completed, r.passed, r.score, r.critical), completed: r.completed, passed: r.passed, steps: r.steps, guided });
    setPlaying(false);
    window.scrollTo({ top: 0 });
  }, [sc, guided]);
  const noop = useCallback(() => undefined, []);
  const start = (withGuide: boolean) => { setExploring(false); setGuided(withGuide); setDone(null); setRun((n) => n + 1); setPlaying(true); window.scrollTo({ top: 0 }); };
  const explore = () => { setDone(null); setExploring(true); window.scrollTo({ top: 0 }); };

  const academy = q.data?.data.academy ?? tenant.data?.branding.display_name ?? tenant.data?.name ?? '';
  const logo = tenant.data?.branding.logo_url ?? null;
  const apply = q.data ? `/apply/${q.data.data.programme.slug}?from=try` : '/apply?from=try';
  const header = <TopBar academy={academy} logo={logo} apply={apply} back={t('try.back')} applyLabel={t('try.applyShort')} />;

  if (q.isError) {
    return <>{header}<div className="mx-auto w-full max-w-md px-4 pt-12"><Card className="p-6 text-center text-muted">{t('try.off')}</Card></div></>;
  }
  if (!q.data || !sc) {
    return <>{header}<div className="mx-auto w-full max-w-5xl space-y-4 px-4 pt-10"><Skeleton className="h-10 w-72" /><Skeleton className="h-72" /></div></>;
  }
  const d = q.data.data;
  const steps = sc.content.steps;

  if (exploring) {
    return (
      <>
        {header}
        <div className="sw-in mx-auto w-full max-w-4xl px-3 pt-5 pb-8">
          <p className="text-[13px] text-muted">{d.programme.title}</p>
          <h1 className="mb-3 text-[20px] font-bold text-ink">{t('sim.explore.title')}</h1>
          <Explore content={sc.content} onGuided={() => start(true)} onClose={() => setExploring(false)} />
        </div>
      </>
    );
  }

  if (playing) {
    return (
      <>
        {header}
        <div className="sw-in mx-auto w-full max-w-4xl px-3 pt-5 pb-8">
          <p className="text-[13px] text-muted">{d.programme.title}</p>
          <h1 className="mb-3 text-[20px] font-bold text-ink">{sc.title}{guided && <span className="ml-2 inline-block rounded-md bg-[#FFF8E6] px-2 py-0.5 align-middle text-[12px] font-semibold text-[#8A5A00]">{t('try.guidedTag')}</span>}</h1>
          <SimRunner key={run} content={sc.content} mode="practice" guided={guided} customer={null} audio={sc.audio} onMove={noop} onDone={onDone} onQuit={() => setPlaying(false)} />
        </div>
      </>
    );
  }

  const others = d.others ?? [];
  const tryOthers = others.length > 0 && (
    <section aria-labelledby="try-others" className="mx-auto w-full max-w-5xl px-5 pb-12">
      <h2 id="try-others" className="text-[18px] font-bold text-ink">{t('try.others')}</h2>
      <ul className="mt-3 flex flex-wrap gap-2">
        {others.map((o) => <li key={o.slug}><a href={`/try/${o.slug}`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-[14px] font-semibold text-ink hover:border-brand">{o.title}<ArrowRight aria-hidden className="size-4 text-muted" /></a></li>)}
      </ul>
    </section>
  );

  const more = <MoreJobs d={d} playing={sc.code} apply={apply} />;

  if (done?.guided) {
    return (
      <>
        {header}
        <section className="bg-nav text-white">
          <div className="sw-in mx-auto grid w-full max-w-5xl items-center gap-6 px-5 py-10 md:grid-cols-[auto_1fr] md:py-14">
            <div className="mx-auto grid size-24 place-items-center rounded-full bg-white/10 md:mx-0"><Trophy aria-hidden className="size-11 text-[#FCD34D]" /></div>
            <div>
              <p className="text-[14px] text-white/75">{sc.title}</p>
              <h1 className="mt-1 text-[30px] font-bold leading-tight md:text-[38px]">{t('try.guided.title')}</h1>
              <p className="mt-3 max-w-xl text-[15px] leading-relaxed text-white/85">{t('try.guided.body')}</p>
            </div>
          </div>
        </section>
        <div className="mx-auto grid w-full max-w-5xl gap-6 px-5 py-10 md:grid-cols-[1.15fr_1fr]">
          <section aria-labelledby="try-recap">
            <h2 id="try-recap" className="text-[18px] font-bold text-ink">{t('try.guided.recap')}</h2>
            <ol className="mt-3 divide-y divide-line overflow-hidden rounded-xl border border-line bg-surface">
              {Object.keys(done.steps).map((id, i) => {
                const st = steps.find((x) => x.id === id);
                return (
                  <li key={id} className="flex items-start gap-3 px-4 py-3">
                    <span aria-hidden className="grid size-6 shrink-0 place-items-center rounded-full bg-brand text-[12px] font-bold text-white">{i + 1}</span>
                    <div className="min-w-0">
                      <p className="text-[14px] font-semibold text-ink">{short(st?.prompt ?? id)}</p>
                      {st?.why && <p className="mt-0.5 text-[13px] leading-relaxed text-muted">{st.why}</p>}
                    </div>
                  </li>
                );
              })}
            </ol>
          </section>
          <aside className="self-start rounded-xl border border-line bg-surface p-6">
            <h2 className="text-[18px] font-bold text-ink">{t('try.guided.solo')}</h2>
            <p className="mt-2 text-[14px] leading-relaxed text-muted">{t('try.guided.soloBody')}</p>
            <div className="mt-5 space-y-2">
              <button type="button" onClick={() => start(false)} className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-5 text-[15px] font-semibold text-white hover:opacity-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"><Play aria-hidden className="size-4 fill-current" />{t('try.startSolo')}</button>
              <a href={apply} className="flex h-11 w-full items-center justify-center rounded-xl border border-line text-[14px] font-semibold text-ink hover:bg-bg">{t('try.apply', { programme: d.programme.title })}</a>
              <button type="button" onClick={() => start(true)} className="flex h-11 w-full items-center justify-center gap-2 text-[14px] font-medium text-muted hover:text-ink"><RotateCcw aria-hidden className="size-4" />{t('try.guided.again')}</button>
            </div>
          </aside>
        </div>
        {more}
        {tryOthers}
      </>
    );
  }

  if (done) {
    const heading = !done.completed ? t('try.res.unfinished') : done.score >= 80 ? t('try.res.great') : done.score >= 50 ? t('try.res.good') : t('try.res.low');
    const played = Object.entries(done.steps);
    return (
      <>
        {header}
        {done.stars >= 2 && <Confetti />}
        <section className="bg-nav text-white">
          <div className="sw-in mx-auto grid w-full max-w-5xl items-center gap-8 px-5 py-10 md:grid-cols-[auto_1fr] md:py-14">
            <ScoreRing score={done.score} label={t('try.res.score')} />
            <div>
              <p className="text-[14px] text-white/75">{sc.title}</p>
              <h1 className="mt-1 text-[30px] font-bold leading-tight md:text-[38px]">{heading}</h1>
              <div className="mt-3"><Stars n={done.stars} pop /></div>
              <p className="mt-3 max-w-xl text-[15px] leading-relaxed text-white/85">{t('try.res.body', { score: done.score, mark: sc.content.pass_mark })}</p>
            </div>
          </div>
        </section>
        <div className="mx-auto grid w-full max-w-5xl gap-6 px-5 py-10 md:grid-cols-[1.15fr_1fr]">
          <section aria-labelledby="try-steps">
            <h2 id="try-steps" className="text-[18px] font-bold text-ink">{t('try.res.steps')}</h2>
            <ol className="mt-3 divide-y divide-line overflow-hidden rounded-xl border border-line bg-surface">
              {played.map(([id, p]) => {
                const st = steps.find((s) => s.id === id);
                const help = p.mistakes + p.hints;
                const state = !p.done ? 'missed' : help === 0 ? 'clean' : 'help';
                return (
                  <li key={id} className="flex items-start gap-3 px-4 py-3">
                    {state === 'clean' ? <CheckCircle2 aria-hidden className="mt-0.5 size-5 shrink-0 text-emerald-600" />
                      : state === 'help' ? <LifeBuoy aria-hidden className="mt-0.5 size-5 shrink-0 text-amber-600" />
                        : <CircleDashed aria-hidden className="mt-0.5 size-5 shrink-0 text-muted" />}
                    <div className="min-w-0">
                      <p className="text-[14px] text-ink">{short(st?.prompt ?? id)}</p>
                      <p className="text-[12.5px] text-muted">{state === 'clean' ? t('try.step.clean') : state === 'help' ? t('try.step.help', { n: help }) : t('try.step.missed')}</p>
                    </div>
                  </li>
                );
              })}
            </ol>
          </section>
          <aside className="self-start rounded-xl border border-line bg-surface p-6">
            <h2 className="text-[18px] font-bold text-ink">{t('try.prog.title', { programme: d.programme.title })}</h2>
            <p className="mt-2 text-[14px] leading-relaxed text-muted">{t('try.prog.body', { academy: d.academy })}</p>
            <div className="mt-5 space-y-2">
              <a href={apply} className="flex h-12 w-full items-center justify-center rounded-xl bg-brand px-5 text-[15px] font-semibold text-white hover:opacity-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{t('try.apply', { programme: d.programme.title })}</a>
              <button type="button" onClick={() => start(false)} className="flex h-11 w-full items-center justify-center gap-2 rounded-xl border border-line text-[14px] font-semibold text-ink hover:bg-bg focus-visible:outline-2 focus-visible:outline-brand"><RotateCcw aria-hidden className="size-4" />{t('try.again')}</button>
              {!done.passed && <button type="button" onClick={() => start(true)} className="flex h-11 w-full items-center justify-center gap-2 text-[14px] font-medium text-muted hover:text-ink">{t('try.watchGuided')}</button>}
              <a href="/" className="flex h-11 w-full items-center justify-center gap-2 text-[14px] font-medium text-muted hover:text-ink"><ArrowLeft aria-hidden className="size-4" />{t('try.back')}</a>
            </div>
          </aside>
        </div>
        {more}
        {tryOthers}
      </>
    );
  }

  return (
    <>
      {header}
      <section className="bg-nav text-white">
        <div className="sw-in mx-auto grid w-full max-w-5xl items-center gap-10 px-5 py-10 md:grid-cols-[1.1fr_0.9fr] md:py-16">
          <div>
            <p className="text-[14px] text-white/75">{t('try.from', { programme: d.programme.title })}</p>
            <h1 className="mt-2 text-[32px] font-bold leading-[1.1] md:text-[44px]">{sc.title}</h1>
            {sc.summary && <p className="mt-4 max-w-lg text-[16px] leading-relaxed text-white/85">{sc.summary}</p>}
            <ul className="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-[14px] text-white/90">
              <Meta icon={<Clock className="size-4" />}>{t('try.meta.minutes', { minutes: sc.minutes })}</Meta>
              <Meta icon={<ListChecks className="size-4" />}>{t('try.meta.steps', { n: steps.length })}</Meta>
              <Meta icon={<ShieldCheck className="size-4" />}>{t('try.meta.free')}</Meta>
            </ul>
            <div className="mt-8 flex flex-wrap items-center gap-3">
              {canExplore(sc.content) && (
                <button type="button" onClick={explore} className="inline-flex h-12 items-center gap-2 rounded-xl bg-white px-6 text-[15px] font-semibold text-nav shadow-sm hover:bg-white/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                  <Compass aria-hidden className="size-4" />{t('try.explore')}
                </button>
              )}
              <button type="button" onClick={() => start(true)} className={canExplore(sc.content)
                ? 'inline-flex h-12 items-center gap-2 rounded-xl border border-white/40 px-5 text-[15px] font-semibold text-white hover:bg-white/10'
                : 'inline-flex h-12 items-center gap-2 rounded-xl bg-white px-6 text-[15px] font-semibold text-nav shadow-sm hover:bg-white/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white'}>
                <Play aria-hidden className="size-4 fill-current" />{t('try.start')}
              </button>
              <button type="button" onClick={() => start(false)} className="inline-flex h-12 items-center gap-2 px-2 text-[15px] font-semibold text-white/85 underline-offset-4 hover:text-white hover:underline">{t('try.startSolo')}</button>
            </div>
          </div>
          <JobCard code={sc.code} programme={d.programme.title} title={sc.title} brief={sc.content.job?.customer ?? sc.summary ?? ''} mark={sc.content.pass_mark}
            labels={{ card: t('try.card'), time: t('try.card.time'), mark: t('try.card.mark'), minutes: t('try.meta.minutes', { minutes: sc.minutes }) }} />
        </div>
      </section>
      <section className="mx-auto w-full max-w-5xl px-5 py-12" aria-labelledby="try-how">
        <h2 id="try-how" className="text-[22px] font-bold text-ink">{t('try.how.title')}</h2>
        <ol className="mt-6 grid gap-6 md:grid-cols-3">
          {[canExplore(sc.content) ? [t('try.how.explore'), t('try.how.exploreb')] : [t('try.how.1'), t('try.how.1b')], [t('try.how.2'), t('try.how.2b')], [t('try.how.3'), t('try.how.3b')]].map(([title, text], i) => (
            <li key={title} className="border-t-2 border-brand pt-4">
              <span className="text-[13px] font-semibold text-brand">{i + 1}</span>
              <h3 className="mt-1 text-[16px] font-bold text-ink">{title}</h3>
              <p className="mt-1 text-[14px] leading-relaxed text-muted">{text}</p>
            </li>
          ))}
        </ol>
      </section>
      {more}
      {tryOthers}
    </>
  );
}

/**
 * C6a: the programme's other jobs, by skill family. Open ones play here (practice, nothing saved); the rest show a
 * one-line preview with what unlocks them. Only HQ-validated simulators are ever open.
 */
function MoreJobs({ d, playing, apply }: { d: Taster; playing: string; apply: string }) {
  const { t } = useI18n();
  const families = d.catalogue ?? [];
  if (families.reduce((n, f) => n + f.sims.length, 0) < 2) return null;
  const base = `/try/${d.programme.slug}`;
  return (
    <section aria-labelledby="try-more" className="mx-auto w-full max-w-5xl px-5 pb-12">
      <h2 id="try-more" className="text-[22px] font-bold text-ink">{t('try.cat.title')}</h2>
      <p className="mt-1 text-[14px] text-muted">{t('try.cat.lead')}</p>
      {families.map((f) => (
        <div key={f.family} className="mt-6">
          <h3 className="text-[15px] font-bold text-ink">{f.family}</h3>
          <ul className="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {f.sims.map((s) => {
              const featured = s.code === d.featured;
              const open = s.level === 'open' || featured;
              return (
                <li key={s.code} className={`flex flex-col rounded-xl border bg-surface p-4 ${open ? 'border-line' : 'border-dashed border-line'}`}>
                  <span className="text-[15px] font-semibold text-ink">{s.title}</span>
                  {s.summary && <span className="mt-1 line-clamp-2 text-[13px] text-muted">{s.summary}</span>}
                  <span className="mt-2 flex items-center gap-1.5 text-[12.5px] text-muted"><Clock aria-hidden className="size-3.5" />{t('try.meta.minutes', { minutes: s.minutes })}</span>
                  <span className="mt-auto pt-3">
                    {s.code === playing ? <span className="text-[13px] font-semibold text-brand">{t('try.cat.here')}</span>
                      : open ? <a href={featured ? base : `${base}?sim=${encodeURIComponent(s.code)}`} className="inline-flex h-10 items-center gap-2 rounded-lg bg-brand px-4 text-[14px] font-semibold text-white hover:opacity-95"><Play aria-hidden className="size-3.5 fill-current" />{t('try.cat.try')}</a>
                        : s.level === 'free' ? <span className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-ink"><UserPlus aria-hidden className="size-4 text-brand" />{t('try.cat.free')}</span>
                          : <a href={apply} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-ink hover:text-brand"><Lock aria-hidden className="size-4 text-muted" />{t('try.cat.locked')}</a>}
                  </span>
                </li>
              );
            })}
          </ul>
        </div>
      ))}
    </section>
  );
}

function short(s: string): string {
  return s.length > 90 ? `${s.slice(0, 88).trimEnd()}…` : s;
}

function Meta({ icon, children }: { icon: ReactNode; children: ReactNode }) {
  return <li className="inline-flex items-center gap-2"><span aria-hidden className="text-white/70">{icon}</span>{children}</li>;
}

/** The academy's own header: its logo and name lead back to the website, and Apply is always one tap away. */
function TopBar({ academy, logo, apply, back, applyLabel }: { academy: string; logo: string | null; apply: string; back: string; applyLabel: string }) {
  const initials = academy.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]?.toUpperCase()).join('');
  return (
    <header className="sticky top-0 z-20 border-b border-line bg-surface/95 backdrop-blur">
      <div className="mx-auto flex h-16 w-full max-w-5xl items-center gap-3 px-5">
        <a href="/" className="flex min-w-0 items-center gap-3" aria-label={`${academy}: ${back}`}>
          {logo ? <img src={logo} alt="" className="h-9 w-auto max-w-[120px] object-contain" />
            : <span aria-hidden className="grid size-9 shrink-0 place-items-center rounded-lg bg-brand text-[14px] font-bold text-white">{initials}</span>}
          <span className="truncate text-[16px] font-bold text-ink">{academy}</span>
        </a>
        <span className="flex-1" />
        <a href="/" className="hidden text-[14px] font-medium text-muted hover:text-ink sm:inline">{back}</a>
        <a href={apply} className="inline-flex h-10 shrink-0 items-center rounded-lg bg-brand px-4 text-[14px] font-semibold text-white hover:opacity-95">{applyLabel}</a>
      </div>
    </header>
  );
}

/** The job the visitor is about to do, as the same job card the academy's website shows. */
function JobCard({ code, programme, title, brief, mark, labels }: { code: string; programme: string; title: string; brief: string; mark: number; labels: { card: string; time: string; mark: string; minutes: string } }) {
  return (
    <div className="relative mx-auto w-full max-w-sm md:rotate-[1.5deg]">
      <div aria-hidden className="absolute inset-0 translate-x-2 translate-y-2 rounded-2xl bg-white/15 md:translate-x-3 md:translate-y-3" />
      <article className="relative rounded-2xl bg-white p-6 text-ink shadow-xl">
        <div className="flex items-center justify-between gap-3 border-b border-dashed border-line pb-3">
          <span className="text-[13px] font-semibold text-brand">{labels.card}</span>
          <span className="text-[12.5px] tabular-nums text-muted">{code}</span>
        </div>
        <p className="mt-4 text-[13px] text-muted">{programme}</p>
        <h2 className="mt-1 text-[20px] font-bold leading-snug">{title}</h2>
        {brief && <p className="mt-3 border-l-2 border-brand pl-3 text-[14px] leading-relaxed text-ink/80">{short(brief)}</p>}
        <dl className="mt-5 grid grid-cols-2 gap-3 border-t border-line pt-4 text-[13px]">
          <div><dt className="text-muted">{labels.time}</dt><dd className="font-semibold">{labels.minutes}</dd></div>
          <div><dt className="text-muted">{labels.mark}</dt><dd className="font-semibold">{mark}%</dd></div>
        </dl>
      </article>
    </div>
  );
}

/** The score as a ring: the number is the headline, the ring shows how much of the job was done well. */
function ScoreRing({ score, label }: { score: number; label: string }) {
  const r = 52;
  const c = 2 * Math.PI * r;
  return (
    <div className="relative mx-auto size-36 md:mx-0" role="img" aria-label={`${label}: ${score}%`}>
      <svg viewBox="0 0 120 120" className="size-full -rotate-90">
        <circle cx="60" cy="60" r={r} fill="none" stroke="rgba(255,255,255,.18)" strokeWidth="10" />
        <circle cx="60" cy="60" r={r} fill="none" stroke="white" strokeWidth="10" strokeLinecap="round" strokeDasharray={c} strokeDashoffset={c * (1 - Math.min(100, Math.max(0, score)) / 100)} />
      </svg>
      <div aria-hidden className="absolute inset-0 grid place-items-center text-center">
        <div><div className="text-[34px] font-bold leading-none tabular-nums">{score}%</div><div className="mt-1 text-[12px] text-white/75">{label}</div></div>
      </div>
    </div>
  );
}
