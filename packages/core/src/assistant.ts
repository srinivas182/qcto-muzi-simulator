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

export interface AskAnswer {
  answer: string;
  links: AskLink[];
  left: number;
}

export interface AskTurn {
  q: string;
  a: string;
  links: AskLink[];
}

/** Learners can't use Ask on assessment screens (the server refuses too). */
export const askBlockedOn = (path: string): boolean => /\/(assessments|tests?)(\/|$)/.test(path);
