import { useCallback, useState, type ReactNode } from 'react';
import { ChevronDown } from 'lucide-react';
import { Card, cx } from '../ui';

const KEY = 'sw.class.sections';
const read = (): Record<string, boolean> => { try { return JSON.parse(localStorage.getItem(KEY) ?? '{}') as Record<string, boolean>; } catch { return {}; } };

/** 5c-4: which class-page sections are open, remembered on this device; "open(id)" also scrolls to it. */
export function useSections() {
  const [state, setState] = useState<Record<string, boolean>>(read);
  const set = useCallback((id: string, v: boolean) => setState((s) => {
    const next = { ...s, [id]: v };
    try { localStorage.setItem(KEY, JSON.stringify(next)); } catch { /* private mode */ }
    return next;
  }), []);
  return {
    isOpen: (id: string, byDefault: boolean) => state[id] ?? byDefault,
    toggle: (id: string, byDefault: boolean) => set(id, !(state[id] ?? byDefault)),
    open: (id: string) => { set(id, true); window.setTimeout(() => typeof document !== 'undefined' && document.getElementById(`sec-${id}`)?.scrollIntoView?.({ behavior: 'smooth', block: 'start' }), 50); },
  };
}

export type SectionTone = 'danger' | 'warning' | null;

/**
 * 5c-4 (Srini, 20 Dec 2026): a class-page section that opens and closes. A risk shows on the header itself (a red or
 * amber dot and count), so nothing is missed while closed. The body stays mounted while closed so its numbers stay
 * fresh; a section whose content has nothing to show hides itself.
 */
export function Section({ id, title, summary, tone = null, alert, open, onToggle, children, className }: {
  id: string; title: string; summary?: ReactNode; tone?: SectionTone; alert?: string | null; open: boolean; onToggle: () => void; children: ReactNode; className?: string;
}) {
  return (
    <Card id={`sec-${id}`} className={cx('scroll-mt-20 overflow-hidden p-0 [&:has(>.sw-body:empty)]:hidden', tone === 'danger' && 'border-[#F3B4B4]', tone === 'warning' && 'border-[#F5C26B]', className)}>
      <button type="button" aria-expanded={open} aria-controls={`body-${id}`} onClick={onToggle}
        className="flex w-full items-center gap-3 px-5 py-4 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand">
        {tone && <span aria-hidden className={cx('size-2.5 shrink-0 rounded-full', tone === 'danger' ? 'bg-[#D92D20]' : 'bg-[#F59E0B]')} />}
        <span className="min-w-0 flex-1">
          <span className={cx('block text-[15px] font-bold', tone === 'danger' ? 'text-[#B42318]' : 'text-ink')}>{title}</span>
          {summary && <span className="block truncate text-[13px] text-muted">{summary}</span>}
        </span>
        {alert && <span className={cx('shrink-0 rounded-full px-2.5 py-0.5 text-[12px] font-bold', tone === 'danger' ? 'bg-[#FDECEC] text-[#B42318]' : 'bg-[#FFF4E5] text-[#8A5A00]')}>{alert}</span>}
        <ChevronDown aria-hidden className={cx('size-5 shrink-0 text-muted transition-transform', open && 'rotate-180')} />
      </button>
      <div id={`body-${id}`} className="sw-body border-t border-line" hidden={!open}>{children}</div>
    </Card>
  );
}
