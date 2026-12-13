import { useEffect, useRef, useState } from 'react';
import { Play, Square } from 'lucide-react';
import type { ContentAssetItem, LessonBlock } from '@simuwork/core';
import { readParts } from '../../sim/audio';
import { prefersReducedMotion } from '../../sim/motion';
import { useI18n } from '../../lib/i18n';

type B = Extract<LessonBlock, { type: 'avatar' }>;

/** Two original presenters, drawn in SVG (no photos, no downloads). */
const LOOKS = {
  thandi: { skin: '#8D5A3B', hair: '#1F1410', top: '#6D5EF6', bg: '#EEEAFE' },
  sipho: { skin: '#6B4329', hair: '#120C08', top: '#0EA5A4', bg: '#E0F7F6' },
} as const;

/** The animated narrator: blinks, and its mouth moves while it speaks. */
export function NarratorFace({ who, speaking, size = 96 }: { who: B['presenter']; speaking: boolean; size?: number }) {
  const c = LOOKS[who];
  const anim = !prefersReducedMotion();
  return (
    <svg viewBox="0 0 120 120" width={size} height={size} aria-hidden className="shrink-0">
      <circle cx="60" cy="60" r="60" fill={c.bg} />
      <path d="M18 120c4-22 21-34 42-34s38 12 42 34z" fill={c.top} />
      <rect x="51" y="74" width="18" height="16" rx="6" fill={c.skin} />
      {who === 'thandi'
        ? <><circle cx="60" cy="44" r="30" fill={c.hair} /><circle cx="60" cy="18" r="14" fill={c.hair} /></>
        : <path d="M32 46c0-20 12-30 28-30s28 10 28 30v-6c-6-8-16-11-28-11s-22 3-28 11z" fill={c.hair} />}
      <ellipse cx="60" cy="54" rx="24" ry="27" fill={c.skin} />
      <g className={anim ? 'sw-blink' : ''} style={{ transformOrigin: '60px 50px' }}>
        <ellipse cx="51" cy="50" rx="3" ry="3.6" fill="#140d0a" />
        <ellipse cx="69" cy="50" rx="3" ry="3.6" fill="#140d0a" />
      </g>
      <path d="M46 42q5-3 10 0M64 42q5-3 10 0" stroke="#140d0a" strokeWidth="2" fill="none" strokeLinecap="round" />
      <g style={{ transformOrigin: '60px 66px' }} className={speaking && anim ? 'sw-talk' : ''}>
        <ellipse cx="60" cy="66" rx="7" ry={speaking ? 4.5 : 1.6} fill="#3b1410" />
      </g>
      <ellipse cx="45" cy="60" rx="4" ry="2.4" fill="#ff7a8a" opacity="0.35" />
      <ellipse cx="75" cy="60" rx="4" ry="2.4" fill="#ff7a8a" opacity="0.35" />
    </svg>
  );
}

/**
 * The presenter's intro (W4). A real avatar video when HQ has made one (not on data saver); otherwise the animated
 * narrator speaks the script with captions, costing no data beyond its voice clip.
 */
export function AvatarIntro({ b, assets, clips = [], lang, dataSaver }: { b: B; assets: Record<string, ContentAssetItem>; clips?: string[]; lang: string; dataSaver: boolean }) {
  const { t } = useI18n();
  const [speaking, setSpeaking] = useState(false);
  const stop = useRef<(() => void) | null>(null);
  useEffect(() => () => stop.current?.(), []);
  const video = b.video_asset_id ? assets[(dataSaver ? b.low_asset_id : null) ?? b.video_asset_id] : undefined;
  if (video && !(dataSaver && !b.low_asset_id)) {
    return (
      <figure>
        <video controls preload="metadata" playsInline src={video.url} className="mx-auto aspect-video max-h-[70vh] w-full rounded-2xl bg-black object-contain" aria-label={b.script.slice(0, 80)} />
        {b.presenter_name && <figcaption className="mt-2 text-center text-[13px] font-semibold text-muted">{t('av.trainer', { name: b.presenter_name })}</figcaption>}
      </figure>
    );
  }
  const name = t(`av.name.${b.presenter}`);
  const toggle = () => {
    if (speaking) { stop.current?.(); setSpeaking(false); return; }
    setSpeaking(true);
    stop.current = readParts([{ clips, text: b.script }], lang, (i) => { if (i < 0) setSpeaking(false); });
  };
  return (
    <figure className="flex items-start gap-4 rounded-2xl border border-line bg-surface p-4">
      <NarratorFace who={b.presenter} speaking={speaking} />
      <figcaption className="min-w-0 flex-1">
        <p className="text-[12px] font-bold uppercase tracking-wide text-brand">{t('av.says', { name })}</p>
        <p className="mt-1 text-[15px] leading-relaxed text-ink">{b.script}</p>
        <button type="button" onClick={toggle} className="mt-3 inline-flex items-center gap-1.5 rounded-full bg-brand px-3.5 py-1.5 text-[13px] font-semibold text-white">
          {speaking ? <><Square className="size-3.5" />{t('lv.stopReading')}</> : <><Play className="size-4" />{t('av.listen', { name })}</>}
        </button>
      </figcaption>
    </figure>
  );
}
