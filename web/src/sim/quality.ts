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
 * "auto" starts at standard and steps down by itself if the phone can't keep up.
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
export function startQuality(choice: QualityChoice, o: { dataSaver: boolean; hasModels: boolean; webgl2: boolean }): Quality {
  if (!o.webgl2) return 'simple';
  // Data saver is about data: Standard downloads nothing, so only Detailed (models) is held back.
  if (choice === 'auto') return 'standard';
  if (choice === 'detailed' && (o.dataSaver || !o.hasModels)) return 'standard';
  // Cinematic needs no models of its own; on data saver it keeps its lighting but skips the models.
  return choice;
}

export function stepDown(q: Quality): Quality {
  return q === 'cinematic' ? 'detailed' : q === 'detailed' ? 'standard' : 'simple';
}

/**
 * Whether a look downloads the scene's models. R2 (Srini, 10 Dec 2026: realism over data size): every look except
 * Simple shows the real (scanned or bought) devices, even with data saver on; data saver still keeps narration as
 * text. Simple stays the light fallback that phones step down to by themselves.
 */
export const loadsModels = (q: Quality, _dataSaver?: boolean) => q !== 'simple';

/** The middle frame time of a short run of frames (the first few warm up the GPU and are ignored). */
export function medianFrameMs(frames: number[], skip = 4): number {
  const xs = frames.slice(skip).sort((a, b) => a - b);
  if (xs.length === 0) return 0;
  const mid = Math.floor(xs.length / 2);
  return xs.length % 2 ? xs[mid]! : (xs[mid - 1]! + xs[mid]!) / 2;
}

export const isSlow = (frames: number[]): boolean => medianFrameMs(frames) > SLOW_FRAME_MS;
