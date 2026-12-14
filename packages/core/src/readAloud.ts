import type { LessonBlock } from './attempts';

/**
 * Read-aloud (Sprint W2.4): what a lesson sounds like, block by block. Each part is a natural voice clip when one
 * was made, or the words for the device's own voice. The same rules as the server (App\Speech\SpeechTexts), so
 * the device voice says what the clip would have said.
 */
export interface ReadPart { blockId: string; clips: string[]; text: string }

/** Markdown and links to plain words a voice can read. */
export function plainWords(md: string): string {
  return md
    .replace(/!\[[^\]]*\]\([^)]*\)/g, '')
    .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
    .replace(/^\s{0,3}(#{1,6}|>|[-*+]|\d+[.)])\s+/gm, '')
    .replace(/(\*\*|__|\*|_|`)/g, '')
    .replace(/\s+/g, ' ')
    .trim();
}

const sentence = (s: string) => { const t = s.trim(); return t === '' || /[.!?…:]$/.test(t) ? t : `${t}.`; };

/** The words of one block, or '' when there is nothing to say (a picture, a "try it" button, a recorded narration). */
export function blockWords(b: LessonBlock): string {
  switch (b.type) {
    case 'text': return plainWords(b.body);
    case 'keypoints': return b.items.map((i) => sentence(plainWords(i))).join(' ');
    case 'narration': return b.audio_asset_id ? '' : plainWords(b.script);
    case 'video': return plainWords(b.text);
    case 'check': return [sentence(plainWords(b.prompt)), ...b.options.map((o) => sentence(plainWords(o)))].join(' ');
    case 'explainer': return b.captions.map((c) => sentence(plainWords(c))).join(' ');
    case 'avatar': return b.video_asset_id ? '' : plainWords(b.script);
    case 'mistakes': return b.wrongs.map((w, i) => [w, b.rights[i] ?? '', b.whys[i] ?? ''].filter(Boolean).map((x) => sentence(plainWords(x))).join(' ')).join(' ');
    default: return '';
  }
}

/** The lesson in reading order: every block with something to say, with its clips when they exist. */
export function lessonReading(blocks: LessonBlock[], audio: Record<string, string[]> = {}): ReadPart[] {
  return blocks.map((b) => ({ blockId: b.id, clips: audio[b.id] ?? [], text: blockWords(b) })).filter((p) => p.text !== '');
}
