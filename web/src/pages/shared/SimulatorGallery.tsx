import { useRef, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Box, Briefcase, Calculator, Clock, Code2, Dumbbell, GitBranch, Globe, HardHat, Headphones, MessagesSquare, Monitor, Network, RotateCcw, ShieldAlert, Shuffle, SquareTerminal, Target, Wrench } from 'lucide-react';
import { scoreRun, type ScenarioAudio, type ScenarioContent, type SimMode, type SimScore } from '@simuwork/core';
import { SimRunner } from '../../components/sim/SimRunner';
import { ServerRunContext, serverRunVia } from '../../sim/workbench/serverRun';
import { Badge, Button, Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { can, useSession } from '../../lib/session';
import { useI18n } from '../../lib/i18n';
import { ReviewPanel, ReviewProgress, StatusBadge, StatusFilter, type PreviewLevel, type ReviewStatus, type SimReview } from '../hq/SimulatorReview';

/**
 * The Simulator gallery (Sprint C1.1): every programme's published simulators, for HQ and provider admins to try
 * without enrolling. Nothing is saved: it is for seeing, showing and judging the simulators.
 */
interface GallerySim { id: string; code: string; title: string; summary: string | null; minutes: number; scene: string; kit: 'bench' | 'desk' | 'talk' | 'code' | 'git' | 'logs' | 'biz' | 'cli' | 'build' | 'win' | 'shift' | 'safety'; variants: number; outcomes: string[]; reviewed_by: string | null; review?: SimReview; preview?: PreviewLevel }
interface GalleryProgramme { code: string; prefix: string; title: string; simulators: GallerySim[] }
interface GalleryPlay { id: string; code: string; title: string; summary: string | null; minutes: number; locale: string; content: ScenarioContent; audio: ScenarioAudio | []; programme: { code: string; title: string } | null }

const useBase = () => {
  const hq = useLocation().pathname.startsWith('/hq');
  return { api: hq ? '/platform/simulators' : '/simulators', page: hq ? '/hq/simulators' : '/admin/simulators' };
};

export default function SimulatorGallery() {
  const { id } = useParams();
  return id ? <Play id={id} /> : <Gallery />;
}

// Every scene kit has its icon (a kit without one would break the whole gallery).
const KIT_ICON = { bench: Box, desk: Monitor, talk: MessagesSquare, code: Code2, git: GitBranch, logs: ShieldAlert, biz: Calculator, cli: SquareTerminal, build: Network, win: Wrench, shift: Headphones, safety: HardHat } as const;
// Photographs of the 3D benches in the Cinematic look (made with `npm run shots`, a few KB each, loaded lazily).
const THUMBS = new Set(['phone-bench', 'pc-bench', 'laptop-bench', 'server-room', 'robot-cell', 'drone-bench', 'net-corner']);
// A colour per programme, so the gallery reads at a glance; drawn in CSS, nothing to download.
const HUES = [222, 262, 190, 28, 340, 160, 12, 205, 95, 300, 45, 175, 245];

function Gallery() {
  const { t } = useI18n();
  const base = useBase();
  const q = useQuery({ queryKey: ['sim-gallery', base.api], queryFn: () => api<{ data: GalleryProgramme[] }>(base.api) });
  const [only, setOnly] = useState<string | null>(null);
  const [status, setStatus] = useState<ReviewStatus | null>(null);
  if (!q.data) return <div className="space-y-4"><Skeleton className="h-10 w-72" /><Skeleton className="h-64 rounded-2xl" /></div>;
  const all = q.data.data;
  const total = all.reduce((n, p) => n + p.simulators.length, 0);
  const shown = all.filter((p) => (only ? p.code === only : true));
  // V1: HQ content staff see each simulator's review status, progress per programme, and can filter by status.
  const reviewing = all.some((p) => p.simulators.some((s) => s.review));
  return (
    <div className="sw-in space-y-6">
      <header>
        <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('gal.title')}</h1>
        <p className="mt-1 text-[14px] text-muted">{t('gal.lead', { n: total, p: all.filter((p) => p.simulators.length > 0).length })}</p>
      </header>
      <div role="group" aria-label={t('gal.filter')} className="flex flex-wrap gap-2">
        <button type="button" aria-pressed={only === null} onClick={() => setOnly(null)} className={chip(only === null)}>{t('gal.all')}</button>
        {all.map((p) => (
          <button key={p.code} type="button" aria-pressed={only === p.code} onClick={() => setOnly(p.code)} className={chip(only === p.code)}>
            {p.title} <span className="opacity-60">{p.simulators.length}</span>
          </button>
        ))}
      </div>
      {reviewing && <StatusFilter value={status} onChange={setStatus} />}
      {shown.map((p) => {
        const hue = HUES[all.indexOf(p) % HUES.length]!;
        const sims = status ? p.simulators.filter((s) => s.review?.status === status) : p.simulators;
        return (
          <section key={p.code} aria-labelledby={`p-${p.code}`}>
            <div className="mb-3 flex items-center gap-3">
              <span className="grid size-10 place-items-center rounded-xl text-[12px] font-bold text-white" style={{ background: `linear-gradient(135deg, hsl(${hue} 70% 45%), hsl(${hue + 30} 70% 35%))` }}>{p.prefix}</span>
              <h2 id={`p-${p.code}`} className="text-[18px] font-bold text-ink">{p.title}</h2>
            </div>
            {reviewing && <ReviewProgress reviews={p.simulators.flatMap((s) => (s.review ? [s.review] : []))} />}
            {sims.length === 0 ? (
              <p className="rounded-xl bg-surface-2 px-4 py-3 text-[14px] text-muted">{t('gal.none')}</p>
            ) : (
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {sims.map((s) => {
                  const Icon = KIT_ICON[s.kit] ?? Box;
                  return (
                    <Link key={s.id} to={`${base.page}/${s.id}`} className="group flex flex-col overflow-hidden rounded-2xl border border-line bg-surface transition hover:-translate-y-0.5 hover:border-brand hover:shadow-md">
                      <div className="relative flex h-32 items-end overflow-hidden p-3" style={{ background: `radial-gradient(circle at 75% 20%, hsl(${hue} 80% 70% / .55), transparent 60%), linear-gradient(135deg, hsl(${hue} 55% 22%), hsl(${hue + 25} 60% 12%))` }}>
                        {THUMBS.has(s.scene) && <img src={`/scenes/thumbs/${s.scene}.webp`} alt="" loading="lazy" className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105" />}
                        <Icon aria-hidden className={cx('absolute right-3 top-3 size-9 text-white/80 transition group-hover:scale-110', THUMBS.has(s.scene) && 'rounded-lg bg-black/40 p-1.5')} />
                        <span className="relative rounded-md bg-black/55 px-2 py-0.5 font-mono text-[12px] text-white">{s.code}</span>
                      </div>
                      <div className="flex flex-1 flex-col gap-1.5 p-3.5">
                        <span className="text-[15px] font-semibold text-ink">{s.title}</span>
                        {s.summary && <span className="line-clamp-2 text-[13px] text-muted">{s.summary}</span>}
                        <span className="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 pt-1.5 text-[12px] text-muted">
                          <span className="flex items-center gap-1"><Clock className="size-3.5" />{t('gal.minutes', { n: s.minutes })}</span>
                          <span className="flex items-center gap-1"><Target className="size-3.5" />{t('gal.outcomes', { n: s.outcomes.length })}</span>
                          {s.variants > 1 && <span className="flex items-center gap-1"><Shuffle className="size-3.5" />{t('gal.variants', { n: s.variants })}</span>}
                        </span>
                        <span className="flex flex-wrap gap-1.5 pt-1">{s.review ? <StatusBadge review={s.review} /> : s.reviewed_by ? <Badge tone="success">{t('gal.reviewed', { by: s.reviewed_by })}</Badge> : <Badge tone="warning">{t('gal.awaitingSme')}</Badge>}
                          {s.preview && <Badge tone="brand"><Globe className="size-3.5" />{t(`svr.web.${s.preview}`)}</Badge>}</span>
                      </div>
                    </Link>
                  );
                })}
              </div>
            )}
          </section>
        );
      })}
    </div>
  );
}

const chip = (on: boolean) => cx('rounded-full border px-3 py-1.5 text-[13px] font-medium', on ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:border-brand');

function Play({ id }: { id: string }) {
  const { t, locale } = useI18n();
  const { data: session } = useSession();
  const base = useBase();
  const q = useQuery({ queryKey: ['sim-gallery-play', id, locale], queryFn: () => api<{ data: GalleryPlay }>(`${base.api}/${id}?locale=${locale}`) });
  const [run, setRun] = useState<{ mode: SimMode; n: number } | null>(null);
  const [score, setScore] = useState<SimScore | null>(null);
  // V1: HQ content staff review from here; the step they are on goes with a report.
  const reviewing = base.api.startsWith('/platform') && (can(session, 'content.review') || can(session, 'content.author') || can(session, 'content.publish'));
  const [step, setStep] = useState<string | null>(null);
  const root = useRef<HTMLDivElement>(null);
  if (q.isError) return <p className="py-10 text-center text-muted">{t('sim.notFound')}</p>;
  if (!q.data) return <div className="mx-auto max-w-3xl space-y-4"><Skeleton className="h-10 w-72" /><Skeleton className="h-96 rounded-2xl" /></div>;
  const sc = q.data.data;
  const start = (mode: SimMode) => { setScore(null); setStep(sc.content.steps[0]?.id ?? null); setRun((r) => ({ mode, n: (r?.n ?? 0) + 1 })); };
  return (
    <div className="sw-in mx-auto max-w-4xl space-y-4">
      <Link to={base.page} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('gal.back')}</Link>
      <header>
        <p className="text-[12px] font-semibold uppercase tracking-wide text-muted">{sc.programme?.title} · {sc.code}</p>
        <h1 className="text-[26px] font-bold tracking-tight text-ink">{sc.title}</h1>
        {sc.summary && <p className="mt-1 text-[15px] text-muted">{sc.summary}</p>}
        <p className="mt-2 rounded-xl bg-surface-2 px-3 py-2 text-[13px] text-ink">{t('gal.nothingSaved')}</p>
      </header>
      {reviewing && run && <ReviewPanel id={sc.id} content={sc.content} step={step} root={root} running />}
      {run ? (
        <div ref={root}>
          <ServerRunContext value={serverRunVia(`${base.api}/${sc.id}/run`, api)}>
            <SimRunner key={`${run.mode}-${run.n}`} content={sc.content} mode={run.mode} customer={sc.content.job?.customer ?? null} audio={sc.audio}
              onMove={(s) => setStep(s.steps[s.step]?.id ?? null)} onQuit={() => setRun(null)}
              onDone={(s) => { setScore(scoreRun(sc.content, s.events, s.mode, s.variant)); setRun(null); }} />
          </ServerRunContext>
        </div>
      ) : (
        <Card className="p-6">
          {score && (
            <div role="status" className={cx('mb-5 rounded-xl px-4 py-3', score.passed ? 'bg-[#E6F4EC] text-[#14532D]' : 'bg-[#FFF4E5] text-[#7A4B00]')}>
              <p className="text-[20px] font-bold">{t('sim.score', { score: score.score })}</p>
              <p className="text-[14px]">{t(score.passed ? 'gal.passed' : 'gal.notYet')}</p>
            </div>
          )}
          <div className="grid gap-3 sm:grid-cols-2">
            <Button size="lg" icon={score ? <RotateCcw className="size-5" /> : <Dumbbell className="size-5" />} onClick={() => start('practice')}>{t('gal.practice')}</Button>
            {sc.content.job && <Button size="lg" variant="secondary" icon={<Briefcase className="size-5" />} onClick={() => start('job')}>{t('gal.job', { n: sc.content.job.minutes })}</Button>}
          </div>
          {sc.content.job?.customer && <p className="mt-4 text-[14px] text-muted">{sc.content.job.customer}</p>}
        </Card>
      )}
      {reviewing && !run && <ReviewPanel id={sc.id} content={sc.content} step={null} root={root} running={false} />}
    </div>
  );
}
