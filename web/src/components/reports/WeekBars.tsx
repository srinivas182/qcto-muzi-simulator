import { useState } from 'react';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

/**
 * Eight weeks of one measure as thin bars (Sprint 9.3). One series, so no legend: the card title names it. Bars
 * have 4px rounded tops on a shared baseline with a 2px gap; hovering (or focusing) a week shows its value. The
 * table view is the CSV export beside each chart.
 */
export function WeekBars({ label, weeks, values, unit = '' }: { label: string; weeks: string[]; values: (number | null)[]; unit?: string }) {
  const { locale } = useI18n();
  const [hover, setHover] = useState<number | null>(null);
  const max = Math.max(1, ...values.map((v) => v ?? 0));
  const last = values[values.length - 1];
  const day = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' });
  const shown = hover ?? values.length - 1;
  return (
    <figure className="rounded-2xl border border-line bg-surface p-4">
      <figcaption className="flex items-baseline justify-between gap-2">
        <span className="text-[13px] font-semibold text-muted">{label}</span>
        <span className="text-[13px] text-muted">{hover === null ? '' : day(weeks[hover]!)}</span>
      </figcaption>
      <p className="mt-1 text-[24px] font-bold tabular-nums text-ink">{values[shown] === null ? '–' : `${values[shown]}${unit}`}</p>
      <div className="mt-2 flex h-16 items-end gap-[2px]" role="img" aria-label={`${label}: ${values.map((v, i) => `${day(weeks[i]!)} ${v ?? '–'}${unit}`).join(', ')}`}>
        {values.map((v, i) => (
          <button key={weeks[i]} type="button" tabIndex={-1} aria-hidden onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)} onFocus={() => setHover(i)}
            className="flex h-full flex-1 items-end" title={`${day(weeks[i]!)}: ${v ?? '–'}${unit}`}>
            <span className="block w-full rounded-t-[4px]" style={{ height: `${v === null ? 0 : Math.max(4, (100 * v) / max)}%`, background: i === values.length - 1 ? 'var(--brand-primary)' : 'color-mix(in oklab, var(--brand-primary) 55%, transparent)', opacity: hover === null || hover === i ? 1 : 0.5 }} />
          </button>
        ))}
      </div>
      {last === null && <span className="sr-only">–</span>}
    </figure>
  );
}
