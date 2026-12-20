import { useState } from 'react';
import { CircleHelp } from 'lucide-react';
import { useI18n } from '../../lib/i18n';
import { cx } from '../ui';

type Step = { key: string; kind: string; done: boolean };

/**
 * 5c-3 (Srini: "lesson, guided, practice, real job, guided, practice… what does it mean? It confuses"): one plain line
 * instead of a chip per step: "1 lesson · 8 workplace jobs · topic quiz", a progress bar, and "How a topic works".
 */
export function TopicSummary({ steps, dark = false }: { steps: Step[]; dark?: boolean }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const lessons = steps.filter((s) => s.kind === 'lesson').length;
  const jobs = steps.filter((s) => s.kind === 'job').length || steps.filter((s) => s.kind === 'practice').length;
  const quiz = steps.some((s) => s.kind === 'quiz');
  const done = steps.filter((s) => s.done).length;
  const pct = steps.length ? Math.round((100 * done) / steps.length) : 0;
  return (
    <div className="mt-3 max-w-md">
      <p className={cx('text-[13px] font-semibold', dark ? 'text-white/85' : 'text-ink')}>{t(quiz ? 'lh4.sum' : 'lh4.sumNoQuiz', { lessons, jobs })}</p>
      <div className={cx('mt-1.5 h-1.5 overflow-hidden rounded-full', dark ? 'bg-white/15' : 'bg-surface-2')} role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('lh4.sumDone', { done, total: steps.length })}>
        <div className={cx('h-full rounded-full', dark ? 'bg-white' : 'bg-brand')} style={{ width: `${pct}%` }} />
      </div>
      <p className={cx('mt-1 flex flex-wrap items-center gap-2 text-[12px]', dark ? 'text-white/70' : 'text-muted')}>
        {t('lh4.sumDone', { done, total: steps.length })}
        <button type="button" aria-expanded={open} onClick={() => setOpen((v) => !v)} className={cx('inline-flex items-center gap-1 font-semibold underline', dark ? 'text-white' : 'text-brand')}>
          <CircleHelp className="size-3.5" aria-hidden />{t('lh4.how')}
        </button>
      </p>
      {open && <p className={cx('mt-1.5 rounded-lg p-2.5 text-[12px] leading-relaxed', dark ? 'bg-white/10 text-white/90' : 'bg-surface-2 text-ink')}>{t('lh4.howText')}</p>}
    </div>
  );
}
