import type { LearnActivity } from './attempts';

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
