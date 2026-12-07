import { prefersReducedMotion } from '../../sim/motion';
import { cx } from '../ui';
import { useI18n } from '../../lib/i18n';

/** A flashcard that flips in 3D (W4). Front: the question; back: the answer. Keyboard and screen-reader friendly. */
export function FlipCard({ front, back, flipped, onFlip, hint }: { front: string; back: string; flipped: boolean; onFlip: () => void; hint?: string }) {
  const { t } = useI18n();
  const motion = !prefersReducedMotion();
  return (
    <button type="button" onClick={onFlip} aria-pressed={flipped} aria-label={flipped ? `${t('fc.answer')}: ${back}` : `${t('fc.question')}: ${front}. ${t('fc.tapToFlip')}`}
      className="group block w-full [perspective:1200px]">
      <span className={cx('relative block min-h-56 w-full rounded-3xl [transform-style:preserve-3d]', motion && 'transition-transform duration-500 ease-out', flipped && '[transform:rotateY(180deg)]')}>
        <span className="absolute inset-0 flex flex-col items-center justify-center gap-3 rounded-3xl border border-line bg-surface p-6 text-center shadow-sm [backface-visibility:hidden]">
          <span className="text-[12px] font-bold uppercase tracking-wide text-brand">{t('fc.question')}</span>
          <span className="text-[20px] font-bold leading-snug text-ink">{front}</span>
          <span className="text-[12px] text-muted">{hint ?? t('fc.tapToFlip')}</span>
        </span>
        <span className="absolute inset-0 flex flex-col items-center justify-center gap-3 rounded-3xl bg-nav p-6 text-center text-white shadow-sm [backface-visibility:hidden] [transform:rotateY(180deg)]">
          <span className="text-[12px] font-bold uppercase tracking-wide text-white/70">{t('fc.answer')}</span>
          <span className="text-[18px] font-semibold leading-snug">{back}</span>
        </span>
      </span>
    </button>
  );
}
