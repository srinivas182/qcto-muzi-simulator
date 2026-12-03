import { lazy, Suspense, useEffect, useMemo, useState } from 'react';
import { Pause, Play, RotateCcw, SkipForward, Sparkles } from 'lucide-react';
import { expertMoves, objectLabel, simReducer, startRun, SCENE_INFO, type ScenarioContent, type SimAction, type SimEvent, type SimState } from '@simuwork/core';
import { Button, cx } from '../ui';
import { useI18n } from '../../lib/i18n';
import { canWebGL } from '../../lib/webgl';
import { prefersReducedMotion } from '../../sim/motion';

const Scene3D = lazy(() => import('./Scene3D'));

/**
 * Replay against the expert (Sprint W3.4): the expert does the same job, step by step, in the same scene and the
 * same fault as the learner's run; beside each step, what the learner did first. Plays by itself (one step every
 * two seconds) or a step at a time; with reduced motion it never plays by itself.
 */
export function ExpertReplay({ content, run }: { content: ScenarioContent; run: SimState }) {
  const { t, locale } = useI18n();
  const moves = useMemo(() => expertMoves(run.steps), [run.steps]);
  const [i, setI] = useState(0); // steps the expert has done
  const [playing, setPlaying] = useState(false);
  const state = useMemo(() => {
    let s: SimState = startRun(content, 'practice', run.variant);
    for (const m of moves.slice(0, i).flat()) s = simReducer(simReducer(s, { ...m, t: 0 } as SimAction), { type: 'dismiss' } as SimAction);
    return s;
  }, [content, run.variant, moves, i]);
  useEffect(() => {
    if (!playing || i >= moves.length) { if (i >= moves.length) setPlaying(false); return; }
    const timer = setTimeout(() => setI((n) => n + 1), 2000);
    return () => clearTimeout(timer);
  }, [playing, i, moves.length]);

  const label = (id: string) => objectLabel(content.scene, id, locale);
  const kit = SCENE_INFO[content.scene]?.kit ?? 'bench';
  const say = (st: SimState['steps'][number]): string => {
    if (st.type === 'choose') return st.options[st.answer] ?? '';
    if (st.type === 'place') return `${label(st.target)} → ${label(st.slot)}`;
    if (st.type === 'type') return st.answers[0] ?? '';
    return label(st.target);
  };
  const yours = (st: SimState['steps'][number]): string | null => {
    const e: SimEvent | undefined = run.events.find((x) => x.step === st.id && x.action !== 'hint' && x.action !== 'coach');
    if (!e?.value) return null;
    if (e.action === 'choose' && st.type === 'choose') return st.options[Number(e.value)] ?? e.value;
    if (e.action === 'place') return e.value.split('>').map(label).join(' → ');
    if (e.action === 'type') return e.value.slice(e.value.indexOf('=') + 1);
    return label(e.value);
  };
  const current = run.steps[Math.max(0, i - 1)];

  return (
    <section aria-labelledby="expert-replay" className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <h2 id="expert-replay" className="flex flex-1 items-center gap-2 text-[15px] font-bold text-ink"><Sparkles className="size-4 text-brand" />{t('rp.title')}</h2>
        {!prefersReducedMotion() && <Button size="sm" variant="secondary" icon={playing ? <Pause className="size-4" /> : <Play className="size-4" />} onClick={() => { if (i >= moves.length) setI(0); setPlaying((p) => !p); }}>{t(playing ? 'rp.pause' : 'rp.play')}</Button>}
        <Button size="sm" variant="secondary" icon={<SkipForward className="size-4" />} disabled={i >= moves.length} onClick={() => { setPlaying(false); setI((n) => Math.min(moves.length, n + 1)); }}>{t('rp.next')}</Button>
        <Button size="sm" variant="ghost" icon={<RotateCcw className="size-4" />} onClick={() => { setPlaying(false); setI(0); }}>{t('rp.restart')}</Button>
      </div>
      {kit === 'bench' && canWebGL() && (
        <div className="relative h-64 overflow-hidden rounded-2xl border border-line bg-surface-2 sm:h-80">
          <Suspense fallback={null}>
            <Scene3D sceneId={content.scene} scene={state.scene} holding={null} effect={null} onTap={() => undefined} label={current?.prompt ?? ''} quality="standard" />
          </Suspense>
          {i > 0 && current && <p aria-live="polite" className="absolute inset-x-3 bottom-3 rounded-xl bg-black/65 px-3 py-2 text-[13px] text-white">{t('rp.expertDid', { n: i, move: say(current) })}</p>}
        </div>
      )}
      <ol className="divide-y divide-line rounded-2xl border border-line">
        {run.steps.map((st, n) => {
          const mine = yours(st);
          const same = (run.mistakes[st.id] ?? 0) === 0 && !run.hints[st.id];
          return (
            <li key={st.id} className={cx('grid gap-1 px-4 py-2.5 text-[13px] sm:grid-cols-[1.5rem_1fr_1fr_1fr]', n < i && 'bg-brand/5')}>
              <span className="font-bold text-muted">{n + 1}</span>
              <span className="font-semibold text-ink">{st.prompt}</span>
              <span className={cx(same ? 'text-[#0B7A5C]' : 'text-[#C92A2F]')}><span className="sr-only">{t('rp.you')}: </span>{mine ?? '—'}</span>
              <span className="text-ink"><span className="sr-only">{t('rp.expert')}: </span><b>{say(st)}</b></span>
            </li>
          );
        })}
      </ol>
      <p className="text-[12px] text-muted">{t('rp.legend')}</p>
    </section>
  );
}
