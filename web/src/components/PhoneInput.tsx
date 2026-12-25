import { useState } from 'react';
import { cx, inputClass } from './ui';

/**
 * Srini, 21 Dec 2026: one phone field everywhere (sign-in, academy sign-up): pick the country, type the number.
 * Sign-up and sign-in now read a number the same way, so a number saved at sign-up is the one that signs in.
 * OPS-4: also adding a learner, and a workplace mentor (by the academy or the host company).
 */
export const COUNTRIES: [string, string][] = [['+27', '🇿🇦'], ['+263', '🇿🇼'], ['+267', '🇧🇼'], ['+266', '🇱🇸'], ['+268', '🇸🇿'], ['+258', '🇲🇿'], ['+264', '🇳🇦'], ['+260', '🇿🇲'], ['+265', '🇲🇼'], ['+254', '🇰🇪'], ['+234', '🇳🇬'], ['+91', '🇮🇳'], ['+44', '🇬🇧'], ['+1', '🇺🇸']];

/** Digits after the country code, per country (as the server checks); unknown codes take 8–12. */
const LENGTHS: Record<string, number[]> = { '+27': [9], '+263': [9], '+267': [7, 8], '+266': [8], '+268': [8], '+258': [8, 9], '+264': [8, 9], '+260': [9], '+265': [7, 9], '+254': [9], '+234': [8, 10], '+91': [10], '+44': [10], '+1': [10] };

/** The full number (+country…) from the picked country and what was typed; a number typed with its own + wins. */
export function fullPhone(cc: string, typed: string): string {
  const raw = typed.trim();
  if (raw.startsWith('+')) return '+' + raw.replace(/\D/g, '');
  return cc + raw.replace(/\D/g, '').replace(/^0+/, '');
}

/** Whether the number has the right length for its country (and is a mobile, for South Africa and India). */
export function phoneOk(full: string): boolean {
  const cc = COUNTRIES.map(([c]) => c).sort((a, b) => b.length - a.length).find((c) => full.startsWith(c));
  const national = cc ? full.slice(cc.length) : '';
  if (!cc) return /^\+[1-9]\d{7,14}$/.test(full);
  if (cc === '+27' && !/^[6-8]/.test(national)) return false;
  if (cc === '+91' && !/^[6-9]/.test(national)) return false;
  return /^\d+$/.test(national) && (LENGTHS[cc] ?? [8, 9, 10, 11, 12]).includes(national.length);
}

export function PhoneInput({ id, label, countryLabel, value, onChange, onBlur, hint, error, autoFocus, required = true, placeholder }: {
  id: string; label: string; countryLabel: string; value: string; onChange: (full: string, typed: string) => void; onBlur?: () => void; hint?: string; error?: string; autoFocus?: boolean;
  /** OPS-4: optional where the number is (a learner added without a phone). */ required?: boolean; placeholder?: string;
}) {
  const [cc, setCc] = useState(() => COUNTRIES.map(([c]) => c).sort((a, b) => b.length - a.length).find((c) => value.startsWith(c)) ?? '+27');
  const [typed, setTyped] = useState(() => (value.startsWith(cc) ? value.slice(cc.length) : value));
  const send = (c: string, n: string) => onChange(n.trim() === '' ? '' : fullPhone(c, n), n);
  return (
    <div>
      <label htmlFor={id} className="mb-1.5 block text-[13px] font-semibold text-ink">{label}</label>
      <div className="flex gap-2">
        <select aria-label={countryLabel} value={cc} onChange={(e) => { setCc(e.target.value); send(e.target.value, typed); }}
          className="h-11 w-[104px] shrink-0 rounded-xl border border-line bg-surface px-2 text-[15px] text-ink shadow-xs focus:border-brand focus:outline-none focus:ring-4 focus:ring-[var(--brand-ring)]">
          {COUNTRIES.map(([code, flag]) => <option key={code} value={code}>{flag} {code}</option>)}
        </select>
        <input id={id} className={cx(inputClass, 'min-w-0 flex-1', error && 'border-[#C92A2F]')} type="tel" inputMode="tel" autoComplete="tel-national"
          placeholder={placeholder ?? (cc === '+27' ? '082 123 4567' : cc === '+91' ? '98765 43210' : '')} value={typed} onChange={(e) => { setTyped(e.target.value); send(cc, e.target.value); }}
          onBlur={onBlur} aria-invalid={error ? true : undefined} aria-describedby={`${id}-help`} autoFocus={autoFocus} required={required} />
      </div>
      {error ? <p id={`${id}-help`} role="alert" className="mt-1.5 text-[13px] font-medium text-[#C92A2F]">{error}</p>
        : hint ? <p id={`${id}-help`} className="mt-1.5 text-[13px] text-muted">{hint}</p> : null}
    </div>
  );
}
