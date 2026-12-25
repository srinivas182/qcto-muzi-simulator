import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import type { MessageKey, Messages } from '@simuwork/core/locales/en';
// U1-2: English in the first load is only the learner and play text; staff and HQ text load with their screens.
import enBase from 'virtual:locale/en/base';

/**
 * Tiny i18n: English ships with the app; other languages load on demand (a few KB each),
 * so changing language never slows the first page.
 */
import { format, isLocale, type Locale } from '@simuwork/core';

export { format, isLocale, LOCALES, sectionKey, type Locale } from '@simuwork/core';

type Part = () => Promise<{ default: Record<string, string> }>;

/** Each language loads in two parts (see packages/core/src/locales/parts.ts): learners never download staff text. */
const loaders: Record<Exclude<Locale, 'en'>, { learner: Part; account: Part; play: Part; staff: Part; qa: Part; site: Part; flow: Part; hq: Part; hqcode: Part; sims: Part }> = {
  zu: { learner: () => import('virtual:locale/zu/learner'), account: () => import('virtual:locale/zu/account'), play: () => import('virtual:locale/zu/play'), staff: () => import('virtual:locale/zu/staff'), qa: () => import('virtual:locale/zu/qa'), site: () => import('virtual:locale/zu/site'), flow: () => import('virtual:locale/zu/flow'), hq: () => import('virtual:locale/zu/hq'), hqcode: () => import('virtual:locale/zu/hqcode'), sims: () => import('virtual:locale/zu/sims') },
  af: { learner: () => import('virtual:locale/af/learner'), account: () => import('virtual:locale/af/account'), play: () => import('virtual:locale/af/play'), staff: () => import('virtual:locale/af/staff'), qa: () => import('virtual:locale/af/qa'), site: () => import('virtual:locale/af/site'), flow: () => import('virtual:locale/af/flow'), hq: () => import('virtual:locale/af/hq'), hqcode: () => import('virtual:locale/af/hqcode'), sims: () => import('virtual:locale/af/sims') },
  xh: { learner: () => import('virtual:locale/xh/learner'), account: () => import('virtual:locale/xh/account'), play: () => import('virtual:locale/xh/play'), staff: () => import('virtual:locale/xh/staff'), qa: () => import('virtual:locale/xh/qa'), site: () => import('virtual:locale/xh/site'), flow: () => import('virtual:locale/xh/flow'), hq: () => import('virtual:locale/xh/hq'), hqcode: () => import('virtual:locale/xh/hqcode'), sims: () => import('virtual:locale/xh/sims') },
};

const loadEnSims: Part = () => import('virtual:locale/en/sims');
const loadEnStaff: Part = () => Promise.all([import('virtual:locale/en/staff'), import('virtual:locale/en/qa'), import('virtual:locale/en/site'), import('virtual:locale/en/flow')]).then(([a, b, d, c]) => ({ default: { ...a.default, ...b.default, ...d.default, ...c.default } }));
const loadEnHq: Part = () => Promise.all([import('virtual:locale/en/hq'), import('virtual:locale/en/hqcode')]).then(([a, b]) => ({ default: { ...a.default, ...b.default } }));

/**
 * English text that arrives with the screen that uses it (P2a-2: the coding workbench registers its text when its
 * code loads, before it renders), so the first download stays within budget. Looked up after the loaded text.
 */
const lateEnglish: Record<string, string> = {};
export function registerEnglish(messages: Record<string, string>): void {
  Object.assign(lateEnglish, messages);
}

const KEY = 'sw-locale';

export function storedLocale(): Locale | null {
  try {
    const v = localStorage.getItem(KEY);
    return isLocale(v) ? v : null;
  } catch {
    return null;
  }
}

type T = (key: MessageKey, vars?: Record<string, string | number>) => string;

interface I18n {
  locale: Locale;
  setLocale: (l: Locale) => void;
  t: T;
  /** Translate a key that comes from the API (e.g. nav.<id>), falling back to the given text. */
  tx: (key: string, fallback: string, vars?: Record<string, string | number>) => string;
  /** Staff screens call this so the staff part of the language loads too. */
  needStaff: () => void;
  /** HQ screens call this so the HQ part (content studios) loads too. */
  needHq: () => void;
  /** U1-2: English staff text has arrived (staff screens wait for it, so no raw keys flash). */
  staffReady: boolean;
  /** U2-4c: the simulator desks' text (part "sims"); the desks call this and wait for simsReady. */
  needSims: () => void;
  simsReady: boolean;
}

const Ctx = createContext<I18n | null>(null);

export function I18nProvider({ children, initial }: { children: ReactNode; initial?: Locale }) {
  const [locale, setLocaleState] = useState<Locale>(initial ?? storedLocale() ?? 'en');
  const [loaded, setLoaded] = useState<Record<string, Record<string, string>>>({});
  const [staff, setStaff] = useState(false);
  const [hq, setHq] = useState(false);
  const [enHq, setEnHq] = useState<Record<string, string>>({});
  const [enStaff, setEnStaff] = useState<Record<string, string>>({});
  const [sims, setSims] = useState(false);
  const [enSims, setEnSims] = useState<Record<string, string>>({});
  // Until a part has loaded, English shows (no blank labels).
  const messages = useMemo(
    () => (locale === 'en' ? ({ ...enBase, ...enStaff, ...enHq, ...enSims } as Messages) : { ...loaded[`${locale}/learner`], ...loaded[`${locale}/account`], ...loaded[`${locale}/play`], ...loaded[`${locale}/staff`], ...loaded[`${locale}/qa`], ...loaded[`${locale}/site`], ...loaded[`${locale}/flow`], ...loaded[`${locale}/hq`], ...loaded[`${locale}/hqcode`], ...loaded[`${locale}/sims`] }) as Messages,
    [locale, loaded, enHq, enStaff, enSims],
  );

  // English staff text (U1-2): loads with staff screens, or the first time any screen asks for a key it lacks.
  useEffect(() => {
    if (!staff) return;
    let live = true;
    loadEnStaff().then((m) => live && setEnStaff(m.default)).catch(() => undefined);
    return () => { live = false; };
  }, [staff]);
  useEffect(() => {
    if (!sims) return;
    let live = true;
    loadEnSims().then((m) => live && setEnSims(m.default)).catch(() => undefined);
    return () => { live = false; };
  }, [sims]);

  // English HQ text: needed by HQ screens in every language (it is also the fallback for untranslated keys).
  useEffect(() => {
    if (!hq) return;
    let live = true;
    loadEnHq().then((m) => live && setEnHq(m.default)).catch(() => undefined);
    return () => { live = false; };
  }, [hq]);
  const en = useMemo(() => ({ ...enBase, ...enStaff, ...enHq, ...enSims }) as Messages, [enHq, enStaff, enSims]);

  useEffect(() => {
    document.documentElement.lang = locale;
    if (locale === 'en') return;
    let live = true;
    const wanted: ('learner' | 'account' | 'play' | 'staff' | 'qa' | 'site' | 'flow' | 'hq' | 'hqcode' | 'sims')[] = ['learner', 'account', 'play', ...(staff ? ['staff' as const, 'qa' as const, 'site' as const, 'flow' as const] : []), ...(hq ? ['hq' as const, 'hqcode' as const] : []), ...(sims ? ['sims' as const] : [])];
    for (const part of wanted) {
      const key = `${locale}/${part}`;
      if (loaded[key]) continue;
      loaders[locale][part]()
        .then((m) => live && setLoaded((all) => ({ ...all, [key]: m.default })))
        .catch(() => undefined);
    }
    return () => {
      live = false;
    };
  }, [locale, loaded, staff, hq, sims]);

  const setLocale = useCallback((l: Locale) => {
    setLocaleState(l);
    try {
      localStorage.setItem(KEY, l);
    } catch {
      /* ignore */
    }
  }, []);

  const value = useMemo<I18n>(() => {
    const lookup = (key: string): string | undefined => {
      const v = (messages as Record<string, string>)[key] ?? (en as Record<string, string>)[key] ?? lateEnglish[key];
      // A learner screen using a staff key: fetch the staff text once (the label shows as soon as it arrives).
      if (v === undefined && (key.startsWith('tsd.') || key.startsWith('lpw.'))) { if (!sims) queueMicrotask(() => setSims(true)); } else if (v === undefined && !staff) queueMicrotask(() => setStaff(true));
      return v;
    };
    return {
      locale,
      setLocale,
      t: (key, vars) => format(lookup(key) ?? key, vars),
      tx: (key, fallback, vars) => format(lookup(key) ?? fallback, vars),
      needStaff: () => setStaff(true),
      needHq: () => setHq(true),
      staffReady: Object.keys(enStaff).length > 0,
      needSims: () => setSims(true),
      simsReady: Object.keys(enSims).length > 0 && (locale === 'en' || loaded[`${locale}/sims`] !== undefined),
    };
  }, [locale, messages, setLocale, en, staff, enStaff, sims, enSims, loaded]);

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useI18n(): I18n {
  const ctx = useContext(Ctx);
  if (!ctx) throw new Error('useI18n must be used inside I18nProvider');
  return ctx;
}
