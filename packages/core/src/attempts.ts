import type { ExplainerIcon } from './explainer';
/**
 * Saves every attempt on the device first, then syncs to POST /learn/attempts/sync when there is a connection.
 * Nothing is lost if the signal drops or the battery dies; sending twice is harmless because the server matches
 * attempts on client_id and never changes a finished one. Shared by the web app and the mobile app; each passes
 * its own storage (localStorage / AsyncStorage) and request function.
 */
export type AttemptMode = 'lesson' | 'practice' | 'job';

export interface QueuedAttempt {
  client_id: string;
  enrolment_id: string;
  activity_id: string;
  mode: AttemptMode;
  content_version: number;
  started_at: string;
  finished_at: string | null;
  completed: boolean;
  score: number | null;
  duration_seconds: number;
  result: Record<string, unknown>;
  device?: string;
}

export interface SyncResponse {
  accepted: string[];
  rejected: { client_id: string; reason: string }[];
  progress: Record<string, number>;
}

export interface AttemptStore {
  get(key: string): Promise<string | null>;
  set(key: string, value: string): Promise<void>;
}

const KEY = 'sw.attempts';
const BATCH = 50;

export function newClientId(): string {
  const c = (globalThis as { crypto?: { randomUUID?: () => string } }).crypto;
  if (c?.randomUUID) return c.randomUUID();
  // Fallback (old Android WebViews): RFC 4122 v4 from Math.random.
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => {
    const r = (Math.random() * 16) | 0;
    return (ch === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

export class AttemptQueue {
  private chain: Promise<unknown> = Promise.resolve();
  private readonly store: AttemptStore;
  private readonly send: (attempts: QueuedAttempt[]) => Promise<SyncResponse>;
  private readonly now: () => Date;

  constructor(store: AttemptStore, send: (attempts: QueuedAttempt[]) => Promise<SyncResponse>, now: () => Date = () => new Date()) {
    this.store = store;
    this.send = send;
    this.now = now;
  }

  /** Start an attempt; returns its client_id. Saved straight away. */
  start(a: { enrolment_id: string; activity_id: string; mode: AttemptMode; content_version: number; device?: string }): Promise<string> {
    const attempt: QueuedAttempt = { ...a, client_id: newClientId(), started_at: this.now().toISOString(), finished_at: null, completed: false, score: null, duration_seconds: 0, result: {} };
    return this.locked(async () => {
      await this.write([...(await this.read()), attempt]);
      return attempt.client_id;
    });
  }

  /** Save progress inside an attempt (each answer or step), so a crash loses nothing. */
  update(clientId: string, change: Partial<Pick<QueuedAttempt, 'result' | 'duration_seconds' | 'score'>>): Promise<void> {
    return this.locked(async () => {
      await this.write((await this.read()).map((q) => (q.client_id === clientId && q.finished_at === null ? { ...q, ...change } : q)));
    });
  }

  finish(clientId: string, outcome: { completed: boolean; score?: number | null; duration_seconds: number; result?: Record<string, unknown> }): Promise<void> {
    return this.locked(async () => {
      const at = this.now().toISOString();
      await this.write((await this.read()).map((q) => (q.client_id === clientId && q.finished_at === null
        ? { ...q, finished_at: at, completed: outcome.completed, score: outcome.score ?? q.score, duration_seconds: outcome.duration_seconds, result: outcome.result ?? q.result }
        : q)));
    });
  }

  pending(): Promise<QueuedAttempt[]> {
    return this.read();
  }

  /**
   * Send what is waiting, in batches. Finished attempts the server accepted (or rejected for good) leave the
   * queue; unfinished ones stay so later changes are sent too. Throws only on network failure; try again later.
   */
  flush(): Promise<{ sent: number; rejected: SyncResponse['rejected']; progress: Record<string, number> }> {
    return this.locked(async () => {
      const queue = await this.read();
      let sent = 0;
      const rejected: SyncResponse['rejected'] = [];
      const progress: Record<string, number> = {};
      const done = new Set<string>();
      for (let i = 0; i < queue.length; i += BATCH) {
        const batch = queue.slice(i, i + BATCH);
        const res = await this.send(batch);
        sent += res.accepted.length;
        rejected.push(...res.rejected);
        Object.assign(progress, res.progress);
        const finished = new Set(batch.filter((q) => q.finished_at !== null).map((q) => q.client_id));
        for (const id of res.accepted) if (finished.has(id)) done.add(id);
        for (const r of res.rejected) done.add(r.client_id); // the server will never accept it; do not retry forever
      }
      await this.write((await this.read()).filter((q) => !done.has(q.client_id)));
      return { sent, rejected, progress };
    });
  }

  private async read(): Promise<QueuedAttempt[]> {
    try {
      const raw = await this.store.get(KEY);
      return raw ? (JSON.parse(raw) as QueuedAttempt[]) : [];
    } catch {
      return [];
    }
  }

  private write(list: QueuedAttempt[]): Promise<void> {
    return this.store.set(KEY, JSON.stringify(list));
  }

  /** One change at a time, so two quick taps never overwrite each other. */
  private locked<T>(fn: () => Promise<T>): Promise<T> {
    const run = this.chain.then(fn, fn);
    this.chain = run.catch(() => undefined);
    return run;
  }
}

/** Learner home and activity list (GET /learn/enrolments/{id}/activities). */
export interface LearnActivity {
  id: string;
  kind: 'lesson' | 'scenario';
  code: string;
  title: string;
  summary: string | null;
  minutes: number;
  required: boolean;
  content_version: number;
  outcomes: string[];
  status: 'new' | 'started' | 'done';
  best_score: number | null;
  attempts: number;
  /** Scenarios (W9): the skill family ('' = the programme's), the difficulty, and the best result in each scored mode. */
  family?: string;
  difficulty?: Difficulty;
  practice?: { best: number; passed: boolean; passed_at?: string | null; tries?: number } | null;
  job?: { best: number; passed: boolean; passed_at?: string | null; tries?: number } | null;
}

/** U2-1: four levels, L1 (easy) to L4 (expert). */
export type Difficulty = 'easy' | 'medium' | 'tough' | 'expert';
export const DIFFICULTIES: Difficulty[] = ['easy', 'medium', 'tough', 'expert'];
export const LEVEL: Record<Difficulty, 1 | 2 | 3 | 4> = { easy: 1, medium: 2, tough: 3, expert: 4 };
export const levelOf = (a: LearnActivity): 1 | 2 | 3 | 4 => LEVEL[a.difficulty ?? 'easy'];

/** U2-1: a new, harder real job opens this many days after the learner passes one in the same skill. */
export const CHALLENGE_DAYS = 3;

/**
 * U2-1 (Srini, 15 Dec 2026): within one skill family, which scenario each mode opens. Never a repeat while unseen
 * ones are left, and climbing the levels. The real job (the one that counts) is chosen first: the easiest scenario
 * not yet tried as a job, at most one level above the learner's best passed job. Practice is another scenario not
 * yet practised, no harder than the job where possible; guided shows a third. Ties are broken per learner (the same
 * on every device, different between learners), so a class doesn't all meet the same case.
 */
export function familyPicks(seed: string, members: LearnActivity[], watched: ReadonlySet<string> = new Set()): { guided: LearnActivity; practice: LearnActivity; job: LearnActivity } {
  const order = [...members].sort((a, b) => levelOf(a) - levelOf(b) || hash(`${seed}|${a.id}`) - hash(`${seed}|${b.id}`));
  const first = order[0]!;
  const reach = Math.max(0, ...order.filter((m) => m.job?.passed).map(levelOf)) + 1;
  const job = order.find((m) => m.job == null && levelOf(m) <= reach) ?? order.find((m) => m.job == null) ?? order.find((m) => !m.job?.passed) ?? first;
  const rest = order.length > 1 ? order.filter((m) => m.id !== job.id) : order;
  const practice = rest.find((m) => m.practice == null && levelOf(m) <= levelOf(job)) ?? rest.find((m) => m.practice == null)
    ?? [...rest].sort((a, b) => (a.practice?.best ?? 0) - (b.practice?.best ?? 0))[0] ?? first;
  const others = rest.length > 1 ? rest.filter((m) => m.id !== practice.id) : rest;
  const seen = (m: LearnActivity) => watched.has(m.id) || m.practice != null || m.job != null;
  const guided = others.find((m) => !seen(m)) ?? others.find((m) => !watched.has(m.id)) ?? others[0] ?? first;
  return { guided, practice, job };
}

/**
 * W9: the learner's path through a programme's simulators (U2-1: picks from familyPicks). Real jobs in a family
 * open once the learner has passed a practice run of any scenario in it.
 */
export function simulatorPath(seed: string, list: LearnActivity[], watched: ReadonlySet<string> = new Set()): { guided: Set<string>; practice: Set<string>; job: Set<string>; open: Set<string> } {
  const out = { guided: new Set<string>(), practice: new Set<string>(), job: new Set<string>(), open: new Set<string>() };
  for (const [key, members] of families(list)) {
    const p = familyPicks(`${seed}|${key}`, members, watched);
    out.guided.add(p.guided.id);
    out.practice.add(p.practice.id);
    out.job.add(p.job.id);
    if (members.some((m) => m.practice?.passed)) for (const m of members) out.open.add(m.id);
  }
  return out;
}

function families(list: LearnActivity[]): Map<string, LearnActivity[]> {
  const out = new Map<string, LearnActivity[]>();
  for (const a of list) {
    if (a.kind !== 'scenario') continue;
    const key = a.family ?? '';
    out.set(key, [...(out.get(key) ?? []), a]);
  }
  return out;
}

export interface Challenge {
  /** The real job to try next: unseen, one level up from the best passed (or the same level when none is higher). */
  activity: LearnActivity;
  family: string;
  level: 1 | 2 | 3 | 4;
  /** When it opens: CHALLENGE_DAYS after the last real job passed in this skill. */
  opens_at: string;
  open: boolean;
}

/**
 * U2-1: after a learner passes a real job, a new, slightly harder one in the same skill opens three days later
 * ("New challenge unlocked"). One per skill family; none once every scenario in it has been tried as a job.
 */
export function challenges(list: LearnActivity[], now: Date = new Date()): Challenge[] {
  const out: Challenge[] = [];
  for (const [family, members] of families(list)) {
    const passed = members.filter((m) => m.job?.passed && m.job.passed_at);
    if (passed.length === 0) continue;
    const best = Math.max(...passed.map(levelOf));
    const fresh = members.filter((m) => m.job == null).sort((a, b) => levelOf(a) - levelOf(b));
    const next = fresh.find((m) => levelOf(m) > best) ?? fresh.find((m) => levelOf(m) === best) ?? fresh[0];
    if (!next) continue;
    const last = Math.max(...passed.map((m) => Date.parse(m.job!.passed_at!)));
    const opens = new Date(last + CHALLENGE_DAYS * 86_400_000);
    out.push({ activity: next, family, level: levelOf(next), opens_at: opens.toISOString(), open: opens.getTime() <= now.getTime() });
  }
  return out.sort((a, b) => Date.parse(a.opens_at) - Date.parse(b.opens_at));
}

/** A small stable string hash (FNV-1a), for the rotation. */
function hash(s: string): number {
  let h = 0x811c9dc5;
  for (let i = 0; i < s.length; i++) { h ^= s.charCodeAt(i); h = Math.imul(h, 0x01000193); }
  return h >>> 0;
}

/** Lesson content (Course Studio, 4.2). Same block shapes as the API's LessonContent. */
export type LessonBlock =
  | { id: string; type: 'text'; body: string }
  | { id: string; type: 'keypoints'; items: string[]; /** SL-3: an example per point (the sentence to say, the thing to do). */ examples?: string[] }
  | { id: string; type: 'image'; asset_id: string; alt: string }
  | { id: string; type: 'narration'; script: string; audio_asset_id: string | null }
  | { id: string; type: 'video'; asset_id: string; low_asset_id: string | null; text: string }
  | { id: string; type: 'check'; prompt: string; options: string[]; answer: number; explain: string; outcome: string | null; /** Shown after a wrong first answer ("Fix it"). */ hint?: string; /** P3-1: a question-bank question, practised in tests (not shown in the lesson). */ bank?: boolean; /** U6-3: the page of the learner's material it tests. */ source?: { file: string; where: string } }
  | { id: string; type: 'try'; activity_code: string }
  /** W4: an animated explainer, up to 6 scenes drawn on the phone. */
  | { id: string; type: 'explainer'; icons: ExplainerIcon[]; captions: string[]; highlights: string[] }
  /** W4: the presenter's intro; a real avatar video when HQ made one, otherwise the animated narrator. */
  | { id: string; type: 'avatar'; script: string; presenter: 'thandi' | 'sipho'; video_asset_id: string | null; low_asset_id: string | null; /** A4: the academy's own trainer presents this video. */ presenter_name?: string }
  /** W4: flashcards for spaced review. */
  | { id: string; type: 'cards'; fronts: string[]; backs: string[] }
  /** P3-1: common mistakes, each with the right way and why. */
  | { id: string; type: 'mistakes'; wrongs: string[]; rights: string[]; whys: string[] }
  /** V-1: a full classroom video: scenes (presenter on camera, or a slide with the presenter's voice), made by HeyGen. */
  | { id: string; type: 'classroom'; presenter: 'thandi' | 'sipho'; scenes: ClassroomScene[]; video_asset_id: string | null; seconds?: number | null; /** V-2 */ low_asset_id?: string | null; captions_asset_id?: string | null };

export interface ClassroomScene {
  kind: 'presenter' | 'slide';
  layout: 'title' | 'bullets' | 'steps' | 'mistakes' | 'check';
  title: string;
  points: string[];
  details: string[];
  say: string;
  answer?: number;
  /** V-3: words to find the slide's picture. */
  picture?: string;
}

/** V-1: what "Make video" shows before HQ confirms. */
export interface ClassroomEstimate {
  seconds: number; presenter_seconds: number; slide_seconds: number; cost: number;
  configured: boolean; balance: { amount: number; currency: string } | null; enough: boolean; message: string | null;
  /** V-1d: the presenter look's type and engine the price is based on, and how many real videos corrected it. */
  engine?: string; look?: string; calibrated?: number;
}

/**
 * V-1b: once a lesson has its classroom video, the short presenter intro is not shown too: the classroom video has its
 * own opening, and two greetings in a row confuse learners.
 */
export function withoutSpareIntro(blocks: LessonBlock[]): LessonBlock[] {
  return blocks.some((b) => b.type === 'classroom' && !!b.video_asset_id) ? blocks.filter((b) => b.type !== 'avatar') : blocks;
}

export type LessonBlockType = LessonBlock['type'];
export type ContentLocale = 'en' | 'zu' | 'xh' | 'af';
export type LessonI18n = Partial<Record<'zu' | 'xh' | 'af', Record<string, Record<string, string | string[]>>>>;

export interface ContentAssetItem { id: string; kind: 'image' | 'audio' | 'video'; url: string; bytes: number; name: string | null; mime: string }

export interface StudioActivity {
  id: string;
  kind: 'lesson' | 'scenario';
  code: string;
  title: string;
  summary: string | null;
  minutes: number;
  weight: number;
  required: boolean;
  status: 'draft' | 'published' | 'retired';
  content_version: number;
  has_draft: boolean;
  /** Live before an expert's review (pilot go-live). */
  awaiting_review?: boolean;
  /** A lesson with a presenter video made. */
  has_video?: boolean;
  blocks: number;
  outcomes: string[];
  review: Partial<Record<ContentLocale, 'ai' | 'reviewed'>>;
  published_at: string | null;
  /** Scenarios (W9): skill family and difficulty as HQ set them (null = not set), and the difficulty in use. */
  family?: string | null;
  difficulty?: Difficulty | null;
  level?: Difficulty | null;
}

export interface StudioActivityDetail extends StudioActivity {
  draft: { blocks: LessonBlock[]; i18n: LessonI18n; review: Partial<Record<ContentLocale, { by?: string; at?: string; ai?: boolean }>> };
  problems: string[];
  outcome_details: { code: string; statement: string }[];
  scenarios: { code: string; title: string }[];
  assets: Record<string, ContentAssetItem>;
  ai_ready: boolean;
  /** Presenter videos per avatar block: being made (since), ready, or failed with the service's reason. */
  videos?: Record<string, { status: 'making' | 'ready' | 'failed'; at: string; error?: string; cost?: number | null }>;
}

/** Apply a language's translation to blocks (fields missing in the translation stay in English). */
export function localiseBlocks(blocks: LessonBlock[], i18n: LessonI18n, locale: ContentLocale): LessonBlock[] {
  if (locale === 'en') return blocks;
  const tr = i18n[locale] ?? {};
  return blocks.map((b) => ({ ...b, ...(tr[b.id] ?? {}) }) as LessonBlock);
}

/** A published lesson for the learner (GET /learn/enrolments/{e}/lessons/{a}). */
export interface LearnLesson {
  id: string;
  code: string;
  title: string;
  minutes: number;
  content_version: number;
  /** The language actually served: a translation that is not reviewed yet comes in English. */
  locale: ContentLocale;
  blocks: LessonBlock[];
  assets: Record<string, ContentAssetItem>;
  scenarios: Record<string, { id: string; code: string; title: string }>;
  /** Natural voices (W2.4): per block, its clips in reading order. A block without clips is read by the device voice. */
  audio?: Record<string, string[]>;
}

/** Score of a lesson from its quick checks: first answer counts (no fishing for the right one). */
export function lessonScore(blocks: LessonBlock[], answers: Record<string, boolean>): { checks: number; answered: number; right: number; score: number | null } {
  const checks = blocks.filter((b) => b.type === 'check');
  const answered = checks.filter((b) => b.id in answers).length;
  const right = checks.filter((b) => answers[b.id] === true).length;
  return { checks: checks.length, answered, right, score: checks.length ? Math.round((right * 100) / checks.length) : null };
}
