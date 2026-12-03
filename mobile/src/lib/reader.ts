import { createAudioPlayer, type AudioPlayer } from 'expo-audio';
import * as Speech from 'expo-speech';
import { API_URL } from './api';

/**
 * Read-aloud on the phone (Sprint W2.4): natural voice clips one after another, or the phone's own voice for a part
 * with no clip. Clips saved with an offline pack play from the phone, so reading works with no data.
 */
const VOICES: Record<string, string> = { en: 'en-ZA', zu: 'zu-ZA', xh: 'xh-ZA', af: 'af-ZA' };
const ORIGIN = API_URL.replace(/\/api\/v1$/, '');

/** A clip's address: same-site paths ("/storage/…") become full addresses on the API's host; file:// stays. */
export const clipUrl = (url: string) => (url.startsWith('/') ? ORIGIN + url : url);

let reading = 0;
let player: AudioPlayer | null = null;

function stopSound() {
  if (player) { try { player.pause(); player.remove(); } catch { /* already gone */ } player = null; }
  void Speech.stop();
}

function playClip(url: string, live: () => boolean): Promise<void> {
  return new Promise((resolve) => {
    if (!live()) return resolve();
    stopSound();
    const p = createAudioPlayer({ uri: clipUrl(url) });
    player = p;
    let done = false;
    const finish = () => { if (!done) { done = true; sub.remove(); clearInterval(watch); resolve(); } };
    const sub = p.addListener('playbackStatusUpdate', (s) => { if (s.didJustFinish) finish(); });
    // Stopped, or the clip could not load: move on.
    const watch = setInterval(() => { if (!live() || player !== p) finish(); }, 250);
    try { p.play(); } catch { finish(); }
  });
}

function phoneVoice(text: string, locale: string, live: () => boolean): Promise<void> {
  return new Promise((resolve) => {
    if (!live()) return resolve();
    Speech.speak(text, { language: VOICES[locale] ?? 'en-ZA', rate: 0.95, onDone: resolve, onStopped: resolve, onError: () => resolve() });
  });
}

/** Reads the parts in order; `onPart` gets the index being read, -1 at the end. Returns a stop function. */
export function readParts(parts: { clips: string[]; text: string }[], locale: string, onPart?: (i: number) => void): () => void {
  const me = ++reading;
  stopSound();
  const live = () => me === reading;
  void (async () => {
    for (let i = 0; i < parts.length && live(); i++) {
      onPart?.(i);
      const p = parts[i]!;
      if (p.clips.length > 0) for (const url of p.clips) await playClip(url, live);
      else await phoneVoice(p.text, locale, live);
    }
    if (live()) { stopSound(); onPart?.(-1); }
  })();
  return () => { if (live()) { reading++; stopSound(); onPart?.(-1); } };
}

export function stopReading() { reading++; stopSound(); }

/** Languages the phone has its own voice for (checked once). Most phones have English; few have isiZulu or isiXhosa. */
let phoneVoices: Promise<string[]> | null = null;
export function phoneLanguages(): Promise<string[]> {
  phoneVoices ??= Promise.resolve().then(() => Speech.getAvailableVoicesAsync()).then((v) => v.map((x) => x.language.toLowerCase())).catch(() => []);
  return phoneVoices;
}

/**
 * Which clips to use. On data saver, clips cost data only when streamed: clips saved on the phone always play,
 * streamed ones only when the phone has no voice of its own for the language (or the learner would hear nothing).
 */
export function clipsFor(clips: string[], dataSaver: boolean, phoneHasVoice: boolean): string[] {
  if (!dataSaver || !phoneHasVoice) return clips;
  return clips.every((u) => u.startsWith('file:')) ? clips : [];
}
