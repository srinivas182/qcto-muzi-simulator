/**
 * W5.1: speech-to-text with the browser's own speech service (Chrome and Android use Google's, Safari uses
 * Apple's). We receive only the words, never the sound. Not every browser has it: then the microphone is not shown.
 */
interface Recognition {
  lang: string; interimResults: boolean; maxAlternatives: number; continuous: boolean;
  onresult: ((e: { results: ArrayLike<ArrayLike<{ transcript: string }> & { isFinal: boolean }> }) => void) | null;
  onerror: ((e: { error: string }) => void) | null;
  onend: (() => void) | null;
  start(): void; stop(): void; abort(): void;
}
type RecognitionCtor = new () => Recognition;

const ctor = (): RecognitionCtor | null => {
  if (typeof window === 'undefined') return null;
  const w = window as unknown as { SpeechRecognition?: RecognitionCtor; webkitSpeechRecognition?: RecognitionCtor };
  return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null;
};

export const canDictate = (): boolean => ctor() !== null;

/** Speech languages: isiXhosa is not offered by most speech services yet, so it listens in South African English. */
export const SPEECH_LANG: Record<string, string> = { en: 'en-ZA', af: 'af-ZA', zu: 'zu-ZA', xh: 'en-ZA' };

const NOTE_KEY = 'sw.mic.ok';
export const micNoteSeen = (): boolean => { try { return localStorage.getItem(NOTE_KEY) === '1'; } catch { return false; } };
export const markMicNoteSeen = () => { try { localStorage.setItem(NOTE_KEY, '1'); } catch { /* this visit only */ } };

/**
 * Listen once. `onWords` gets the words so far (interim) and once more with `final` true. Returns a stop function.
 * Errors such as "not-allowed" (microphone blocked) or "no-speech" are passed to `onError`.
 */
export function listen(locale: string, onWords: (text: string, final: boolean) => void, onError: (code: string) => void, onEnd: () => void): () => void {
  const C = ctor();
  if (!C) { onError('unsupported'); onEnd(); return () => undefined; }
  const r = new C();
  r.lang = SPEECH_LANG[locale] ?? 'en-ZA';
  r.interimResults = true;
  r.maxAlternatives = 1;
  r.continuous = false;
  r.onresult = (e) => {
    const parts = Array.from(e.results);
    const text = parts.map((x) => x[0]?.transcript ?? '').join(' ').trim();
    onWords(text, parts.length > 0 && parts[parts.length - 1]!.isFinal);
  };
  r.onerror = (e) => onError(e.error);
  r.onend = onEnd;
  try { r.start(); } catch { onError('busy'); onEnd(); }
  return () => { try { r.stop(); } catch { /* already stopped */ } };
}
