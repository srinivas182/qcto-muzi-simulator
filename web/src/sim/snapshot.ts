/**
 * V1: a reviewer's "Report a problem" can attach a picture of the 3D view. Each live 3D view registers how to take
 * one here, keyed by its canvas, so the report form only needs the element the simulator is drawn in.
 */
const takers = new WeakMap<HTMLCanvasElement, () => string | null>();

export function registerSnapshot(canvas: HTMLCanvasElement, take: () => string | null): () => void {
  takers.set(canvas, take);
  return () => { takers.delete(canvas); };
}

/** A JPEG data URL of the first 3D view inside `root`, or null when there is none (2D and on-screen scenes). */
export function snapshotIn(root: Element | null): string | null {
  const canvas = root?.querySelector('canvas');
  const take = canvas ? takers.get(canvas) : undefined;
  return take ? take() : null;
}
