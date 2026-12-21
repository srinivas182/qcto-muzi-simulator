import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, BookOpen, ListTree, Briefcase, Check, CircleAlert, Dumbbell, Lightbulb, Lock, MousePointerClick, Play as PlayIcon, Radio, RotateCcw, ShieldAlert, Trophy, Wifi, WifiOff, X } from 'lucide-react';
import { NextLink, NextStep, StepBar } from '../../components/course/StepNav';
import { ContentsDrawer } from '../../components/course/ContentsDrawer';
import { STEP_MEANS, stepFor, useSteps } from '../../lib/steps';
import { stepNeighbours } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { momentsOf, scoreRun, starsFor, type LearnRewards, type LearnScenario, type RoleplayTurn, type SimMode, type SimScore, type SimState } from '@simuwork/core';
import { Confetti, LevelUp, Stars, XpGain } from '../../components/rewards/Rewards';
import { RateCard } from '../../components/sim/RateCard';
import { SimRunner } from '../../components/sim/SimRunner';
import { AiAutoContext, AiJobContext, FinalCodeContext, ServerRunContext, serverRunVia, type AiJob } from '../../sim/workbench/serverRun';
import { canExplore, Explore } from '../../components/sim/Explore';
import { ExpertReplay } from '../../components/sim/ExpertReplay';
import { Badge, Button, Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { attempts, syncAttempts } from '../../lib/attempts';
import { guided } from '../../lib/guided';
import { useI18n } from '../../lib/i18n';

/** Learner: a workplace simulator. Watch it guided (W9), practise it, or do it as a real job, then see how it went. */
export default function Simulator() {
  const { eid = '', aid = '' } = useParams();
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['learn-scenario', aid, locale], queryFn: () => api<{ data: LearnScenario }>(`/learn/enrolments/${eid}/scenarios/${aid}?locale=${locale}`) });
  if (q.isError) return <p className="py-10 text-center text-muted">{t('sim.notFound')}</p>;
  if (!q.data) return <div className="mx-auto max-w-3xl space-y-4"><Skeleton className="h-10 w-72" /><Skeleton className="h-96 rounded-2xl" /></div>;
  return <Play key={aid} eid={eid} sc={q.data.data} />;
}

type Run = { mode: SimMode; n: number };
type Finished = { mode: SimMode; state: SimState; score: SimScore; seconds: number; synced: boolean; before: LearnRewards | null; best: number | null; away: number; timedOut: boolean };

function Play({ eid, sc }: { eid: string; sc: LearnScenario }) {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const [run, setRun] = useState<Run | null>(null);
  // Class mode: joined from "Your class is doing this now"; every move is sent straight away so the
  // facilitator sees it live.
  const [params] = useSearchParams();
  const classId = params.get('class');
  const classMode: SimMode = params.get('mode') === 'job' ? 'job' : 'practice';
  // U2-2: a Part B job of the mid-course or final assessment comes back to it (one try, no "again").
  const assess = ((x) => (x === 'mid' || x === 'final' ? x : null))(params.get('assess'));
  const lastSync = useRef(0);
  const [finished, setFinished] = useState<Finished | null>(null);
  const finalCode = useRef<string | null>(null);
  const attempt = useRef<Promise<string> | null>(null);
  // Rewards before the run, to show XP gained, a new best and a level-up afterwards (W3.3).
  const rewards = useQuery({ queryKey: ['learn-rewards', eid], queryFn: () => api<{ data: LearnRewards }>(`/learn/enrolments/${eid}/rewards`) });

  // Guided ("show me how", W9): not scored and not sent to the academy; it ends with a recap and "now practise it".
  const [show, setShow] = useState<{ n: number; done: boolean } | null>(null);
  const [watched, setWatched] = useState(() => guided.watched(eid).includes(sc.id));
  // U1-2: in a real job, leaving the screen (another tab or app) is counted and shown on the result.
  const away = useRef(0);
  const [leaving, setLeaving] = useState(false);
  useEffect(() => {
    if (run?.mode !== 'job') return;
    const onHide = () => { if (document.visibilityState === 'hidden') away.current++; };
    const onUnload = (e: BeforeUnloadEvent) => { e.preventDefault(); };
    document.addEventListener('visibilitychange', onHide);
    window.addEventListener('beforeunload', onUnload);
    return () => { document.removeEventListener('visibilitychange', onHide); window.removeEventListener('beforeunload', onUnload); };
  }, [run?.mode, run?.n]);
  const start = (mode: SimMode) => {
    finalCode.current = null;
    away.current = 0;
    setLeaving(false);
    attempt.current = attempts.start({ enrolment_id: eid, activity_id: sc.id, mode, content_version: sc.content_version, device: 'web' });
    setFinished(null);
    setShow(null);
    setRun((r) => ({ mode, n: (r?.n ?? 0) + 1 }));
  };
  const [exploring, setExploring] = useState(false);
  const showMe = () => { setExploring(false); setFinished(null); setRun(null); setShow((x) => ({ n: (x?.n ?? 0) + 1, done: false })); };
  const noop = useCallback(() => undefined, []);
  // 20 Dec 2026: a coding workbench gets the width of the screen (code and checks side by side, long lines readable).
  const wide = sc.content.workbench ? 'max-w-6xl' : 'max-w-3xl';
  const onGuidedDone = useCallback(() => { guided.mark(eid, sc.id); setWatched(true); setShow((x) => (x ? { ...x, done: true } : x)); }, [eid, sc.id]);
  // From the programme's sections: ?run=guided|practice|job starts straight away (once).
  const wanted = params.get('run');
  // P2d-2: ?ai=tag from "Practise my weak spots" asks for an AI job aimed at that mistake.
  const aiParam = params.get('ai');
  const aiAuto = useMemo(() => (aiParam ? aiParam.split(',').filter((x) => /^[a-z0-9-]{2,30}$/.test(x)).slice(0, 3) : null), [aiParam]);
  const auto = useRef(false);
  useEffect(() => {
    if (auto.current || classId) return;
    auto.current = true;
    if (wanted === 'explore' && canExplore(sc.content)) setExploring(true);
    else if (wanted === 'guided') showMe();
    else if (wanted === 'practice' || wanted === 'job') start(wanted);
  }); // eslint-disable-line react-hooks/exhaustive-deps
  const onMove = useCallback((s: SimState, seconds: number) => {
    void attempt.current?.then(async (id) => {
      await attempts.update(id, { result: { events: s.events, variant: s.variant, ...(classId ? { class_session: classId } : {}) }, duration_seconds: seconds });
      if (classId && Date.now() - lastSync.current > 2000) { lastSync.current = Date.now(); void syncAttempts(); }
    });
  }, [classId]);
  const onDone = useCallback((s: SimState, seconds: number) => {
    const score = scoreRun(sc.content, s.events, s.mode, s.variant);
    void (async () => {
      const id = await attempt.current!;
      // P2c-2: a real coding job carries the final code; the server re-runs it before the attempt counts.
      const code = s.mode === 'job' && sc.content.workbench && finalCode.current !== null ? { code: finalCode.current } : {};
      const limit = (sc.content.job?.minutes ?? 0) * 60;
      const timedOut = s.mode === 'job' && limit > 0 && seconds >= limit && !score.completed;
      await attempts.finish(id, { completed: score.completed, score: score.score, duration_seconds: seconds, result: { events: s.events, variant: s.variant, ...code, ...(classId ? { class_session: classId } : {}), ...(s.mode === 'job' ? { away: away.current, timed_out: timedOut } : {}) } });
      const before = qc.getQueryData<{ data: LearnRewards }>(['learn-rewards', eid])?.data ?? null;
      const prev = before && !Array.isArray(before.simulators) ? before.simulators[sc.id]?.best ?? null : null;
      const progress = await syncAttempts();
      setFinished({ mode: s.mode, state: s, score, seconds, synced: eid in progress, before, best: prev, away: s.mode === 'job' ? away.current : 0, timedOut });
      void qc.invalidateQueries({ queryKey: ['learn-rewards', eid] });
      setRun(null);
      void qc.invalidateQueries({ queryKey: ['learn-home'] });
      void qc.invalidateQueries({ queryKey: ['learn-activities', eid] });
      void qc.invalidateQueries({ queryKey: ['learn-scenario', sc.id] });
    })();
  }, [eid, qc, sc.content, sc.id, classId]);
  void rewards;

  const coach = useCallback((step: string, kind: 'why' | 'help', variant: string | null) =>
    api<{ data: { answer: string } }>(`/learn/enrolments/${eid}/scenarios/${sc.id}/coach`, { method: 'POST', body: { step, kind, variant, locale } }).then((r) => r.data.answer), [eid, sc.id, locale]);
  // P2d: a new coding practice job made by AI (practice only; needs a connection).
  const aiJob = useCallback((tags: string[], seen: string[]) =>
    api<{ data: AiJob }>(`/learn/enrolments/${eid}/scenarios/${sc.id}/practice-job`, { method: 'POST', body: { tags, seen } }).then((r) => r.data), [eid, sc.id]);
  // AI customer roleplay (Sprint 6.3b): only when the provider switched it on and the device is online.
  const roleplay = useCallback((step: string, said: string, variant: string | null) =>
    api<{ data: RoleplayTurn }>(`/learn/enrolments/${eid}/scenarios/${sc.id}/roleplay`, { method: 'POST', body: { step, said, variant, locale } }).then((r) => r.data), [eid, sc.id, locale]);
  // U1-1: opened as a step of the topic (?step=), the bar shows Previous / Next; otherwise the old way back.
  // OB-6: opened from a list or a lesson (no ?step=), the run still finds its place in the course, so Next works.
  const steps = useSteps(eid);
  const recommended: SimMode | 'guided' = !watched && !sc.results.practice ? 'guided' : sc.results.practice?.passed ? 'job' : 'practice';
  const stepKey = params.get('step') ?? stepFor(steps, finished?.mode ?? run?.mode ?? (show ? 'guided' : recommended), sc.id);
  const here = stepKey && steps ? stepNeighbours(steps, stepKey).at : null;
  const topicSize = here && steps ? steps.filter((x) => x.unit === here.unit).length : 0;
  const jobLocked = !!steps?.find((x) => x.key === `job:${sc.id}`)?.locked;
  const [contents, setContents] = useState(false);
  // SC-1: "Report a problem" on any step of a run goes to HQ's feedback inbox with the step and the simulator.
  const report = useCallback(async (step: string, text: string) => {
    await api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step, verdict: 'wrong', activity_id: sc.id, body: `Learner report: ${text}` } });
  }, [eid, sc.id]);
  const back = stepKey ? <StepBar eid={eid} stepKey={stepKey} />
    : <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1 text-[14px] font-semibold text-brand hover:underline"><ArrowLeft className="size-4" />{t('lp.allLessons')}</Link>;

  if (exploring) {
    return (
      <div className="sw-in mx-auto max-w-3xl">
        <h1 className="mb-3 text-[20px] font-bold text-ink">{sc.title}</h1>
        <Explore content={sc.content} onGuided={showMe} onClose={() => setExploring(false)} />
      </div>
    );
  }
  if (show && !show.done) {
    return (
      <div className={cx('sw-in mx-auto', wide)}>
        <div className="mb-3 flex items-center gap-3">
          <h1 className="min-w-0 flex-1 text-[20px] font-bold text-ink">{sc.title}<span className="ml-2 inline-block rounded-md bg-[#FFF8E6] px-2 py-0.5 align-middle text-[12px] font-semibold text-[#8A5A00]">{t('sim.guidedTag')}</span></h1>
          <Button size="sm" variant="secondary" icon={<ListTree className="size-4" />} onClick={() => setContents(true)}>{t('ob6.contents')}</Button>
        </div>
        <ContentsDrawer eid={eid} at={stepKey} open={contents} onClose={() => setContents(false)} />
        <ServerRunContext value={serverRunVia(`/learn/enrolments/${eid}/scenarios/${sc.id}/run`, api)}>
          <SimRunner onStuck={(step, problem) => void api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step, verdict: 'wrong', activity_id: sc.id, body: `Stuck on screen: ${problem}` } }).catch(() => undefined)} onReport={report} key={`g${show.n}`} content={sc.content} mode="practice" guided customer={null} audio={sc.audio} onMove={noop} onDone={onGuidedDone} onQuit={() => setShow(null)} />
        </ServerRunContext>
      </div>
    );
  }
  if (show?.done) {
    return (
      <div className="sw-in mx-auto max-w-2xl space-y-4">
        {back}
        <Card className="p-6 text-center">
          <Trophy className="mx-auto size-10 text-[#D97706]" />
          <h1 className="mt-2 text-[22px] font-bold text-ink">{t('sim.guidedDone')}</h1>
          <p className="mt-1 text-[14px] text-muted">{t('sim.guidedDoneBody')}</p>
          <div className="mt-5 flex flex-wrap justify-center gap-2">
            <Button icon={<Dumbbell className="size-4" />} onClick={() => start('practice')}>{t('sim.nowPractise')}</Button>
            <Button variant="secondary" icon={<RotateCcw className="size-4" />} onClick={showMe}>{t('sim.guidedAgain')}</Button>
          </div>
          {stepKey && <div className="mt-3 flex justify-center"><NextStep eid={eid} stepKey={stepKey} /></div>}
        </Card>
        <Card className="p-0">
          <h2 className="border-b border-line px-5 py-3 text-[15px] font-bold text-ink">{t('sim.guidedRecap')}</h2>
          <ol>
            {sc.content.steps.filter((st) => st.only.length === 0).map((st, i) => (
              <li key={st.id} className="flex gap-3 border-b border-line px-5 py-3 last:border-0">
                <span className="mt-0.5 grid size-7 shrink-0 place-items-center rounded-full bg-brand text-[13px] font-bold text-white">{i + 1}</span>
                <div className="min-w-0 flex-1"><p className="text-[14px] font-semibold text-ink">{st.prompt}</p>{st.why && <p className="mt-0.5 text-[13px] text-muted">{st.why}</p>}</div>
              </li>
            ))}
          </ol>
        </Card>
      </div>
    );
  }

  if (run) {
    // U1-2: every run is full screen in the same tab (nothing else to tap by mistake, the timer always in view).
    // Leaving a real job hands it in as it stands, after asking.
    const quit = () => (run.mode === 'job' ? setLeaving(true) : setRun(null));
    return (
      <div className="fixed inset-0 z-[60] overflow-y-auto bg-bg [--sw-dock:0px]" role="region" aria-label={sc.title}>
      <div className={cx('sw-in mx-auto px-4 py-4 sm:px-6', wide)}>
        {/* OB-6: the goal bar: where this is in the course, what this mode means, and what to achieve. */}
        <div className="mb-3 rounded-2xl border border-line bg-surface px-4 py-3" role="note" aria-label={t('ob6.goal')}>
          <div className="flex items-center gap-3">
            <div className="min-w-0 flex-1">
              {here && <p className="text-[11px] font-bold uppercase tracking-wide text-muted">{here.unit > 0 ? t('cp.step.where', { unit: here.unit, n: here.index, total: topicSize }) : t('cp.step.whereMore', { n: here.index, total: topicSize })}</p>}
              <h1 className="truncate text-[18px] font-bold text-ink">{sc.title}</h1>
            </div>
            <span className={cx('shrink-0 rounded-full px-2.5 py-0.5 text-[12px] font-bold', run.mode === 'job' ? 'bg-[#F3E8FF] text-[#7C3AED]' : 'bg-[#E6F7F1] text-[#0B7A5C]')}>{t(run.mode === 'job' ? 'cp.step.job' : 'cp.step.practice')}</span>
            {/* Srini, 21 Dec 2026: go to any topic from inside a run (a real job asks first, as it would be lost). */}
            <Button size="sm" variant="secondary" icon={<ListTree className="size-4" />} onClick={() => setContents(true)}>{t('ob6.contents')}</Button>
          </div>
          <p className="mt-1 text-[13px] text-muted">{t(STEP_MEANS[run.mode] as MessageKey)}</p>
          {sc.summary && <p className="mt-1 text-[13px] text-ink"><b>{t('ob6.goal')}: </b>{sc.summary}</p>}
          {sc.content.source && <FromClass source={sc.content.source} compact />}
        </div>
        <ContentsDrawer eid={eid} at={stepKey} open={contents} onClose={() => setContents(false)}
          onGo={run.mode === 'job' ? () => window.confirm(t('sim.leaveJobBody')) : undefined} />
        {leaving && (
          <div role="alertdialog" aria-label={t('sim.leaveJob')} className="mb-3 rounded-2xl border-[1.5px] border-[#F59E0B] bg-[#FFF8E6] p-4">
            <p className="font-bold text-ink">{t('sim.leaveJob')}</p>
            <p className="mt-1 text-[13px] text-muted">{t('sim.leaveJobBody')}</p>
            <div className="mt-3 flex flex-wrap gap-2">
              <Button size="sm" onClick={() => setLeaving(false)}>{t('sim.keepWorking')}</Button>
              <Button size="sm" variant="secondary" onClick={() => { setLeaving(false); setRun(null); }}>{t('sim.leaveAnyway')}</Button>
            </div>
          </div>
        )}
        <ServerRunContext value={serverRunVia(`/learn/enrolments/${eid}/scenarios/${sc.id}/run`, api)}><FinalCodeContext value={finalCode}><AiJobContext value={sc.ai_practice && run.mode === 'practice' && navigator.onLine ? aiJob : null}><AiAutoContext value={aiAuto && run.n === 1 && run.mode === 'practice' ? aiAuto : null}>
          <SimRunner onStuck={(step, problem) => void api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step, verdict: 'wrong', activity_id: sc.id, body: `Stuck on screen: ${problem}` } }).catch(() => undefined)} onReport={report} key={run.n} content={sc.content} mode={run.mode} coach={coach} roleplay={sc.roleplay && navigator.onLine ? roleplay : undefined} customer={sc.content.job?.customer ?? null} audio={sc.audio} onMove={onMove} onDone={onDone} onQuit={quit} />
        </AiAutoContext></AiJobContext></FinalCodeContext></ServerRunContext>
      </div>
      </div>
    );
  }
  if (finished) return <Debrief eid={eid} sc={sc} f={finished} onAgain={start} onShowMe={showMe} back={back} stepKey={stepKey} assess={assess} />;

  if (classId) {
    return (
      <div className="sw-in mx-auto max-w-md pt-6">
        <Card className="p-7 text-center">
          <Radio className="mx-auto size-10 animate-pulse text-[#16A34A]" />
          <p className="mt-3 text-[13px] font-bold uppercase tracking-wide text-muted">{t('sim.classNow')}</p>
          <h1 className="mt-1 text-[22px] font-bold text-ink">{sc.title}</h1>
          <p className="mt-2 text-[14px] text-muted">{t(classMode === 'job' ? 'sim.jobBody' : 'sim.practiceBody')}</p>
          <Button className="mt-5 w-full" size="lg" onClick={() => start(classMode)}>{t('sim.joinClass')}</Button>
        </Card>
      </div>
    );
  }

  return (
    <div className="sw-in mx-auto max-w-3xl space-y-4">
      {back}
      <div>
        <h1 className="text-[24px] font-bold text-ink">{sc.title}</h1>
        {sc.summary && <p className="mt-1 text-[15px] text-muted">{sc.summary}</p>}
        {sc.content.source && <FromClass source={sc.content.source} />}
      </div>
      <p className="text-[14px] text-muted">{t('ob6.order')}</p>
      <div className="grid gap-3 sm:grid-cols-3">
        <Card className={cx('relative flex flex-col p-5', recommended === 'guided' && 'border-2 border-brand')}>
          {recommended === 'guided' && <NextRibbon />}
          <div className="flex items-center gap-2">
            <span className="grid size-6 place-items-center rounded-full bg-[#FFF2DB] text-[12px] font-bold text-[#9A5B00]">1</span>
            <MousePointerClick className="size-5 text-[#B45309]" />
            <h2 className="text-[17px] font-bold text-ink">{t('sim.guided')}</h2>
            {watched && <Badge tone="success"><Check className="size-3" />{t('sim.watched')}</Badge>}
          </div>
          <p className="mt-2 flex-1 text-[14px] text-muted">{t('ob6.means.guided')}</p>
          <Button className="mt-4" size="lg" variant={recommended === 'guided' ? 'primary' : 'secondary'} onClick={showMe}>{t('sim.showMe')}</Button>
          {canExplore(sc.content) && <button type="button" onClick={() => setExploring(true)} className="mt-2 text-[13px] font-semibold text-brand hover:underline">{t('sim.explore.first')}</button>}
        </Card>
        {(['practice', 'job'] as const).map((mode, i) => {
          const r = sc.results[mode];
          const locked = mode === 'job' && jobLocked && !r;
          return (
            <Card key={mode} className={cx('relative flex flex-col p-5', recommended === mode && 'border-2 border-brand')}>
              {recommended === mode && <NextRibbon />}
              <div className="flex items-center gap-2">
                <span className={cx('grid size-6 place-items-center rounded-full text-[12px] font-bold', mode === 'practice' ? 'bg-[#E6F7F1] text-[#0B7A5C]' : 'bg-[#F3E8FF] text-[#7C3AED]')}>{i + 2}</span>
                {mode === 'practice' ? <Dumbbell className="size-5 text-brand" /> : <Briefcase className="size-5 text-brand" />}
                <h2 className="text-[17px] font-bold text-ink">{t(mode === 'practice' ? 'sim.practice' : 'sim.job')}</h2>
                {r?.passed && <Badge tone="success"><Check className="size-3" />{t('sim.passed')}</Badge>}
              </div>
              <p className="mt-2 flex-1 text-[14px] text-muted">{t(mode === 'practice' ? 'ob6.means.practice' : 'ob6.means.job')}</p>
              {r && <p className="mt-2 text-[13px] text-muted">{t('sim.best', { score: r.best, n: r.tries })}</p>}
              {locked && <p className="mt-2 flex items-center gap-1.5 text-[13px] font-semibold text-[#8A5A00]"><Lock className="size-3.5" />{t('ob6.jobLocked')}</p>}
              <Button className="mt-4" size="lg" disabled={locked} variant={recommended === mode ? 'primary' : 'secondary'} onClick={() => start(mode)}>{t('sim.start')}</Button>
            </Card>
          );
        })}
      </div>
    </div>
  );
}

/** How it went: the result, each step with mistakes marked, why it matters, and the lesson that covers it. */
function Debrief({ eid, sc, f, onAgain, onShowMe, back, stepKey, assess = null }: { eid: string; sc: LearnScenario; f: Finished; onAgain: (m: SimMode) => void; onShowMe: () => void; back: ReactNode; stepKey: string | null; assess?: 'mid' | 'final' | null }) {
  const steps = useSteps(eid);
  const next = stepKey && steps ? stepNeighbours(steps, stepKey).next : null;
  const { t } = useI18n();
  const { score } = f;
  const verdict = score.passed ? (f.mode === 'job' ? 'sim.passedJob' : 'sim.passedPractice') : f.mode === 'job' && score.critical ? 'sim.criticalFail' : 'sim.notPassed';
  const firstAt: Record<string, number> = {};
  for (const e of f.state.events) firstAt[e.step] ??= e.t;
  const stars = starsFor(score.completed, score.passed, score.score, score.critical);
  const newBest = score.completed && (f.best === null || score.score > f.best);
  const after = useQuery({ queryKey: ['learn-rewards', eid], queryFn: () => api<{ data: LearnRewards }>(`/learn/enrolments/${eid}/rewards`), enabled: f.synced }).data?.data;
  const levelledUp = f.before && after && after.level.number > f.before.level.number;
  const [watch, setWatch] = useState(!score.passed);
  return (
    <div className="sw-in mx-auto max-w-2xl space-y-4">
      {back}
      <Card className="p-6 text-center">
        {(stars === 3 || (newBest && f.best !== null) || levelledUp) && <Confetti />}
        <p className="text-[13px] font-semibold uppercase tracking-wide text-muted">{t('sim.debrief')}</p>
        <div className="mt-2 flex justify-center"><Stars n={stars} size="lg" pop /></div>
        {newBest && f.best !== null && <p className="mt-2 text-[15px] font-bold text-[#8A5A00]">{t('rw.newBest', { old: f.best })}</p>}
        <p className={cx('mt-1 text-[40px] font-bold tabular-nums', score.passed ? 'text-[#0B7A5C]' : 'text-ink')}>{t('sim.score', { score: score.score })}</p>
        <p className="mt-1 flex items-center justify-center gap-1.5 text-[15px] font-semibold text-ink">{score.passed ? <Check className="size-5 text-[#0B7A5C]" /> : score.critical ? <ShieldAlert className="size-5 text-[#C92A2F]" /> : <CircleAlert className="size-5 text-[#B45309]" />}{t(verdict)}</p>
        {f.timedOut && <p className="mt-2 text-[14px] font-semibold text-[#B45309]">{t('sim.timesUp')}</p>}
        {f.mode === 'job' && (sc.content.job?.minutes ?? 0) > 0 && <p className="mt-1 text-[13px] text-muted">{t('sim.jobTime', { time: `${Math.floor(f.seconds / 60)}:${String(f.seconds % 60).padStart(2, '0')}`, limit: sc.content.job?.minutes ?? 0 })}</p>}
        {f.away > 0 && <p className="mt-1 text-[13px] text-muted">{t('sim.away', { n: f.away })}</p>}
        <p className="mt-2 flex items-center justify-center gap-1.5 text-[13px] text-muted">{f.synced ? <Wifi className="size-4" /> : <WifiOff className="size-4" />}{t(f.synced ? 'lp.synced' : 'lp.savedOffline')}</p>
        {f.mode === 'job' && score.passed && sc.content.workbench && <p className="mx-auto mt-2 max-w-md text-[13px] text-muted">{t('code.serverCheck')}</p>}
        {f.before && after && after.xp > f.before.xp && <div className="mt-3 flex justify-center"><XpGain from={f.before.xp} to={after.xp} /></div>}
        {levelledUp && after && <div className="mx-auto mt-3 max-w-xs"><LevelUp level={after.level} /></div>}
        {assess && f.mode === 'job' ? (
          <div className="mt-5 flex justify-center">
            <Link to={`/learn/enrolments/${eid}/assess/${assess}`} className="inline-flex items-center gap-2 rounded-xl bg-brand px-5 py-2.5 text-[15px] font-bold text-white hover:brightness-110">{t('ca.backToAssessment')}</Link>
          </div>
        ) : (
        // OB-6: one clear way on. Passed: Next is the big button. Not passed: try again, or watch how first.
        <div className="mt-5 space-y-3">
          {score.passed && next && <div className="flex justify-center"><NextLink eid={eid} s={next} big /></div>}
          <p className="text-[14px] text-muted">{t(score.passed ? (next ? 'ob6.wrap.passedNext' : 'ob6.wrap.passed') : 'ob6.wrap.notYet')}</p>
          <div className="flex flex-wrap justify-center gap-2">
            <Button icon={<RotateCcw className="size-4" />} variant={score.passed ? 'secondary' : 'primary'} size={score.passed ? 'md' : 'lg'} onClick={() => onAgain(f.mode)}>{t('sim.again')}</Button>
            {!score.passed && <Button variant="secondary" icon={<MousePointerClick className="size-4" />} onClick={onShowMe}>{t('ob6.watchHow')}</Button>}
            {score.passed && f.mode === 'practice' && !next && <Button icon={<Briefcase className="size-4" />} onClick={() => onAgain('job')}>{t('sim.asJob')}</Button>}
          </div>
          {!score.passed && next && <Link to={`/learn/enrolments/${eid}`} className="inline-block text-[13px] font-semibold text-muted hover:text-ink">{t('ob6.backToCourse')}</Link>}
        </div>
        )}
      </Card>

      <Moments state={f.state} />
      {/* W3.4: the expert does the same job, in the same scene and fault, beside your moves. */}
      <Card className="p-5">
        {watch ? <ExpertReplay content={sc.content} run={f.state} /> : (
          <button type="button" onClick={() => setWatch(true)} className="flex w-full items-center gap-3 text-left">
            <span className="grid size-10 place-items-center rounded-full bg-brand text-white"><PlayIcon className="size-5" /></span>
            <span><span className="block text-[15px] font-bold text-ink">{t('rp.watch')}</span><span className="block text-[13px] text-muted">{t('rp.watchLead')}</span></span>
          </button>
        )}
      </Card>
      <RateCard eid={eid} aid={sc.id} />
      <Card className="p-0">
        <h2 className="border-b border-line px-5 py-3 text-[15px] font-bold text-ink">{t('sim.replay')}</h2>
        <ol>
          {f.state.steps.map((st, i) => {
            const r = score.steps[st.id] ?? { mistakes: 0, hints: 0, done: false };
            const clean = r.done && r.mistakes === 0 && r.hints === 0;
            const lessonId = st.lesson ? sc.lessons[st.lesson.code] : undefined;
            const at = firstAt[st.id];
            return (
              <li key={st.id} className="flex gap-3 border-b border-line px-5 py-3 last:border-0">
                <span className={cx('mt-0.5 grid size-7 shrink-0 place-items-center rounded-full text-white', r.mistakes ? 'bg-[#C92A2F]' : r.hints ? 'bg-[#B45309]' : 'bg-[#0B7A5C]')}>{r.mistakes ? <X className="size-4" /> : r.hints ? <Lightbulb className="size-4" /> : <Check className="size-4" />}</span>
                <div className="min-w-0 flex-1">
                  <p className="text-[14px] font-semibold text-ink">{`${i + 1}. ${st.prompt}`}</p>
                  <p className="text-[12px] text-muted">
                    {clean ? t('sim.clean') : [r.mistakes ? t('sim.mistakes', { n: r.mistakes }) : '', r.hints ? t('sim.hintsUsed', { n: r.hints }) : ''].filter(Boolean).join(' · ')}
                    {at !== undefined && ` · ${t('sim.at', { time: `${Math.floor(at / 60)}:${String(at % 60).padStart(2, '0')}` })}`}
                  </p>
                  {!clean && st.why && <p className="mt-1.5 text-[14px] text-ink"><b>{t('sim.whyMatters')}: </b>{st.why}</p>}
                  {!clean && lessonId && <Link to={`/learn/enrolments/${eid}/lessons/${lessonId}${st.lesson?.block ? `#${st.lesson.block}` : ''}`} className="mt-1 inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline"><BookOpen className="size-4" />{t('sim.reviewLesson')}</Link>}
                </div>
              </li>
            );
          })}
        </ol>
      </Card>
    </div>
  );
}

/** Conversation kit: the required moments of the call or chat, and which ones went right first time. */
function Moments({ state }: { state: SimState }) {
  const { t } = useI18n();
  const moments = momentsOf(state);
  if (!moments.length) return null;
  return (
    <Card className="p-0">
      <h2 className="border-b border-line px-5 py-3 text-[15px] font-bold text-ink">{t('sim.talk.moments')}</h2>
      <ul className="grid gap-2 p-4 sm:grid-cols-2">
        {moments.map((m) => (
          <li key={m.step} className="flex items-center gap-2 text-[14px] text-ink">
            <span className={cx('grid size-6 shrink-0 place-items-center rounded-full text-white', m.ok ? 'bg-[#0B7A5C]' : 'bg-[#B45309]')}>{m.ok ? <Check className="size-3.5" /> : <X className="size-3.5" />}</span>
            <span className="font-semibold">{t(`sim.talk.m.${m.moment}`)}</span>
            <span className="text-muted">{t(m.ok ? 'sim.talk.firstTime' : 'sim.talk.needsWork')}</span>
          </li>
        ))}
      </ul>
    </Card>
  );
}

/** U6-1: where the job comes from in the learner's own material, so practice links back to class. */
function FromClass({ source, compact = false }: { source: { file: string; where: string }; compact?: boolean }) {
  const { t } = useI18n();
  const where = [source.file.replace(/\.(docx?|pdf|txt|md)$/i, ''), source.where].filter(Boolean).join(' · ');
  return (
    <p className={cx('inline-flex max-w-full items-center gap-1.5 rounded-full bg-brand-soft font-semibold text-brand', compact ? 'mt-0.5 px-2 py-0.5 text-[11px]' : 'mt-2 px-2.5 py-1 text-[12px]')}>
      <BookOpen aria-hidden className="size-3.5 shrink-0" /><span className="truncate">{t('sim.fromClass', { where })}</span>
    </p>
  );
}

/** OB-6: marks the card to do next on a simulator's page. */
function NextRibbon() {
  const { t } = useI18n();
  return <span className="absolute -top-2.5 left-4 rounded-full bg-brand px-2.5 py-0.5 text-[11px] font-bold text-white">{t('ob6.doNext')}</span>;
}
