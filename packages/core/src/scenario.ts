/**
 * Simulator scenarios: the format, the ready-made scenes, and the runtime as a pure reducer.
 *
 * The same reducer drives the 3D view, the 2D step-by-step view (phones without WebGL) and the mobile app, so a
 * learner gets the same result everywhere. Scoring mirrors the server (api/app/Learning/ScenarioContent.php),
 * which re-scores every attempt from its events: the device never decides a score on its own.
 */

import type { ContentLocale, StudioActivity } from './attempts';
import { SCENES, touchableIn } from './scenes';

export type SimMode = 'practice' | 'job';
export type SimEffect = 'none' | 'spark' | 'static' | 'beep' | 'customer' | 'smoke';

export interface SimWrong {
  on: string; effect: SimEffect; message: string;
  /** What the mistake leaves behind in the scene (W1.4): a mark on the board, a smoking battery. Scoring is unchanged. */
  sets?: Record<string, string>;
}

interface StepBase {
  id: string;
  prompt: string;
  hints: string[];
  why: string;
  outcome: string | null;
  lesson: { code: string; block: string | null } | null;
  critical: boolean;
  /** Branching: the causes this step belongs to (empty = every cause). */
  only: string[];
  sets: Record<string, string>;
  wrong: SimWrong[];
  /** Conversation kit (Sprint 6.3): what the customer says before the learner replies (choose steps only). */
  line?: string;
  /** The required moment this reply covers, scored and shown in the debrief. */
  moment?: TalkMoment | null;
}

/** The moments a good customer conversation must have (the order they usually come in). */
export const TALK_MOMENTS = ['greet', 'verify', 'empathise', 'resolve', 'close', 'comply'] as const;
export type TalkMoment = (typeof TALK_MOMENTS)[number];
export type ScenarioStep =
  | (StepBase & { type: 'tap'; target: string })
  | (StepBase & { type: 'choose'; options: string[]; answer: number })
  | (StepBase & { type: 'place'; target: string; slot: string })
  /** Desktop kit (Sprint 6.2): type into a field, a spreadsheet cell or a terminal; any accepted answer is right. */
  | (StepBase & { type: 'type'; target: string; answers: string[] });

export interface ScenarioContent {
  scene: string;
  pass_mark: number;
  job: { minutes: number; customer: string } | null;
  /** Different causes of the same symptom; each run plays one. Learners see only ids, never the labels. */
  variants: { id: string; label?: string; start: Record<string, string> }[];
  steps: ScenarioStep[];
  /** The customer's voice in a conversation (W2.3). */
  voice?: 'female' | 'male';
  /** U6-1: where the job came from in the learners' own material ("Workbook 3 · Activity 2.3"). */
  source?: { file: string; where: string; task: string };
  /** P2a: a coding workbench job (scene kit "code"). Its steps are built by the server. */
  workbench?: Workbench;
  /** P2b-3: a Git simulator job (scene kit "git"). Its one step is built by the server. */
  git?: GitLevel;
  /** P4-1: a security log investigation (scene kit "logs"). Each case is a seed the log engine turns into logs. */
  soc?: SocJob;
  /** P4-2: a business numbers job (scene kit "biz"). Each case is a seed the business engine turns into a case. */
  biz?: BizJob;
  /** U2-4a: a network troubleshooting job (scene kit "cli"). Each case is a fault and the seed of its office. */
  net?: NetJob;
  /** U2-4b: a network building or fixing job (scene kit "build"). Each case is a kind, a level and a seed. */
  netbuild?: NetBuildJob;
  /** U2-4c: a Windows fix-it job (scene kit "win"). Each case is a fault and a seed. */
  win?: WinJob;
  /** U2-4d: a help-desk shift (scene kit "shift"). Each case is a level and a seed. */
  shift?: ShiftJob;
  /** U2-4e: a workshop safety walk and maintenance job (scene kit "safety"). Each case is a level and a seed. */
  safety?: SafetyJob;
  /** P2a-3: a coding job's outcome (the server puts it on every step it builds). */
  outcome?: string | null;
}

/** A check run against the learner's code: `call` is evaluated in the code's scope and compared with `expect`. */
export interface WorkbenchTest { name: string; call: string; expect: unknown }

/**
 * P2a coding workbench job. Learners never receive `solution` (the server removes it); authors use it so the
 * checking engine can prove the job is right before anyone sees it.
 */
export interface Workbench {
  /** P2b-1: Python runs on the device in WebAssembly (Pyodide), like JavaScript in a worker. */
  language: 'javascript' | 'python' | 'cpp';
  mode: 'build' | 'fix' | 'review';
  task: { title: string; detail: string; lines: string };
  ticket: { from: string; role: string; text: string } | null;
  requirements: string[];
  example: string;
  topic: string;
  file: string;
  starter: string;
  solution?: string;
  tests: WorkbenchTest[];
  hidden: WorkbenchTest[];
  hints: string[];
  /** P2a-2: a pull request to review (mode "review"); `starter` holds the branch's code. */
  review?: WorkbenchReview | null;
  /** P2a-2: what the learner's code drives on screen. */
  preview?: WorkbenchPreview | null;
  /** P2a-2: more sets of checks made from new data (fresh practice); expected values come from the solution. */
  fresh?: WorkbenchTest[][];
  /**
   * P2b-2: a notebook job (Python). `starter` and `solution` are then the code cells joined in order (the server
   * builds them), so every check and proof works on the notebook as one program.
   */
  notebook?: { cells: NotebookCell[] } | null;
}

/** P2b-3: a Git job: the request, the repository it starts from, and the goals checked on the end state. */
/** P4-1: a log investigation job. A case (one per variant) names the attack and the seed of its logs. */
export interface SocJob {
  task: { title: string; detail: string };
  ticket: { from: string; role: string; text: string } | null;
  cases: { id: string; attack: 'bruteforce' | 'sqli' | 'portscan' | 'phishing'; seed: number }[];
}

/** U2-4a: a network troubleshooting job at the command prompt. A case (one per variant) is a fault and its seed. */
export interface NetJob {
  ticket: { text: string } | null;
  cases: { id: string; fault: 'cable' | 'apipa' | 'gateway' | 'dns' | 'clash' | 'wifi'; seed: number }[];
}

/** U2-4b: build an office network, or fix one someone else built. A case (one per variant) is made from its seed. */
export interface NetBuildJob {
  ticket: { text: string } | null;
  cases: { id: string; kind: 'build' | 'fix'; level: 1 | 2 | 3 | 4; seed: number; fault: 'uplink' | 'dhcp-off' | 'printer-in-pool' | 'loop' | 'guest-open' | 'wrong-gateway' | null }[];
}

/** U2-4c: fix a user's Windows PC. A case (one per variant) is a fault and the seed of its PC. */
export interface WinJob {
  ticket: { text: string } | null;
  cases: { id: string; fault: 'driver' | 'spooler' | 'disk' | 'startup' | 'malware' | 'service'; seed: number }[];
}

/** U2-4d: a help-desk shift: a queue of tickets, each fixed at its own desk. A case is a level and the seed of its queue. */
export interface ShiftJob {
  ticket: { text: string } | null;
  cases: { id: string; level: 1 | 2 | 3 | 4; seed: number }[];
}

/** U2-4e: walk a repair workshop for hazards, make them safe, do a maintenance job in order. A case is a level and a seed. */
export interface SafetyJob {
  ticket: { text: string } | null;
  cases: { id: string; level: 1 | 2 | 3 | 4; seed: number }[];
}

/** P4-2: a business numbers job. A case (one per variant) is the seed of its township business. */
export interface BizJob {
  task: { title: string; detail: string };
  cases: { id: string; seed: number }[];
}

export interface GitLevel {
  task: { title: string; detail: string };
  ticket: { from: string; role: string; text: string } | null;
  requirements: string[];
  start: GitStart;
  goals: GitGoal[];
  hints: string[];
  /** Authoring only: the reference commands and edits the engine plays in CI. Never sent to learners. */
  solution?: GitStep[];
}
/** How a Git job starts: files on disk, history, branches and the remote. */
export interface GitStart {
  files?: Record<string, string>;
  commits: { id: string; parents: string[]; message: string; author?: string; tree: Record<string, string> }[];
  branches: Record<string, string>;
  head: string;
  remote?: Record<string, string> | null;
  user?: string;
}
/** What must be true at the end; any route that gets there passes. */
export type GitGoal =
  | { kind: 'committed'; path: string; contains?: string; branch?: string }
  | { kind: 'clean' }
  | { kind: 'branch'; name: string }
  | { kind: 'no-branch'; name: string }
  | { kind: 'on'; name: string }
  | { kind: 'merged'; from: string; into: string }
  | { kind: 'pushed'; branch: string }
  | { kind: 'pr'; branch: string; merged?: boolean }
  | { kind: 'no-markers'; branch?: string }
  | { kind: 'remote-has'; branch: string; path: string; contains: string };
export type GitStep = string | { edit: string; content: string };

/** A notebook cell: text that explains, given code (field data, read-only), or code the learner writes or fixes. */
export type NotebookCell =
  | { kind: 'text'; text: string }
  | { kind: 'code'; source: string; edit: boolean; /** Authoring only: never sent to learners. */ solution?: string };


/** A pull request to review: who wants to merge what, the code before, and the questions asked step by step. */
export interface WorkbenchReview {
  title: string; author: string; branch: string; description: string;
  before: string;
  predict: { question: string; call: string; options: string[]; /** Authoring only (P2a-3): the right option. */ answer?: number };
  /** Authoring only (P2a-3): the lines with problems, and the right decision. Learners get these as scored steps. */
  issues?: number[];
  decision?: 'approve' | 'request';
}

/** Receipt: fixed lines and the code's result as the total. Board: the code's result as rows (array) or a big value. */
export interface WorkbenchPreview {
  kind: 'receipt' | 'board';
  title: string;
  call: string;
  lines: { label: string; value: string }[];
}

/** Natural voice clips for a simulator (W2.3), per step: the instruction and the customer's line, where made. */
export type ScenarioAudio = Record<string, { prompt?: string | null; line?: string | null }>;

export interface LearnScenario {
  id: string;
  code: string;
  title: string;
  summary: string | null;
  minutes: number;
  content_version: number;
  locale: string;
  content: ScenarioContent;
  /** Lesson code → lesson id, so the debrief can send the learner to the lesson that covers a mistake. */
  lessons: Record<string, string>;
  results: Record<SimMode, { best: number; tries: number; passed: boolean } | null>;
  /** Voice clips (W2.3); empty until the voices are made. */
  audio?: ScenarioAudio | [];
  /** The provider has AI customer roleplay on (conversation scenes only; needs a connection). */
  roleplay?: boolean;
  /** P2d: new coding practice jobs made by AI and proven by the code runner (build and fix jobs). */
  ai_practice?: boolean;
}

/** P2d-2: a coding mistake met often, with the job where it happened most (practised with AI). */
export interface LearnWeakSpot { tag: string; language: string; count: number; activity_id: string; code: string; title: string }

/** P2d-2: an AI practice job made from a coding job, for HQ (counts only). */
export interface PracticeJobSummary { id: string; title: string; mode: string; targets: string[]; served: number; current: boolean; created_at: string | null; retired_at: string | null }

/** The AI customer's judgement of a typed reply (Sprint 6.3b). */
export interface RoleplayTurn { turn: string; ok: boolean; reply: string; feedback: string | null }

/** What a learner did, in order. `t` is seconds since the start. */
/** `coach` events: value 'help' costs like a hint, 'why' is free. */
/** `type` events: value is `<field>=<what was typed>`. */
/** `turn`: an AI roleplay reply (Sprint 6.3b). The server decides from the stored turn whether it was right. */
export interface SimEvent { step: string; action: 'tap' | 'choose' | 'place' | 'type' | 'hint' | 'coach'; value?: string; t: number; turn?: string }



export interface SimFeedback { kind: 'right' | 'wrong'; message: string; effect: SimEffect }

export interface SimState {
  mode: SimMode;
  /** The cause being played (branching scenarios), or null. */
  variant: string | null;
  /** The steps of this run. */
  steps: ScenarioStep[];
  step: number;
  events: SimEvent[];
  /** How many hints have been shown on each step (practice only). */
  hints: Record<string, number>;
  mistakes: Record<string, number>;
  /** Object id → state, changed by each finished step (`sets`). */
  scene: Record<string, string>;
  /** In a place step, the object picked up and waiting for a slot. */
  holding: string | null;
  feedback: SimFeedback | null;
  critical: boolean;
  done: boolean;
  /** AI roleplay: what the learner typed for a step, and what the AI customer said back. */
  said?: Record<string, { text: string; reply: string }>;
}

export type SimAction =
  | { type: 'tap'; object: string; t: number }
  | { type: 'choose'; index: number; t: number }
  | { type: 'type'; object: string; text: string; t: number }
  | { type: 'hint'; t: number }
  | { type: 'coach'; ask: 'why' | 'help'; t: number }
  /** AI roleplay: the learner typed a reply and the AI judged it (`turn` is the stored turn's id). */
  | { type: 'said'; turn: string; ok: boolean; text: string; reply: string; message: string; t: number }
  | { type: 'dismiss' };

/** The steps of one run: all of them, or those of the chosen cause. */
export function stepsFor(content: ScenarioContent, variant: string | null): ScenarioStep[] {
  return content.steps.filter((st) => !st.only?.length || (variant !== null && st.only.includes(variant)));
}

/** Pick the cause for a run at random (`rand` is injectable for tests). */
/**
 * Each run plays one variant at random. U6-1: a job built from a class task orders its variants from the set-up taught
 * in class to the toughest (with the workplace twist); practice leaves the toughest out, the real job can be any.
 */
export function pickVariant(content: ScenarioContent, rand: () => number = Math.random, mode?: SimMode): string | null {
  const all = content.variants ?? [];
  const v = content.source && mode === 'practice' && all.length >= 3 ? all.slice(0, -1) : all;
  return v.length ? v[Math.floor(rand() * v.length) % v.length]!.id : null;
}

export function startRun(content: ScenarioContent, mode: SimMode, variant: string | null = pickVariant(content, Math.random, mode)): SimState {
  const steps = stepsFor(content, variant);
  const start = content.variants?.find((v) => v.id === variant)?.start ?? {};
  return { mode, variant, steps, step: 0, events: [], hints: {}, mistakes: {}, scene: { ...(SCENES[content.scene] ?? {}), ...start }, holding: null, feedback: null, critical: false, done: steps.length === 0 };
}

/**
 * Typed answers are compared without case or extra spaces. In a formula (starting with "=") spaces do not
 * count at all ("=sum( b2:b5 )" = "=SUM(B2:B5)"); in commands and words they separate ("ls -la" ≠ "ls-la").
 */
/** P2a: the shortest "why it broke" explanation accepted (same as the server). */
export const FREE_TEXT_MIN = 15;

export function normaliseTyped(text: string): string {
  const t = text.trim().toLowerCase().replace(/\s+/g, ' ');
  return (t.startsWith('=') ? t.replace(/ /g, '') : t).slice(0, 200);
}

function isRight(step: ScenarioStep, action: SimEvent['action'], value: string): boolean {
  if (step.type === 'type') {
    if (action !== 'type' || !value.startsWith(`${step.target}=`)) return false;
    const typed = normaliseTyped(value.slice(step.target.length + 1));
    // P2a: "*" accepts the learner's own explanation (any text of FREE_TEXT_MIN characters or more).
    if (step.answers.includes('*')) return typed.length >= FREE_TEXT_MIN;
    return step.answers.some((a) => normaliseTyped(a) === typed);
  }
  if (step.type === 'tap') return action === 'tap' && value === step.target;
  if (step.type === 'choose') return action === 'choose' && value === String(step.answer);
  return action === 'place' && value === `${step.target}>${step.slot}`;
}

/** The consequence of a wrong move: the step's own message for that object or option, else its catch-all. */
export function wrongFor(step: ScenarioStep, on: string): SimWrong | null {
  return step.wrong.find((w) => w.on === on) ?? step.wrong.find((w) => w.on === '*') ?? null;
}

/** One learner action → the next state. Pure, so it can be replayed, tested and run offline. */
export function simReducer(s: SimState, a: SimAction): SimState {
  if (a.type === 'dismiss') return { ...s, feedback: null };
  const step = s.steps[s.step];
  if (s.done || !step) return s;

  if (a.type === 'coach') {
    if (s.mode === 'job') return s;
    return { ...s, events: [...s.events, { step: step.id, action: 'coach', value: a.ask, t: a.t }] };
  }
  if (a.type === 'hint') {
    if (s.mode === 'job' || (s.hints[step.id] ?? 0) >= step.hints.length) return s;
    return { ...s, hints: { ...s.hints, [step.id]: (s.hints[step.id] ?? 0) + 1 }, events: [...s.events, { step: step.id, action: 'hint', t: a.t }] };
  }

  if (a.type === 'said') {
    if (step.type !== 'choose') return s;
    const event: SimEvent = { step: step.id, action: 'choose', value: a.ok ? String(step.answer) : 'x', t: a.t, turn: a.turn };
    const said = { ...s.said, [step.id]: { text: a.text, reply: a.reply } };
    if (a.ok) {
      const next = s.step + 1;
      return { ...s, step: next, events: [...s.events, event], said, scene: { ...s.scene, ...step.sets }, feedback: { kind: 'right', message: '', effect: 'none' }, done: next >= s.steps.length };
    }
    return {
      ...s, events: [...s.events, event], said, mistakes: { ...s.mistakes, [step.id]: (s.mistakes[step.id] ?? 0) + 1 },
      critical: s.critical || step.critical, feedback: { kind: 'wrong', message: a.message, effect: 'customer' },
    };
  }

  let action: SimEvent['action'];
  let value: string;
  let on: string;
  if (a.type === 'choose') {
    action = 'choose'; value = String(a.index); on = `option:${a.index}`;
  } else if (a.type === 'type') {
    action = 'type'; value = `${a.object}=${a.text.slice(0, 200)}`; on = a.object;
  } else if (step.type === 'place' && a.object === step.target && s.holding === null) {
    return { ...s, holding: a.object, feedback: null }; // picked up; now tap where it goes
  } else if (s.holding !== null) {
    action = 'place'; value = `${s.holding}>${a.object}`; on = a.object;
  } else {
    action = 'tap'; value = a.object; on = a.object;
  }

  const event: SimEvent = { step: step.id, action, value, t: a.t };
  if (isRight(step, action, value)) {
    const next = s.step + 1;
    return {
      ...s, step: next, events: [...s.events, event], scene: { ...s.scene, ...step.sets }, holding: null,
      feedback: { kind: 'right', message: '', effect: 'none' }, done: next >= s.steps.length,
    };
  }
  const w = wrongFor(step, on);
  return {
    ...s, events: [...s.events, event], mistakes: { ...s.mistakes, [step.id]: (s.mistakes[step.id] ?? 0) + 1 }, holding: null,
    scene: w?.sets ? { ...s.scene, ...w.sets } : s.scene,
    critical: s.critical || step.critical, feedback: { kind: 'wrong', message: w?.message ?? '', effect: w?.effect ?? 'none' },
  };
}

export interface SimScore {
  completed: boolean;
  score: number;
  passed: boolean;
  critical: boolean;
  steps: Record<string, { mistakes: number; hints: number; done: boolean }>;
}

/**
 * CW1: the order to show a step's (or a lesson check's) options in, so the right answer is not always in the same
 * place. Stable for one seed (it doesn't jump around while the learner reads), different between runs.
 */
export function shuffledOrder(n: number, seed: string): number[] {
  let h = 0x811c9dc5;
  for (let i = 0; i < seed.length; i++) { h ^= seed.charCodeAt(i); h = Math.imul(h, 0x01000193); }
  const next = () => { h ^= h << 13; h ^= h >>> 17; h ^= h << 5; return (h >>> 0) / 4294967296; };
  const out = Array.from({ length: n }, (_, i) => i);
  for (let i = n - 1; i > 0; i--) { const j = Math.floor(next() * (i + 1)); [out[i], out[j]] = [out[j]!, out[i]!]; }
  return out;
}

/** Same rules as the server: 1 per step, less 0.25 per mistake and 0.15 per hint; safety mistakes fail real-job mode. */
export function scoreRun(content: ScenarioContent, events: SimEvent[], mode: SimMode, variant: string | null = null): SimScore {
  const ids = (content.variants ?? []).map((v) => v.id);
  const list = ids.length === 0 ? stepsFor(content, null) : variant !== null && ids.includes(variant) ? stepsFor(content, variant) : [];
  const steps: SimScore['steps'] = Object.fromEntries(list.map((st) => [st.id, { mistakes: 0, hints: 0, done: false }]));
  let i = 0;
  let critical = false;
  for (const e of events) {
    const st = list[i];
    const p = st && steps[st.id];
    if (!st || !p || e.step !== st.id) continue;
    if (e.action === 'coach') { if (e.value === 'help') p.hints++; continue; }
    if (e.action === 'hint') { p.hints++; continue; }
    if (isRight(st, e.action, e.value ?? '')) { p.done = true; i++; } else { p.mistakes++; critical ||= st.critical; }
  }
  const completed = list.length > 0 && i === list.length;
  const points = Object.values(steps).reduce((sum, p) => sum + (p.done ? Math.max(0, 1 - 0.25 * p.mistakes - 0.15 * p.hints) : 0), 0);
  const score = list.length ? Math.round((100 * points) / list.length) : 0;
  return { completed, score, passed: completed && score >= content.pass_mark && !(mode === 'job' && critical), critical, steps };
}

/** The objects a step can involve, for the 2D view: everything in the scene a learner can touch. */
export function touchable(content: ScenarioContent): string[] {
  return touchableIn(content.scene);
}

/** Scenario translations, per language: the customer brief and each step's words (wrong-move messages in order). */
export type ScenarioI18n = Partial<Record<'zu' | 'xh' | 'af', {
  job?: { customer?: string };
  steps?: Record<string, { prompt?: string; why?: string; hints?: string[]; options?: string[]; wrong?: string[]; line?: string }>;
}>>;

/** HQ Scenario Studio: a scenario's draft with everything the editor needs. */
export interface StudioScenarioDetail extends StudioActivity {
  steps: number;
  /** SC-1: simulators run as MCS built them; changing one needs HQ to unlock editing. */
  locked?: boolean;
  draft: { scenario: ScenarioContent; i18n: ScenarioI18n; review: Partial<Record<ContentLocale, { by?: string; at?: string; ai?: boolean }>>; /** P2a-3: a coding job's checked stamp. */ checked?: string | null; /** SC-3: every step played through for this draft. */ played?: string | null };
  problems: string[];
  outcome_details: { code: string; statement: string }[];
  lessons: { code: string; title: string }[];
  /** Ready-made scenes and their objects. */
  scenes: Record<string, string[]>;
  ai_ready: boolean;
  /** W11: the description an AI-made simulator came from, and the feedback applied since (newest last). */
  prompt?: string | null;
  feedback?: { text: string; by: string; at: string }[];
}

/** A scenario in one language, for the studio preview (missing translations stay in English). */
export function localiseScenario(content: ScenarioContent, i18n: ScenarioI18n, locale: ContentLocale): ScenarioContent {
  if (locale === 'en') return content;
  const tr = i18n[locale] ?? {};
  return {
    ...content,
    job: content.job ? { ...content.job, customer: tr.job?.customer || content.job.customer } : null,
    steps: content.steps.map((st) => {
      const x = tr.steps?.[st.id] ?? {};
      const same = (a: string[] | undefined, b: string[]) => (a && a.length === b.length ? a : b);
      return {
        ...st, prompt: x.prompt || st.prompt, why: x.why || st.why, hints: same(x.hints, st.hints),
        wrong: st.wrong.map((w, i) => ({ ...w, message: x.wrong?.[i] || w.message })),
        ...(st.type === 'choose' ? { options: same(x.options, st.options) } : {}),
        ...(st.line ? { line: x.line || st.line } : {}),
      } as ScenarioStep;
    }),
  };
}

/**
 * The customer's mood in a conversation, from -2 (angry) to 2 (happy). It starts neutral, a right reply lifts it
 * and a wrong one drops it. It is only shown to the learner; the score comes from the steps, as everywhere else.
 */
export function moodOf(state: SimState): number {
  let mood = 0;
  for (const e of state.events) {
    if (e.action !== 'choose') continue;
    const st = state.steps.find((x) => x.id === e.step);
    if (st?.type !== 'choose') continue;
    mood = Math.max(-2, Math.min(2, mood + (e.value === String(st.answer) ? 1 : -1)));
  }
  return mood;
}

/** Each required moment in this run, and whether the learner got it right first time. */
export function momentsOf(state: SimState): { moment: TalkMoment; step: string; ok: boolean }[] {
  return state.steps.flatMap((st, i) => (st.moment ? [{ moment: st.moment, step: st.id, ok: i < state.step && !(state.mistakes[st.id] ?? 0) }] : []));
}

/** What has been said so far: the customer's line and the reply the learner gave, for every finished step. */
export function transcriptOf(state: SimState): { step: string; customer: string | null; reply: string; answer: string | null }[] {
  return state.steps.slice(0, state.step).flatMap((st) => {
    if (st.type !== 'choose') return [];
    const own = state.said?.[st.id];
    // A typed reply that was judged right shows the learner's own words and the AI customer's answer.
    const typedRight = own && state.events.some((e) => e.step === st.id && e.turn && e.value === String(st.answer));
    return [{ step: st.id, customer: st.line || null, reply: typedRight ? own.text : st.options[st.answer] ?? '', answer: typedRight ? own.reply : null }];
  });
}
