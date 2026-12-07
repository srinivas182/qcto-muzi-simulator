/**
 * W4: the explainer's picture library. Pictures are drawn on the device from these names (no images to download).
 * Keep in step with App\Learning\LessonContent::ICONS.
 */
export const EXPLAINER_ICONS = [
  'tool', 'screwdriver', 'phone', 'laptop', 'monitor', 'printer', 'network', 'server', 'cloud', 'lock', 'shield', 'warning', 'fire', 'plug', 'battery', 'bolt',
  'chip', 'drone', 'robot', 'code', 'bug', 'chart', 'database', 'headset', 'chat', 'person', 'team', 'customer', 'clock', 'calendar', 'money', 'receipt',
  'checklist', 'ticket', 'mail', 'idea', 'check', 'cross', 'search', 'gear', 'recycle', 'glove', 'goggles', 'map', 'wind', 'star', 'rocket', 'handshake',
] as const;
export type ExplainerIcon = (typeof EXPLAINER_ICONS)[number];

/** A flashcard in today's review (GET /learn/enrolments/{e}/cards). */
export interface Flashcard { card: string; front: string; back: string; lesson: string; lesson_id: string; outcome: string | null; from: 'cards' | 'check' | 'mistake'; box: number }
export interface FlashcardStats { total: number; learned: number; due_today: number; reviewed_today: number; xp_today: number }
export interface FlashcardSession { due: Flashcard[]; new: Flashcard[]; stats: FlashcardStats }
export interface FlashcardReviewIn { client_id: string; card: string; grade: 'again' | 'good'; at?: string }

/** The learner's recap on home (GET /learn/enrolments/{e}/recap). */
export interface LearnRecap {
  cards: FlashcardStats & { due: number; new: number };
  learned: { lesson_id: string; title: string; points: string[] }[];
  next: { outcome: string; status: string; text: string; lesson: { id: string; title: string } | null; simulator: { id: string; title: string } | null } | null;
}

/** Split a caption around its highlight word (first match, any case) so it can be drawn in colour. */
export function highlightParts(caption: string, word: string): [string, string, string] {
  const i = word ? caption.toLowerCase().indexOf(word.toLowerCase()) : -1;
  return i < 0 ? [caption, '', ''] : [caption.slice(0, i), caption.slice(i, i + word.length), caption.slice(i + word.length)];
}
