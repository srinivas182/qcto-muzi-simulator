/** J3a "Ask": what the assistant can do for this person right now. */
export interface AskStatus {
  enabled: boolean;
  available: boolean;
  left: number;
  /** Languages the person can speak a question in (speech to text). */
  listen: string[];
  /** Languages answers can be read aloud in. */
  speak: string[];
}

export interface AskLink {
  path: string;
  label: string;
}

/** J3b: an action the person confirms (the first one: send a learner the standard reminder). */
export interface AskAction {
  type: 'remind';
  enrolment_id: string;
  learner: string;
}

export interface AskAnswer {
  answer: string;
  links: AskLink[];
  actions?: AskAction[];
  left: number;
}

export interface AskTurn {
  q: string;
  a: string;
  links: AskLink[];
  actions?: AskAction[];
}

/** J3b "My classes": one class the person facilitates. */
export interface MyClass {
  id: string;
  name: string;
  programme: string;
  centre: string;
  starts_on: string;
  ends_on: string | null;
  learners: number;
  progress: number;
  quiet: number;
  units: { number: number; title: string | null; here: number; quiet: number; done: number }[];
}

/** Learners can't use Ask on assessment screens (the server refuses too). */
export const askBlockedOn = (path: string): boolean => /\/(assessments|tests?)(\/|$)/.test(path);
