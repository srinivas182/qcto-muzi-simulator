import { useCallback, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, Dumbbell, RotateCcw } from 'lucide-react';
import { scoreRun, starsFor, type LearnScenario, type SimState } from '@simuwork/core';
import { Confetti, Stars } from '../../components/rewards/Rewards';
import { SimRunner } from '../../components/sim/SimRunner';
import { Button, Card, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

interface Taster { academy: string; programme: { title: string; slug: string }; scenario: LearnScenario }

/**
 * W6.2: "Try a simulator" from an academy's website. A visitor plays one simulator in practice mode without
 * signing up; nothing is saved. At the end: how it went, and the way to apply for the whole programme.
 */
export default function Try() {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['taster', locale], queryFn: () => api<{ data: Taster }>(`/site/taster?locale=${locale}`), retry: false });
  const [run, setRun] = useState(0);
  const [playing, setPlaying] = useState(false);
  const [done, setDone] = useState<{ score: number; stars: number } | null>(null);
  const sc = q.data?.data.scenario;
  const onDone = useCallback((s: SimState) => {
    if (!sc) return;
    const r = scoreRun(sc.content, s.events, 'practice', s.variant);
    setDone({ score: r.score, stars: starsFor(r.completed, r.passed, r.score, r.critical) });
    setPlaying(false);
  }, [sc]);
  const noop = useCallback(() => undefined, []);

  if (q.isError) return <div className="mx-auto max-w-md pt-10"><Card className="p-6 text-center text-muted">{t('try.off')}</Card></div>;
  if (!q.data || !sc) return <div className="mx-auto max-w-2xl space-y-4 pt-6"><Skeleton className="h-10 w-72" /><Skeleton className="h-72" /></div>;
  const d = q.data.data;
  const apply = <a href={`/apply/${d.programme.slug}`} className="inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-5 text-[15px] font-semibold text-white">{t('try.apply', { programme: d.programme.title })}<ArrowRight className="size-4" /></a>;

  if (playing) {
    return (
      <div className="sw-in mx-auto max-w-3xl px-1 pt-4">
        <h1 className="mb-3 text-[20px] font-bold text-ink">{sc.title}</h1>
        <SimRunner key={run} content={sc.content} mode="practice" customer={null} audio={sc.audio} onMove={noop} onDone={onDone} onQuit={() => setPlaying(false)} />
      </div>
    );
  }

  return (
    <div className="sw-in mx-auto max-w-md space-y-4 px-1 pt-6">
      {done && done.stars >= 2 && <Confetti />}
      <Card className="p-7 text-center">
        <p className="text-[13px] font-bold uppercase tracking-wide text-muted">{d.academy} · {d.programme.title}</p>
        {done ? (
          <>
            <h1 className="mt-2 text-[24px] font-bold text-ink">{t('try.doneTitle')}</h1>
            <div className="mt-2 flex justify-center"><Stars n={done.stars} pop /></div>
            <p className="mt-2 text-[15px] text-ink">{t('try.doneBody', { score: done.score })}</p>
            <div className="mt-5 space-y-2">
              {apply}
              <Button variant="ghost" className="w-full" icon={<RotateCcw className="size-4" />} onClick={() => { setDone(null); setRun((n) => n + 1); setPlaying(true); }}>{t('try.again')}</Button>
            </div>
          </>
        ) : (
          <>
            <Dumbbell className="mx-auto mt-3 size-10 text-brand" />
            <h1 className="mt-2 text-[24px] font-bold text-ink">{sc.title}</h1>
            {sc.summary && <p className="mt-2 text-[14px] text-muted">{sc.summary}</p>}
            <p className="mt-3 text-[13px] text-muted">{t('try.lead', { minutes: sc.minutes })}</p>
            <Button className="mt-5 w-full" size="lg" onClick={() => { setRun((n) => n + 1); setPlaying(true); }}>{t('try.start')}</Button>
          </>
        )}
      </Card>
    </div>
  );
}
