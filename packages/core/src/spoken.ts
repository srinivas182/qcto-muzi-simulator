/**
 * W5.1: match what a learner said out loud to the closest reply on screen. Words are compared without case,
 * punctuation or filler words; a reply is chosen only when it is clearly closer than the others.
 */
const FILLER = new Set([
  // English
  'a', 'an', 'the', 'and', 'or', 'to', 'of', 'in', 'on', 'for', 'is', 'it', 'its', 'i', 'im', 'ill', 'you', 'your', 'we', 'me', 'my',
  'um', 'uh', 'er', 'ok', 'okay', 'so', 'just', 'please', 'yes', 'no', 'that', 'this', 'be', 'can', 'will', 'do', 'are', 'am', 'at', 'with',
  // Afrikaans
  'die', 'en', 'is', 'ek', 'jy', 'u', 'om', 'te', 'van', 'n', 'dit', 'asseblief',
  // isiZulu / isiXhosa (common particles)
  'ngi', 'uma', 'futhi', 'kodwa', 'kakhulu', 'ke', 'nje',
]);

export function words(text: string): string[] {
  return text.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[’']/g, '').replace(/[^\p{L}\p{N}\s]/gu, ' ')
    .split(/\s+/).filter((w) => w.length > 1 && !FILLER.has(w));
}

/** Overlap between two word lists (F1 of shared words, with a light allowance for word endings). */
export function similarity(said: string, reply: string): number {
  const a = words(said);
  const b = words(reply);
  if (a.length === 0 || b.length === 0) return 0;
  const near = (x: string, y: string) => x === y || (x.length >= 4 && y.length >= 4 && (x.startsWith(y.slice(0, Math.max(4, y.length - 2))) || y.startsWith(x.slice(0, Math.max(4, x.length - 2)))));
  const hits = (from: string[], to: string[]) => from.filter((x) => to.some((y) => near(x, y))).length;
  const p = hits(a, b) / a.length;
  const r = hits(b, a) / b.length;
  return p + r === 0 ? 0 : (2 * p * r) / (p + r);
}

export interface SpokenMatch { index: number | null; scores: number[] }

/** The reply the learner meant, or null when nothing is close enough or two replies are too close to call. */
export function matchSpoken(said: string, replies: string[], min = 0.4, margin = 0.12): SpokenMatch {
  const scores = replies.map((r) => similarity(said, r));
  const order = scores.map((s, i) => [s, i] as const).sort((x, y) => y[0] - x[0]);
  const [best, second] = [order[0], order[1]];
  if (!best || best[0] < min || (second && best[0] - second[0] < margin)) return { index: null, scores };
  return { index: best[1], scores };
}
