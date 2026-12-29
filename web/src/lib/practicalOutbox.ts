import { api, ApiError } from './api';
import { dataUrlToBlob } from './photo';

/**
 * PE-1a: practical work recorded with no signal at the centre. Photos and records wait on this phone, each with
 * its own id, so sending again never records anything twice. Photos go first; records name them by that id.
 */
export type Waiting =
  | { kind: 'photo'; session: string; client_id: string; image: string; taken_at: string; place: Record<string, unknown> }
  | { kind: 'record'; session: string; client_id: string; body: Record<string, unknown> };

const KEY = 'sw.practical.outbox';

export function waiting(session?: string): Waiting[] {
  try {
    const all = JSON.parse(localStorage.getItem(KEY) ?? '[]') as Waiting[];
    return session ? all.filter((w) => w.session === session) : all;
  } catch { return []; }
}

function keep(list: Waiting[]) {
  try { localStorage.setItem(KEY, JSON.stringify(list)); } catch { /* storage full: the facilitator sees it in the count */ }
}

/**
 * Varad, 28 Dec 2026: what the facilitator counts is learners' records waiting, not files (a record and its photo
 * were counted as 2).
 */
export function waitingCount(session?: string): number {
  return waiting(session).reduce((n, w) => n + (w.kind === 'record' ? Math.max(1, Array.isArray(w.body.enrolment_ids) ? w.body.enrolment_ids.length : 1) : 0), 0);
}

export function queue(w: Waiting) {
  keep([...waiting().filter((x) => x.client_id !== w.client_id), w]);
}

/**
 * Keep it on the phone and try again later: no signal, a timeout, too many requests, or the server busy or being
 * updated (5xx). Only a real refusal (4xx, e.g. the class window closed) drops it.
 */
export const noSignal = (e: unknown) => (!(e instanceof ApiError) && !(e instanceof DOMException)) || (e instanceof ApiError && (e.status === 0 || e.status === 408 || e.status === 429 || e.status >= 500)); // a damaged photo (DOMException) is not a signal problem: it must not block the rest

async function send(w: Waiting) {
  if (w.kind === 'record') return api(`/attendance-sessions/${w.session}/practical/records`, { method: 'POST', body: w.body });
  const form = new FormData();
  form.append('photo', await dataUrlToBlob(w.image), 'work.jpg');
  form.append('taken_at', w.taken_at);
  form.append('client_id', w.client_id);
  form.append('queued', '1'); // judged against the class time, not the upload time
  for (const [k, v] of Object.entries(w.place)) if (v !== undefined) form.append(k, String(v));
  return api(`/attendance-sessions/${w.session}/practical/photos`, { method: 'POST', body: form });
}

let running: Promise<{ sent: number; refused: number }> | null = null;

/** Send what waits, photos before records. Refused ones (e.g. the class window closed) are dropped and counted. */
export function flushPractical(): Promise<{ sent: number; refused: number }> {
  running ??= (async () => {
    let sent = 0;
    let refused = 0;
    if (typeof navigator !== 'undefined' && navigator.onLine === false) return { sent, refused };
    const list = [...waiting()].sort((a, b) => (a.kind === b.kind ? 0 : a.kind === 'photo' ? -1 : 1));
    for (const w of list) {
      try { await send(w); sent++; } catch (e) {
        if (noSignal(e)) break;
        refused++;
      }
      keep(waiting().filter((x) => x.client_id !== w.client_id));
    }
    return { sent, refused };
  })().finally(() => { running = null; });
  return running;
}

if (typeof window !== 'undefined') window.addEventListener('online', () => void flushPractical());
