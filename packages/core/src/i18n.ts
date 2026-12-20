export const LOCALES = { en: 'English', zu: 'isiZulu', af: 'Afrikaans', xh: 'isiXhosa' } as const;
export type Locale = keyof typeof LOCALES;

export const isLocale = (v: unknown): v is Locale => typeof v === 'string' && v in LOCALES;

/** Fill {placeholders}; unknown ones are left as they are. */
export function format(template: string, vars?: Record<string, string | number>): string {
  if (!vars) return template;
  return template.replace(/\{(\w+)\}/g, (m, k: string) => (k in vars ? String(vars[k]) : m));
}

export const sectionKey = (section: string) => 'section.' + section.toLowerCase().replace(/\s+/g, '_');

/** Pick a supported language from device or browser preferences (e.g. ["zu-ZA", "en-ZA"]). */
export function pickLocale(preferred: readonly string[]): Locale {
  for (const tag of preferred) {
    const base = tag.toLowerCase().split(/[-_]/)[0];
    if (isLocale(base)) return base;
  }
  return 'en';
}

/**
 * The locale for formatting dates, times and numbers in South Africa: day month year ("1 Feb 2027", "2027/02/01"),
 * 24-hour times. Afrikaans uses af-ZA; English, isiZulu and isiXhosa use en-ZA, because the zu and xh locale data in
 * browsers and phones falls back to the US order ("Feb 1, 2027").
 */
export function intlLocale(locale: string): string {
  return locale === 'af' ? 'af-ZA' : 'en-ZA';
}
