import { Check } from 'lucide-react';
import type { Quality } from '../../sim/quality';
import { cx } from '../ui';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core/locales/en';

type T = (k: MessageKey, v?: Record<string, string | number>) => string;

/** A look the learner can choose: one of the 3D qualities, or no 3D at all (big buttons, works on anything). */
export type Look = Quality | 'none';

/**
 * Choose how the simulator looks (Sprint C1.1), with a preview of each and what it costs in data, so a learner on a
 * weak signal or an old phone can pick knowingly. The previews are drawn here in a few lines of SVG: they download
 * nothing.
 */
export function LookPicker({ current, looks, detailKb, dataSaver, onPick }: {
  current: Look; looks: Look[]; detailKb: number; dataSaver: boolean; onPick: (l: Look) => void;
}) {
  const { t } = useI18n();
  const cost = (l: Look) => {
    if ((l === 'detailed' || (l === 'cinematic' && !dataSaver)) && detailKb > 0) return t('sim.lookCost', { kb: detailKb });
    return t('sim.lookFree');
  };
  return (
    <div role="group" aria-label={t('sim.look')} className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
      {looks.map((l) => (
        <button key={l} type="button" aria-pressed={current === l} aria-label={name(l, t)} onClick={() => onPick(l)}
          className={cx('relative flex flex-col overflow-hidden rounded-xl border-[1.5px] bg-surface text-left transition hover:border-brand',
            current === l ? 'border-brand ring-2 ring-brand/25' : 'border-line')}>
          <Preview look={l} />
          <span className="px-2.5 pt-2 text-[13px] font-semibold text-ink">{name(l, t)}</span>
          <span className="px-2.5 text-[12px] leading-snug text-muted">{t(`sim.lookAbout.${l}`)}</span>
          <span className="px-2.5 pb-2 pt-1 text-[11px] font-semibold uppercase tracking-wide text-brand">{cost(l)}</span>
          {current === l && <Check aria-hidden className="absolute right-1.5 top-1.5 size-4 rounded-full bg-brand p-0.5 text-white" />}
        </button>
      ))}
    </div>
  );
}

export function name(l: Look, t: T): string {
  return l === 'none' ? t('sim.lookNone') : l === 'simple' ? t('sim.lookSimple') : l === 'standard' ? t('sim.lookStandard')
    : l === 'detailed' ? t('sim.lookDetailedName') : t('sim.lookCinematic');
}

/** A tiny bench drawn in the style of each look: flat, shaded, detailed, or lit like a film. */
function Preview({ look }: { look: Look }) {
  if (look === 'none') {
    return (
      <svg viewBox="0 0 120 56" className="h-14 w-full bg-surface-2" aria-hidden>
        {[0, 1, 2].map((i) => <rect key={i} x={10 + i * 35} y="14" width="30" height="28" rx="5" fill="var(--surface)" stroke="var(--sw-line)" strokeWidth="1.5" />)}
      </svg>
    );
  }
  const flat = look === 'simple';
  const film = look === 'cinematic';
  const id = `lp-${look}`;
  return (
    <svg viewBox="0 0 120 56" className="h-14 w-full" aria-hidden style={{ background: film ? '#2a2f3a' : '#e9eef2' }}>
      <defs>
        <linearGradient id={`${id}-top`} x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor={flat ? '#7b8794' : '#a8b3bf'} /><stop offset="1" stopColor={flat ? '#7b8794' : '#5f6b78'} /></linearGradient>
        <radialGradient id={`${id}-pool`} cx="0.5" cy="0.55" r="0.55"><stop offset="0" stopColor="#ffe9c9" stopOpacity="0.55" /><stop offset="1" stopColor="#ffe9c9" stopOpacity="0" /></radialGradient>
      </defs>
      {film && <ellipse cx="60" cy="38" rx="56" ry="20" fill={`url(#${id}-pool)`} />}
      {!flat && <ellipse cx="62" cy="45" rx="34" ry="5" fill="#000" opacity={film ? 0.5 : 0.18} />}
      {/* The bench and a phone on it. */}
      <path d="M22 40 L60 30 L98 40 L60 50 Z" fill={`url(#${id}-top)`} />
      <path d="M48 36 L62 32 L74 35 L60 39 Z" fill={flat ? '#2b3440' : '#1d2430'} />
      {!flat && <path d="M51 35.6 L62 32.7 L71 35 L60 37.9 Z" fill={film ? '#7fb2ff' : '#4a78c2'} opacity="0.85" />}
      {(look === 'detailed' || film) && <><circle cx="84" cy="38" r="3.2" fill="#c8102e" /><rect x="30" y="37" width="12" height="2.4" rx="1.2" fill="#e0a526" transform="rotate(-14 36 38)" /></>}
      {film && <path d="M22 40 L60 30 L98 40" fill="none" stroke="#9cc4ff" strokeWidth="1.2" opacity="0.8" />}
    </svg>
  );
}
