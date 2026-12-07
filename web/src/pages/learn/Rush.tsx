import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Clock, Flame, RotateCcw, Timer, Trophy } from 'lucide-react';
import { scoreRun, starsFor, type LearnActivity, type LearnScenario, type SimState } from '@simuwork/core';
import { Confetti, Stars } from '../../components/rewards/Rewards';
import { SimRunner } from '../../components/sim/SimRunner';
import { Button, Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { attempts, syncAttempts } from '../../lib/attempts';
import { useI18n } from '../../lib/i18n';
import { pickRushJobs, RUSH_PASS, rushBest, rushScore, rushSeconds, saveRushBest } from '../../lib/rush';

type Result = { score: number; completed: boolean };
type Phase = { at: 'intro' } | { at: 'job'; i: number } | { at: 'done'; spare: number };
const clock = (s: number) => `${Math.floor(Math.max(0, s) / 60)}:${String(Math.max(0, s) % 60).padStart(2, '0')}`;

/** Rush hour (W5.3): three jobs back to back on one clock, with a combo for every job done well. */
export default function Rush() {
  const { eid = '' } = useParams();
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const list = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`) });
  const jobs = pickRushJobs(list.data?.data.activities ?? []);
  const scenarios = useQuery({
    queryKey: ['rush-scenarios', eid, jobs.map((j) => j.id).join(','), locale], enabled: jobs.length >= 2,
    queryFn: () => Promise.all(jobs.map((j) => api<{ data: LearnScenario }>(`/learn/enrolments/${eid}/scenarios/${j.id}?locale=${locale}`).then((r) => r.data))),
  });
  const [phase, setPhase] = useState<Phase>({ at: 'intro' });
  const [results, setResults] = useState<Result[]>([]);
  const [left, setLeft] = useState(0);
  const deadline = useRef(0);
  const attempt = useRef<Promise<string> | null>(null);
  const [round, setRound] = useState(0);
  const posted = useRef(0); // the class league keeps each learner's best (W6.3)
  const total = scenarios.data ? rushSeconds(scenarios.data.map((s) => ({ minutes: s.minutes }))) : 0;

  // The one shared clock.
  useEffect(() => {
    if (phase.at !== 'job') return;
    const id = setInterval(() => {
      const s = Math.round((deadline.current - Date.now()) / 1000);
      setLeft(s);
      if (s <= 0) {
        void attempt.current?.then((aid) => attempts.finish(aid, { completed: false, score: 0, duration_seconds: total, result: {} })).then(() => syncAttempts());
        setResults((r) => [...r, { score: 0, completed: false }]);
        setPhase({ at: 'done', spare: 0 });
      }
    }, 500);
    return () => clearInterval(id);
  }, [phase, total]);

  const begin = (i: number, sc: LearnScenario) => {
    attempt.current = attempts.start({ enrolment_id: eid, activity_id: sc.id, mode: 'job', content_version: sc.content_version, device: 'web' });
    setPhase({ at: 'job', i });
  };
  const start = () => {
    if (!scenarios.data) return;
    setResults([]);
    deadline.current = Date.now() + total * 1000;
    setLeft(total);
    setRound((n) => n + 1);
    begin(0, scenarios.data[0]!);
  };
  const onMove = useCallback((s: SimState, seconds: number) => {
    void attempt.current?.then((id) => attempts.update(id, { result: { events: s.events, variant: s.variant, rush: true }, duration_seconds: seconds }));
  }, []);
  const onDone = useCallback((s: SimState, seconds: number) => {
    if (phase.at !== 'job' || !scenarios.data) return;
    const sc = scenarios.data[phase.i]!;
    const score = scoreRun(sc.content, s.events, 'job', s.variant);
    const current = attempt.current;
    void current?.then((id) => attempts.finish(id, { completed: score.completed, score: score.score, duration_seconds: seconds, result: { events: s.events, variant: s.variant, rush: true } })).then(() => syncAttempts());
    setResults((r) => [...r, { score: score.score, completed: score.completed }]);
    const next = phase.i + 1;
    if (next < scenarios.data.length) begin(next, scenarios.data[next]!);
    else {
      setPhase({ at: 'done', spare: Math.max(0, Math.round((deadline.current - Date.now()) / 1000)) });
      void qc.invalidateQueries({ queryKey: ['learn-rewards', eid] });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [phase, scenarios.data, eid, qc]);

  const back = <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1 text-[14px] font-semibold text-brand hover:underline"><ArrowLeft className="size-4" />{t('rush.back')}</Link>;
  if (list.isLoading || (jobs.length >= 2 && scenarios.isLoading)) return <div className="mx-auto max-w-2xl space-y-4"><Skeleton className="h-10 w-64" /><Skeleton className="h-64" /></div>;
  if (jobs.length < 2 || !scenarios.data) return <div className="mx-auto max-w-2xl space-y-4">{back}<Card className="p-6 text-center text-muted">{t('rush.none')}</Card></div>;
  const sc = scenarios.data;
  const now = rushScore(results, 0);

  if (phase.at === 'job') {
    const job = sc[phase.i]!;
    return (
      <div className="sw-in mx-auto max-w-3xl space-y-3">
        <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-nav px-4 py-3 text-white">
          <Timer className="size-5 text-[#FCD34D]" />
          <span className={cx('text-[22px] font-bold tabular-nums', left <= 30 && 'animate-pulse text-[#FCA5A5]')} aria-live="off">{t('rush.clock', { time: clock(left) })}</span>
          <span className="text-[14px] text-white/80">{t('rush.job', { n: phase.i + 1, total: sc.length })}</span>
          <span className={cx('ml-auto inline-flex items-center gap-1 rounded-full px-3 py-1 text-[14px] font-bold', now.combo > 1 ? 'bg-[#F97316] text-white' : 'bg-white/10')}><Flame className="size-4" />{t('rush.combo', { n: now.combo })}</span>
        </div>
        <h1 className="text-[20px] font-bold text-ink">{job.title}</h1>
        <SimRunner key={`${round}-${phase.i}`} content={job.content} mode="job" clockless customer={job.content.job?.customer ?? null} audio={job.audio} onMove={onMove} onDone={onDone} onQuit={() => setPhase({ at: 'intro' })} />
      </div>
    );
  }

  if (phase.at === 'done') {
    const final = rushScore(results, phase.spare);
    const before = rushBest(eid);
    const isBest = before === null || final.total > before;
    if (isBest && results.length > 0) saveRushBest(eid, final.total);
    if (posted.current !== round) { posted.current = round; void api(`/learn/enrolments/${eid}/rush`, { method: 'POST', body: { score: Math.min(3000, final.total) } }).catch(() => undefined); }
    const avg = results.length ? Math.round(results.reduce((n, r) => n + r.score, 0) / sc.length) : 0;
    return (
      <div className="sw-in mx-auto max-w-md space-y-4 pt-4">
        {isBest && <Confetti />}
        <Card className="p-7 text-center">
          <Trophy className="mx-auto size-10 text-[#F59E0B]" />
          <p className="mt-2 text-[13px] font-bold uppercase tracking-wide text-muted">{results.length < sc.length ? t('rush.timeUp') : t('rush.done')}</p>
          <p className="mt-1 text-[44px] font-black tabular-nums text-ink" aria-label={`${t('rush.score')} ${final.total}`}>{final.total}</p>
          <div className="mt-1 flex justify-center"><Stars n={starsFor(results.length === sc.length && results.every((r) => r.completed), avg >= RUSH_PASS, avg, false)} pop /></div>
          {isBest ? <p className="mt-2 font-bold text-[#0E7C66]">{t('rush.best')}</p> : <p className="mt-2 text-[14px] text-muted">{t('rush.bestWas', { score: before ?? 0 })}</p>}
          <ul className="mt-4 space-y-1 text-left text-[14px]">
            {sc.map((s, i) => (
              <li key={s.id} className="flex justify-between gap-2"><span className="truncate">{s.title}</span><b className="tabular-nums">{results[i] ? `${results[i]!.score}%` : '–'}</b></li>
            ))}
            {phase.spare > 0 && <li className="flex justify-between text-muted"><span className="inline-flex items-center gap-1"><Clock className="size-4" />{t('rush.spare', { n: phase.spare })}</span><b>+{phase.spare}</b></li>}
            {final.best > 1 && <li className="flex justify-between text-muted"><span className="inline-flex items-center gap-1"><Flame className="size-4" />{t('rush.combo', { n: final.best })}</span></li>}
          </ul>
          <Button className="mt-5 w-full" size="lg" icon={<RotateCcw className="size-4" />} onClick={start}>{t('rush.again')}</Button>
        </Card>
        {back}
      </div>
    );
  }

  return (
    <div className="sw-in mx-auto max-w-md space-y-4 pt-4">
      {back}
      <Card className="p-7 text-center">
        <Flame className="mx-auto size-10 text-[#F97316]" />
        <h1 className="mt-2 text-[24px] font-bold text-ink">{t('rush.title')}</h1>
        <p className="mt-2 text-[14px] text-muted">{t('rush.lead')}</p>
        <ol className="mt-4 space-y-1 text-left text-[14px]">{sc.map((s, i) => <li key={s.id}><b>{i + 1}.</b> {s.title}</li>)}</ol>
        <p className="mt-3 inline-flex items-center gap-1 text-[14px] font-semibold"><Timer className="size-4" />{clock(total)}</p>
        {rushBest(eid) !== null && <p className="text-[13px] text-muted">{t('rush.bestWas', { score: rushBest(eid)! })}</p>}
        <Button className="mt-5 w-full" size="lg" onClick={start}>{t('rush.start')}</Button>
      </Card>
    </div>
  );
}
