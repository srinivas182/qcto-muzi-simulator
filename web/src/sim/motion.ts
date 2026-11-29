/**
 * The maths of movement in the 3D view (Sprint W1.2). Pure, so it is tested without WebGL.
 */
export type Vec3 = [number, number, number];

/** How long a prop takes to move to its new state, unless the scene gives one (`t` on the prop). */
export const MOVE_MS = 450;
/** The opening fly-in starts this much further out than the bench view. */
export const FLY_IN_SCALE = 1.35;

export const easeInOut = (t: number): number => (t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2);
export const easeOut = (t: number): number => 1 - (1 - t) ** 3;
/** A little overshoot, for things popping into view. */
export const easeOutBack = (t: number): number => { const c = 1.70158; return 1 + (c + 1) * (t - 1) ** 3 + c * (t - 1) ** 2; };

export const lerp = (a: number, b: number, t: number): number => a + (b - a) * t;
export const lerp3 = (a: Vec3, b: Vec3, t: number): Vec3 => [lerp(a[0], b[0], t), lerp(a[1], b[1], t), lerp(a[2], b[2], t)];

/** Blends two 0xRRGGBB colours, channel by channel. */
export function lerpHex(a: number, b: number, t: number): number {
  const ch = (x: number, s: number) => (x >> s) & 0xff;
  const mix = (s: number) => Math.round(lerp(ch(a, s), ch(b, s), t)) << s;
  return mix(16) | mix(8) | mix(0);
}

/**
 * Where the camera goes to look closer at a part: aim at the centre of its bounding box, and come in until the part
 * fills about half of the view. `scale` multiplies the bench view's distance; never closer than 0.12 nor further than 1.
 */
export function closeUp(min: Vec3, max: Vec3, benchDistance: number): { at: Vec3; scale: number } {
  const at: Vec3 = [(min[0] + max[0]) / 2, (min[1] + max[1]) / 2, (min[2] + max[2]) / 2];
  const size = Math.max(max[0] - min[0], max[1] - min[1], max[2] - min[2]);
  const scale = Math.min(1, Math.max(0.12, (size * 2.6) / Math.max(benchDistance, 0.01)));
  return { at, scale };
}

/**
 * The camera position for a view. `bench` is where the camera sits for the whole bench, looking at `benchAt`;
 * a close-up keeps the same direction, aims at `at`, and comes in by `scale`.
 */
export function cameraPosition(bench: Vec3, benchAt: Vec3, at: Vec3, scale: number): Vec3 {
  return [0, 1, 2].map((i) => at[i]! + (bench[i]! - benchAt[i]!) * scale) as Vec3;
}

export const prefersReducedMotion = (): boolean => {
  try { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch { return false; }
};
