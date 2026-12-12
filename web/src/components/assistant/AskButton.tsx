import { lazy, Suspense, useEffect, useState } from 'react';
import { useLocation } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { MessageCircle, Sparkles } from 'lucide-react';
import { askBlockedOn, type AskStatus, type Session } from '@simuwork/core';
import { api } from '../../lib/api';
import { areaPrefix } from '../../lib/area';
import { useI18n } from '../../lib/i18n';
import type { AskRole } from './AskPanel';

const AskPanel = lazy(() => import('./AskPanel'));

/**
 * J3a: the "Ask" chat bubble at the bottom right of every screen (and Ctrl+J). The panel itself loads only when first opened, so the
 * app's first load stays small. Hidden when the provider switched Ask off, and for learners during assessments.
 */
export function AskButton({ session }: { session: Session }) {
  const { t } = useI18n();
  const { pathname } = useLocation();
  const [open, setOpen] = useState(false);
  const [used, setUsed] = useState(false);
  const status = useQuery({ queryKey: ['ask-status'], staleTime: 5 * 60_000, retry: false,
    queryFn: async () => (await api<{ data: AskStatus }>(`${areaPrefix()}/assistant`)).data });
  const role: AskRole = session.area === 'platform' ? 'hq' : session.permissions.some((p) => p !== 'learning.use' && p !== 'review_pack.view') ? 'staff' : 'learner';
  const blocked = role === 'learner' && askBlockedOn(pathname);
  const s = status.data;
  const show = !!s && s.enabled && s.available && !blocked;

  useEffect(() => {
    if (!show) return;
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'j') { e.preventDefault(); setUsed(true); setOpen((o) => !o); }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [show]);

  if (!show) return null;
  return (
    <>
      {/* A chat bubble at the bottom right, above the learner's tab bar on phones; hidden while the panel is open. */}
      {!open && (
        <button type="button" onClick={() => { setUsed(true); setOpen(true); }} aria-label={t('ask.button')} title={`${t('ask.button')} (Ctrl+J)`}
          className="fixed bottom-5 right-5 z-40 flex h-14 items-center gap-2 rounded-full bg-brand pl-4 pr-5 text-[15px] font-semibold text-white shadow-[0_8px_24px_rgba(13,18,48,0.28)] transition hover:-translate-y-0.5 hover:brightness-110 sw-ask-bubble print:hidden">
          <MessageCircle className="size-6" aria-hidden />
          <span className="hidden sm:inline">{t('ask.button')}</span>
          <Sparkles className="absolute -right-0.5 -top-0.5 size-4 rounded-full bg-accent p-0.5 text-white" aria-hidden />
        </button>
      )}
      {used && <Suspense fallback={null}><AskPanel open={open} onClose={() => setOpen(false)} status={s} role={role} /></Suspense>}
    </>
  );
}
