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

export function queue(w: Waiting) {
  keep([...waiting().filter((x) => x.client_id !== w.client_id), w]);
}

export const noSignal = (e: unknown) => !(e instanceof ApiError) || e.status === 0;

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
