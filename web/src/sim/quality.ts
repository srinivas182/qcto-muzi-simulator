/**
 * How good the 3D looks, per device (Sprint W1.1). Pure, so it is tested without WebGL.
 *
 *  - simple:   flat colours, no shadows (the look before W1; the safe choice for any phone)
 *  - standard: realistic materials, studio lighting and soft shadows (no download: all code)
 *  - detailed: standard plus sharper rendering and the scene's small models (a download, so never with data saver,
 *              which is on by default)
 *  - cinematic: detailed with film lighting (warm key, cool rim, a pool of light on the bench, soft shadows and
 *              depth haze), for Wi-Fi and stronger phones (Sprint C1.1). Same models, so no extra download.
 *
 * "auto" starts at cinematic (Srini, 12 Dec 2026: a "wow" for every learner) and steps down by itself, one level
 * at a time, if the phone can't keep up. The models are fetched once and kept; with data saver on (the default) they
 * still come on Wi-Fi, so mobile data is never spent on them.
 */
export type Quality = 'simple' | 'standard' | 'detailed' | 'cinematic';
export const QUALITIES: Quality[] = ['simple', 'standard', 'detailed', 'cinematic'];
export type QualityChoice = Quality | 'auto';

/** A frame slower than this (about 22 fps) means the phone is struggling. */
export const SLOW_FRAME_MS = 45;

export function parseChoice(raw: string | null): QualityChoice {
  return QUALITIES.includes(raw as Quality) ? (raw as Quality) : 'auto';
}

/** The level to draw for a choice, on this device, for this scene. */
export function startQuality(choice: QualityChoice, o: { dataSaver: boolean; hasModels: boolean; webgl2: boolean; wifi?: boolean }): Quality {
  if (!o.webgl2) return 'simple';
  // C2: auto starts at the best look; Cinematic keeps its lighting even when the models are held back.
  if (choice === 'auto') return 'cinematic';
  // Data saver is about mobile data: Detailed without its models is Standard, unless the phone is on Wi-Fi.
  if (choice === 'detailed' && ((o.dataSaver && !o.wifi) || !o.hasModels)) return 'standard';
  // Cinematic needs no models of its own; on data saver it keeps its lighting but skips the models.
  return choice;
}

export function stepDown(q: Quality): Quality {
  // C2: a slow Cinematic goes to Standard (no effects, no models), never to Detailed, which would still download.
  return q === 'cinematic' || q === 'detailed' ? 'standard' : 'simple';
}

/** Whether a look downloads the scene's models: Detailed and Cinematic do, except on mobile data with data saver on. */
export const loadsModels = (q: Quality, dataSaver: boolean, wifi = false) => (q === 'detailed' || q === 'cinematic') && (!dataSaver || wifi || q === 'detailed');

/** C2: whether the browser says this connection is Wi-Fi or wired (unknown counts as not). */
export function onWifi(nav: { connection?: { type?: string } } = typeof navigator === 'undefined' ? {} : (navigator as unknown as { connection?: { type?: string } })): boolean {
  const type = nav.connection?.type;
  return type === 'wifi' || type === 'ethernet';
}

/** The middle frame time of a short run of frames (the first few warm up the GPU and are ignored). */
export function medianFrameMs(frames: number[], skip = 4): number {
  const xs = frames.slice(skip).sort((a, b) => a - b);
  if (xs.length === 0) return 0;
  const mid = Math.floor(xs.length / 2);
  return xs.length % 2 ? xs[mid]! : (xs[mid - 1]! + xs[mid]!) / 2;
}

export const isSlow = (frames: number[]): boolean => medianFrameMs(frames) > SLOW_FRAME_MS;
