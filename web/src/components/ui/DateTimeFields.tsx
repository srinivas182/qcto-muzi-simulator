import { useId } from 'react';
import { useI18n } from '../../lib/i18n';
import { inputClass } from './Field';
import { cx } from './cx';

const HOURS = Array.from({ length: 24 }, (_, h) => String(h).padStart(2, '0'));
const MINUTES = Array.from({ length: 12 }, (_, m) => String(m * 5).padStart(2, '0'));

/**
 * OB-11 (Varad #9, 24 Dec 2026): a date with a labelled Hour and Minute, instead of the browser's date-and-time box,
 * which shows no labels on many phones and computers. The value is "YYYY-MM-DDTHH:MM" (the same as datetime-local);
 * the time is only sent once a date is chosen. Minutes go in 5-minute steps.
 */
export function DateTimeFields({ label, value, onChange, min, required }: { label: string; value: string; onChange: (v: string) => void; min?: string; required?: boolean }) {
  const { t } = useI18n();
  const id = useId();
  const [date = '', time = ''] = value.split('T');
  const [hour = '09', minute = '00'] = time.split(':');
  const set = (d: string, h: string, m: string) => onChange(d ? `${d}T${h}:${m}` : '');
  return (
    <fieldset className="min-w-0">
      <legend className="mb-1.5 text-[13px] font-semibold text-ink">{label}</legend>
      <div className="grid grid-cols-[1.6fr_1fr_1fr] gap-2">
        <div>
          <label htmlFor={`${id}-d`} className="mb-1 block text-[12px] text-muted">{t('dt.date')}</label>
          <input id={`${id}-d`} type="date" className={inputClass} min={min} value={date} required={required} onChange={(e) => set(e.target.value, hour, minute)} />
        </div>
        <div>
          <label htmlFor={`${id}-h`} className="mb-1 block text-[12px] text-muted">{t('dt.hour')}</label>
          <select id={`${id}-h`} className={cx(inputClass, 'px-2')} value={hour} onChange={(e) => set(date, e.target.value, minute)}>
            {HOURS.map((h) => <option key={h} value={h}>{h}</option>)}
          </select>
        </div>
        <div>
          <label htmlFor={`${id}-m`} className="mb-1 block text-[12px] text-muted">{t('dt.minute')}</label>
          <select id={`${id}-m`} className={cx(inputClass, 'px-2')} value={MINUTES.includes(minute) ? minute : '00'} onChange={(e) => set(date, hour, e.target.value)}>
            {MINUTES.map((m) => <option key={m} value={m}>{m}</option>)}
          </select>
        </div>
      </div>
    </fieldset>
  );
}
