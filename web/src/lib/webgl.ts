/** WebGL check, once per page load. Phones without it get the 2D step-by-step view. */
let webgl: boolean | undefined;
export function canWebGL(): boolean {
  if (webgl === undefined) {
    try {
      const c = document.createElement('canvas');
      webgl = !!(c.getContext('webgl2') ?? c.getContext('webgl'));
    } catch {
      webgl = false;
    }
  }
  return webgl;
}

/** WebGL 2, needed for the realistic looks (Standard and Detailed). Older phones keep Simple. */
let webgl2: boolean | undefined;
export function canWebGL2(): boolean {
  if (webgl2 === undefined) {
    try { webgl2 = !!document.createElement('canvas').getContext('webgl2'); } catch { webgl2 = false; }
  }
  return webgl2;
}
