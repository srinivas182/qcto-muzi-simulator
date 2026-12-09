/**
 * W9: which simulators this learner has watched guided, on this device. Guided runs are not scored or sent to the
 * academy (they are "show me how"), so the tick lives on the phone only.
 */
const key = (eid: string) => `sw.guided.${eid}`;

export const guided = {
  watched(eid: string): string[] {
    try { const v: unknown = JSON.parse(localStorage.getItem(key(eid)) ?? '[]'); return Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string') : []; } catch { return []; }
  },
  mark(eid: string, id: string): void {
    try { const all = new Set(guided.watched(eid)); all.add(id); localStorage.setItem(key(eid), JSON.stringify([...all].slice(-500))); } catch { /* private mode: this visit only */ }
  },
};
