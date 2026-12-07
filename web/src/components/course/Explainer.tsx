import { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Pause, Play, RotateCcw } from 'lucide-react';
import { highlightParts, type LessonBlock } from '@simuwork/core';
import { readParts } from '../../sim/audio';
import { prefersReducedMotion } from '../../sim/motion';
import { useI18n } from '../../lib/i18n';
import { EXPLAINER_ICON, SCENE_TINTS } from './ExplainerIcons';

type B = Extract<LessonBlock, { type: 'explainer' }>;

/**
 * An animated explainer (W4): each scene's picture springs in, its caption is read aloud (natural voice clip or
 * the device voice), and the next scene follows when the voice ends. A few kilobytes instead of a video.
 */
export function Explainer({ b, clips = [], lang, silent = false }: { b: B; clips?: string[]; lang: string; silent?: boolean }) {
  const { t } = useI18n();
  const [i, setI] = useState(0);
  const [playing, setPlaying] = useState(false);
  const stop = useRef<(() => void) | null>(null);
  const n = b.captions.length;
  const reduced = prefersReducedMotion();
  useEffect(() => () => stop.current?.(), []);

  // Read the current scene; when the voice ends, move on (and stop after the last one).
  useEffect(() => {
    if (!playing) return;
    stop.current?.();
    let done = false;
    const next = () => { if (done) return; done = true; if (i < n - 1) setI(i + 1); else setPlaying(false); };
    if (silent) { const timer = window.setTimeout(next, 3500); return () => window.clearTimeout(timer); }
    stop.current = readParts([{ clips: clips[i] ? [clips[i]!] : [], text: b.captions[i]! }], lang, (p) => { if (p < 0) next(); });
    return () => { done = true; stop.current?.(); };
  }, [playing, i, n, b.captions, clips, lang, silent]);

  const Icon = EXPLAINER_ICON[b.icons[i] ?? 'idea'] ?? EXPLAINER_ICON.idea;
  const tint = SCENE_TINTS[i % SCENE_TINTS.length]!;
  const [before, hi, after] = highlightParts(b.captions[i] ?? '', b.highlights[i] ?? '');
  const go = (k: number) => { setI(Math.max(0, Math.min(n - 1, k))); };
  return (
    <section aria-roledescription={t('ex.role')} aria-label={t('ex.label', { n: i + 1, of: n })} className="overflow-hidden rounded-2xl border border-line bg-surface">
      <div className="relative flex min-h-56 flex-col items-center justify-center gap-4 px-6 py-8 text-center" style={{ background: `radial-gradient(120% 90% at 50% 0%, ${tint}22, transparent 70%)` }}>
        <span key={`icon-${i}`} className={reduced ? '' : 'sw-scene-pop'} style={{ color: tint }}>
          <span className="relative grid size-24 place-items-center rounded-[28px] bg-surface shadow-lg ring-1 ring-line">
            <Icon className="size-12" strokeWidth={1.75} aria-hidden />
            <span aria-hidden className={reduced ? 'hidden' : 'sw-ring absolute inset-0 rounded-[28px]'} style={{ boxShadow: `0 0 0 3px ${tint}` }} />
          </span>
        </span>
        <p key={`cap-${i}`} className={`max-w-md text-[18px] font-semibold leading-snug text-ink ${reduced ? '' : 'sw-caption-in'}`} aria-live="polite">
          {before}{hi && <mark className="rounded-md px-1 text-ink" style={{ background: `${tint}33` }}>{hi}</mark>}{after}
        </p>
      </div>
      <div className="flex items-center gap-2 border-t border-line px-3 py-2">
        <button type="button" onClick={() => go(i - 1)} disabled={i === 0} aria-label={t('ex.back')} className="grid size-9 place-items-center rounded-full text-muted hover:bg-surface-2 disabled:opacity-40"><ChevronLeft className="size-5" /></button>
        <button type="button" onClick={() => { if (!playing && i === n - 1) setI(0); setPlaying(!playing); }} aria-label={t(playing ? 'ex.pause' : i === n - 1 && !playing ? 'ex.replay' : 'ex.play')}
          className="grid size-10 place-items-center rounded-full bg-brand text-white">{playing ? <Pause className="size-5" /> : i === n - 1 ? <RotateCcw className="size-5" /> : <Play className="size-5" />}</button>
        <button type="button" onClick={() => go(i + 1)} disabled={i === n - 1} aria-label={t('ex.next')} className="grid size-9 place-items-center rounded-full text-muted hover:bg-surface-2 disabled:opacity-40"><ChevronRight className="size-5" /></button>
        <div className="ml-auto flex gap-1.5" aria-hidden>
          {b.captions.map((_, k) => <span key={k} className="h-1.5 rounded-full transition-all" style={{ width: k === i ? 20 : 6, background: k <= i ? tint : 'var(--sw-line)' }} />)}
        </div>
      </div>
    </section>
  );
}
