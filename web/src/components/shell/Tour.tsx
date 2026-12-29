import { useCallback, useEffect, useLayoutEffect, useState } from 'react';
import type { Session } from '@simuwork/core';
import { useI18n } from '../../lib/i18n';
import { api } from '../../lib/api';
import type { MessageKey } from '@simuwork/core/locales/en';

/**
 * W6.1: a short first-run tour, shown once per person on this device and replayable from the user menu. It
 * spotlights the real menu items; where one is hidden (a closed menu on a phone) the card shows in the middle.
 */
const STEPS: Record<'learner' | 'admin', string[]> = {
  learner: ['welcome', 'learn', 'learn.simulate', 'learn.courses', 'learn.progress', 'end'],
  admin: ['welcome', 'admin', 'admin.learners', 'admin.applications', 'admin.cohorts', 'teach.attendance', 'admin.reports', 'admin.website', 'end'],
};
import { TOUR_EVENT } from './tourEvent';

export { TOUR_EVENT };
const key = (id: string) => `sw.tour.${id}`;

function target(step: string): HTMLElement | null {
  for (const el of Array.from(document.querySelectorAll<HTMLElement>(`[data-tour="nav:${step}"]`))) {
    const r = el.getBoundingClientRect();
    if (r.width > 0 && r.height > 0) return el;
  }
  return null;
}

export function Tour({ session }: { session: Session }) {
  const { t, tx } = useI18n();
  const kind: 'learner' | 'admin' | null = session.area !== 'tenant' ? null
    : session.permissions.includes('tenant.dashboard.view') ? 'admin' : session.permissions.includes('learning.use') ? 'learner' : null;
  const ids = new Set(session.navigation.map((n) => n.id));
  const steps = kind ? STEPS[kind].filter((s) => s === 'welcome' || s === 'end' || ids.has(s)) : [];
  const [i, setI] = useState<number | null>(null);
  const [rect, setRect] = useState<DOMRect | null>(null);

  useEffect(() => {
    if (!kind) return;
    let seen = true;
    // Automated tests and support sessions skip the first-run tour; the replay button still works.
    try { seen = import.meta.env.MODE === 'test' || session.user.tour_done === true || localStorage.getItem('sw.tour.off') === '1' || localStorage.getItem(key(session.user.id)) === 'done'; } catch { /* private mode: no tour */ }
    if (!seen) setI(0);
    const replay = () => setI(0);
    window.addEventListener(TOUR_EVENT, replay);
    return () => window.removeEventListener(TOUR_EVENT, replay);
  }, [kind, session.user.id, session.user.tour_done]);

  const step = i === null ? null : steps[i] ?? null;
  useLayoutEffect(() => {
    if (!step) return;
    // OB-8: scroll the menu item into view first, then measure it (measuring first left the spotlight where the
    // item had been: "Attendance" lit nothing, "Reports" lit the academy name). Re-measure when anything scrolls.
    const measure = () => { const el = target(step); setRect(el ? el.getBoundingClientRect() : null); };
    target(step)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    measure();
    const frame = requestAnimationFrame(measure);
    window.addEventListener('resize', measure);
    window.addEventListener('scroll', measure, true);
    return () => { cancelAnimationFrame(frame); window.removeEventListener('resize', measure); window.removeEventListener('scroll', measure, true); };
  }, [step]);

  const finish = useCallback(() => {
    setI(null);
    try { localStorage.setItem(key(session.user.id), 'done'); } catch { /* ignore */ }
    // Varad, 29 Dec 2026: remembered on the account too, so Incognito or a new phone does not show it again.
    if (!session.user.tour_done) void api('/auth/preferences', { method: 'PATCH', body: { tour_done: true } }).catch(() => undefined);
  }, [session.user.id, session.user.tour_done]);
  useEffect(() => {
    if (i === null) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') finish();
      if (e.key === 'ArrowRight') setI((n) => (n !== null && n < steps.length - 1 ? n + 1 : n));
      if (e.key === 'ArrowLeft') setI((n) => (n ? n - 1 : n));
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [i, steps.length, finish]);

  if (i === null || !step || !kind) return null;
  const spot = step !== 'welcome' && step !== 'end' ? rect : null;
  const card = spot
    ? { top: Math.min(window.innerHeight - 220, Math.max(12, spot.top - 8)), left: spot.right + 16 + 320 < window.innerWidth ? spot.right + 16 : Math.max(12, Math.min(window.innerWidth - 332, spot.left)) }
    : null;
  const last = i === steps.length - 1;
  // Learner words load with the learner part; the admin tour's words (tad.*) with the staff part.
  const prefix = kind === 'learner' ? 'tour.learner.' : 'tad.';
  const title = step === 'welcome' || step === 'end' ? t(`${prefix}${step}` as MessageKey) : tx(`nav.${step}`, step);
  const body = t(`${prefix}${step === 'welcome' || step === 'end' ? `${step}Body` : step.replace(/\./g, '_')}` as MessageKey);

  return (
    <div className="fixed inset-0 z-[80]" role="dialog" aria-modal="true" aria-label={t('tour.label')}>
      {spot ? (
        <div aria-hidden className="pointer-events-none fixed rounded-xl ring-2 ring-accent transition-all duration-300 motion-reduce:transition-none"
          style={{ top: spot.top - 4, left: spot.left - 4, width: spot.width + 8, height: spot.height + 8, boxShadow: '0 0 0 9999px rgba(8,12,30,.6)' }} />
      ) : <div aria-hidden className="fixed inset-0 bg-[rgba(8,12,30,.6)]" />}
      <div className="sw-in fixed w-[320px] max-w-[calc(100vw-24px)] rounded-2xl bg-surface p-5 shadow-xl"
        style={card ? { top: card.top, left: card.left } : { top: '50%', left: '50%', transform: 'translate(-50%,-50%)' }}>
        <p className="text-[12px] font-semibold text-muted">{t('tour.step', { n: i + 1, total: steps.length })}</p>
        <h2 className="mt-1 text-[18px] font-bold text-ink">{title}</h2>
        <p className="mt-1.5 text-[14px] text-muted">{body}</p>
        <div className="mt-4 flex items-center gap-2">
          {!last && <button type="button" onClick={finish} className="h-9 rounded-lg px-2 text-[13px] font-semibold text-muted hover:text-ink">{t('tour.skip')}</button>}
          <span className="flex-1" />
          {i > 0 && <button type="button" onClick={() => setI(i - 1)} className="h-9 rounded-lg border border-line px-3 text-[13px] font-semibold text-ink">{t('tour.back')}</button>}
          <button type="button" autoFocus onClick={() => (last ? finish() : setI(i + 1))} className="h-9 rounded-lg bg-brand px-4 text-[13px] font-semibold text-white">{last ? t('tour.done') : t('tour.next')}</button>
        </div>
      </div>
    </div>
  );
}
