/**
 * The phone check (Sprint W1.5): how well this device draws each 3D scene, in each look. Pure, so it is tested
 * without WebGL; the page (pages/public/PhoneCheck.tsx) does the drawing.
 */
import type { Quality } from './quality';

export interface Measured { scene: string; quality: Quality; fps: number; startMs: number; modelsMs?: number }
export interface Device { model: string; screen: string; cores: number | null; memoryGb: number | null; gpu: string; network: string }

/** Smooth enough to learn on. Below this the auto look steps down (quality.ts uses the same line, about 22 fps). */
export const SMOOTH_FPS = 25;

/** The best look a scene keeps smooth on this device: the highest one at or above SMOOTH_FPS, else Simple. */
export function bestLook(results: Measured[], scene: string): Quality {
  const ok = results.filter((r) => r.scene === scene && r.fps >= SMOOTH_FPS).map((r) => r.quality);
  return ok.includes('detailed') ? 'detailed' : ok.includes('standard') ? 'standard' : 'simple';
}

/** A short text to paste into WhatsApp or email: the device, then one line per scene. */
export function summary(device: Device, results: Measured[], when: Date): string {
  const scenes = [...new Set(results.map((r) => r.scene))];
  const lines = scenes.map((scene) => {
    const parts = results.filter((r) => r.scene === scene).map((r) => `${r.quality} ${r.fps} fps${r.modelsMs !== undefined ? ` (+${(r.modelsMs / 1000).toFixed(1)} s models)` : ''}`);
    return `${scene}: ${parts.join(', ')} → best: ${bestLook(results, scene)}`;
  });
  return [
    `SimuWork phone check ${when.toISOString().slice(0, 16).replace('T', ' ')} UTC`,
    `Phone: ${device.model} · screen ${device.screen} · ${device.cores ?? '?'} cores · ${device.memoryGb ?? '?'} GB · ${device.network}`,
    `Graphics: ${device.gpu}`,
    ...lines,
  ].join('\n');
}

/** What the browser will tell about the device. Nothing personal: no ids, no location. */
export function describeDevice(gl: WebGL2RenderingContext | WebGLRenderingContext | null): Device {
  const nav = navigator as Navigator & { deviceMemory?: number; connection?: { effectiveType?: string } };
  const ua = nav.userAgent;
  const android = /Android [\d.]+; ([^)]+)\)/.exec(ua)?.[1]?.split(' Build')[0];
  const model = android ?? (/iPhone|iPad/.test(ua) ? 'iPhone or iPad' : /Windows/.test(ua) ? 'Windows computer' : /Mac OS X/.test(ua) ? 'Mac' : 'Unknown');
  const debug = gl?.getExtension('WEBGL_debug_renderer_info');
  const gpu = gl ? String(debug ? gl.getParameter(debug.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER)) : 'No WebGL';
  return {
    model,
    screen: `${Math.round(screen.width * devicePixelRatio)}×${Math.round(screen.height * devicePixelRatio)}`,
    cores: nav.hardwareConcurrency || null,
    memoryGb: nav.deviceMemory ?? null,
    gpu: gpu.slice(0, 80),
    network: nav.connection?.effectiveType ?? 'unknown network',
  };
}
