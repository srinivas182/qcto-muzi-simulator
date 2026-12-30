import { familyPicks, levelOf, type LearnActivity } from './attempts';

/** J1, the learning path: one unit (a curriculum module, e.g. one unit standard) in the fixed rhythm. */
export interface PathUnit {
  type: 'unit';
  /** The module number; 0 is "More practice" (activities not linked to a unit's outcome). */
  number: number;
  title: string | null;
  credits: number | null;
  outcomes: number;
  lessons: LearnActivity[];
  simulators: LearnActivity[];
  /** The unlimited practice test, when the unit's lessons have enough questions. */
  check: { questions: number; best: number | null; done: boolean } | null;
  minutes: number;
  done: boolean;
  started: boolean;
  percent: number;
}

/** A recap checkpoint after every few units: the learner's own mistakes first. */
export interface PathRecap {
  type: 'recap';
  number: number;
  covers: number[];
  questions: number;
  best: number | null;
  done: boolean;
}

/** P3-3: the mock summative at the end of the path: questions from every unit, timed, practice only. */
export interface PathMock {
  type: 'mock';
  number: number;
  questions: number;
  minutes: number;
  best: number | null;
  done: boolean;
}

export type PathStop = PathUnit | PathRecap | PathMock;

export type PathNext =
  | { kind: 'lesson' | 'scenario'; id: string; title: string; minutes: number; unit: number; started: boolean }
  | { kind: 'practice'; unit: number; title: null; minutes: number }
  | { kind: 'recap'; checkpoint: number; title: null; minutes: number }
  | { kind: 'mock'; title: null; minutes: number };

export interface LearnPath {
  progress: number;
  credits: { earned: number; total: number };
  stops: PathStop[];
  next: PathNext | null;
  units_done: number;
  units: number;
}

export interface LearnToday {
  next: PathNext | null;
  cards_due: number;
  week: { lessons: number; simulators: number; practice: number | null };
  credits: { earned: number; total: number };
  units_done: number;
  units: number;
}

export interface PracticeQuestion {
  key: string;
  prompt: string;
  options: string[];
  answer: number;
  explain: string;
  hint: string | null;
  lesson: string;
  /** U6-3: the page of the learner's material it tests. */
  source?: { file: string; where: string } | null;
}

export interface PracticeResult {
  score: number;
  passed: boolean;
  correct: number;
  total: number;
  results: { key: string; correct: boolean; answer: number }[];
  unit_done: boolean;
  /** J2: the badge earned when this test completed the unit. */
  badge?: UnitBadgeItem | null;
}

/** J2: a unit badge the learner earned (a practice milestone, not a QCTO result). */
export interface UnitBadgeItem {
  id: string;
  unit: number;
  title: string;
  credits: number | null;
  issued_on: string;
  shared: boolean;
  url: string | null;
}

/** J2: what anyone with a badge link sees. */
export interface UnitBadgeCheck {
  learner: string;
  academy: string | null;
  programme: string;
  unit: number;
  title: string;
  credits: number | null;
  issued_on: string;
}

/** J2: what the offline pack carries for practice tests and recaps. */
export interface PackPractice {
  units: Record<string, { title: string; credits: number | null; lessons: string[]; simulators: string[]; questions: PracticeQuestion[] }>;
  recaps: Record<string, { covers: number[]; questions: PracticeQuestion[] }>;
}

export const PASS_PRACTICE = 70;
export const PASS_RECAP = 60;
export const PASS_MOCK = 70;

/**
 * U1-1 (Srini, 15 Dec 2026): a topic as an ordered set of steps the learner walks with Next and Previous:
 * every lesson, then for each skill in the topic a guided run, a practice run and a real job (each a different
 * scenario where the skill has them, via simulatorPath), then the topic quiz.
 */
export type StepKind = 'lesson' | 'guided' | 'practice' | 'job' | 'quiz';

export interface TopicStep {
  /** Stable key: `${kind}:${activity id}`, or `quiz:${unit}`. */
  key: string;
  unit: number;
  /** 1-based position inside the topic ("4.3"). */
  index: number;
  kind: StepKind;
  /** The lesson or scenario to open; null for the quiz. */
  activity: string | null;
  title: string;
  minutes: number;
  done: boolean;
  /** A real job opens once a practice run in the same skill is passed. */
  locked: boolean;
  /** U2-1: a simulator's level, 1 (easy) to 4 (expert); null for lessons and the quiz. */
  level: 1 | 2 | 3 | 4 | null;
}

export function topicSteps(seed: string, u: PathUnit, watched: ReadonlySet<string>): TopicStep[] {
  const out: Omit<TopicStep, 'index'>[] = [];
  for (const a of u.lessons) out.push({ key: `lesson:${a.id}`, unit: u.number, kind: 'lesson', activity: a.id, title: a.title, minutes: a.minutes, done: a.status === 'done', locked: false, level: null });
  const families: string[] = [];
  for (const a of u.simulators) if (!families.includes(a.family ?? '')) families.push(a.family ?? '');
  for (const f of families) {
    const members = u.simulators.filter((a) => (a.family ?? '') === f);
    // U2-1: a different scenario in each mode, never a repeat while unseen ones are left, climbing the levels.
    const { guided: g, practice: p, job: j } = familyPicks(`${seed}|${u.number}|${f}`, members, watched);
    const practised = members.some((m) => m.practice?.passed);
    out.push({ key: `guided:${g.id}`, unit: u.number, kind: 'guided', activity: g.id, title: g.title, minutes: g.minutes, done: watched.has(g.id) || members.some((m) => m.practice != null || m.job != null), locked: false, level: levelOf(g) });
    out.push({ key: `practice:${p.id}`, unit: u.number, kind: 'practice', activity: p.id, title: p.title, minutes: p.minutes, done: practised, locked: false, level: levelOf(p) });
    out.push({ key: `job:${j.id}`, unit: u.number, kind: 'job', activity: j.id, title: j.title, minutes: j.minutes, done: members.some((m) => m.job?.passed), locked: !practised, level: levelOf(j) });
  }
  if (u.check) out.push({ key: `quiz:${u.number}`, unit: u.number, kind: 'quiz', activity: null, title: '', minutes: 5, done: u.check.done, locked: false, level: null });
  return out.map((s, i) => ({ ...s, index: i + 1 }));
}

/** Every step of every topic, in course order (topic 0, "More practice", last). */
export function courseSteps(seed: string, p: LearnPath, watched: ReadonlySet<string>): TopicStep[] {
  const units = p.stops.filter((s): s is PathUnit => s.type === 'unit');
  const ordered = [...units.filter((u) => u.number !== 0), ...units.filter((u) => u.number === 0)];
  return ordered.flatMap((u) => topicSteps(seed, u, watched));
}

/** Where a step sits: the one before, the one after, and the first step not yet done (where "Continue" goes). */
export function stepNeighbours(steps: TopicStep[], key: string | null): { at: TopicStep | null; prev: TopicStep | null; next: TopicStep | null; resume: TopicStep | null } {
  const i = key === null ? -1 : steps.findIndex((s) => s.key === key);
  const resume = steps.find((s) => !s.done && !s.locked) ?? null;
  return { at: i >= 0 ? steps[i]! : null, prev: i > 0 ? steps[i - 1]! : null, next: i >= 0 && i < steps.length - 1 ? steps[i + 1]! : null, resume };
}

/** U2-2: one attempt at the mid-course or final assessment (never the answers). */
export interface CourseAssessmentAttempt {
  id: string; stage: 'mid' | 'final'; attempt: number; started_at: string; deadline_at: string;
  /** U5-4a: a short paper reference ('MID-7F2A') and how many Part A questions it had. */
  paper?: string; question_count?: number;
  a_submitted: boolean; finished: boolean; minutes_taken: number | null;
  part_a: { score: number | null; units: { unit: number; right: number; asked: number; percent: number | null }[] };
  part_b: { score: number | null; jobs: { id: string; unit: number; title: string; score: number | null; passed: boolean; seconds: number | null }[] };
  score: number | null; passed: boolean | null; weak_units: number[]; next_try_at: string | null;
}
/** U2-2: the paper on the device: the attempt plus Part A's questions while it is open. */
/** U5-4a (preview T3): one attempt's paper for the provider: every question, the answer and whether it was right. */
export interface StaffPaper extends CourseAssessmentAttempt {
  answers_kept: boolean;
  items: { n: number; unit: number; outcome: string | null; prompt: string; answer: string | null; right_answer: string | null; right: boolean | null }[];
  unit_titles: Record<string, string>;
}
export interface CourseAssessmentPaper extends CourseAssessmentAttempt {
  seconds_left: number;
  /** Story 3: the learner's accommodations (extra time already in the clock). */
  extra_time?: number; read_aloud?: boolean;
  questions: { key: string; unit: number; prompt: string; options: string[] }[];
}
/** U2-2: a stage for the learner: what it covers, whether it can start, every attempt and the best. */
export interface CourseAssessmentStage {
  stage: 'mid' | 'final'; units: number[]; questions: number; minutes: number; jobs: number; available: boolean;
  extra_time?: number; read_aloud?: boolean;
  passed: boolean; open: string | null; next_try_at: string | null; best: number | null; attempts: CourseAssessmentAttempt[];
}
