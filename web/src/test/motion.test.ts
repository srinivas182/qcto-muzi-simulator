import { describe, expect, it } from 'vitest';
import { cameraPosition, closeUp, easeInOut, easeOut, easeOutBack, lerp3, lerpHex } from '../sim/motion';

describe('3D movement maths (W1.2)', () => {
  it('eases start at 0 and end at 1; the pop overshoots a little on the way', () => {
    for (const f of [easeInOut, easeOut, easeOutBack]) {
      expect(f(0)).toBeCloseTo(0);
      expect(f(1)).toBeCloseTo(1);
    }
    expect(easeInOut(0.5)).toBeCloseTo(0.5);
    expect(Math.max(...[0.6, 0.7, 0.8, 0.9].map(easeOutBack))).toBeGreaterThan(1);
  });

  it('blends positions and colours channel by channel', () => {
    expect(lerp3([0, 0, 0], [2, 4, -2], 0.5)).toEqual([1, 2, -1]);
    expect(lerpHex(0x000000, 0xffffff, 0.5)).toBe(0x808080);
    expect(lerpHex(0xff0000, 0x0000ff, 1)).toBe(0x0000ff);
    expect(lerpHex(0x123456, 0x123456, 0.3)).toBe(0x123456);
  });

  it('a close-up aims at the centre of the part and comes in, but never closer than 12% or past the bench view', () => {
    const plug = closeUp([0.02, 0.8, 0.07], [0.04, 0.81, 0.09], 1.5);
    expect(plug.at[0]).toBeCloseTo(0.03);
    expect(plug.at[1]).toBeCloseTo(0.805);
    expect(plug.scale).toBe(0.12);
    expect(closeUp([-0.08, 0.8, -0.15], [0.08, 0.82, 0.15], 1.5).scale).toBeCloseTo(0.52);
    expect(closeUp([-2, 0, -2], [2, 2, 2], 1.5).scale).toBe(1);
  });

  it('keeps the bench view’s direction: at the bench it is the bench camera, closer in it is the same line scaled', () => {
    const bench: [number, number, number] = [0, 1.4, 1.4];
    const at: [number, number, number] = [0, 0.8, 0];
    expect(cameraPosition(bench, at, at, 1)).toEqual(bench);
    const near = cameraPosition(bench, at, [0.1, 0.8, 0], 0.5);
    expect(near[0]).toBeCloseTo(0.1);
    expect(near[1]).toBeCloseTo(1.1);
    expect(near[2]).toBeCloseTo(0.7);
  });
});
