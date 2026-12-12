import { describe, expect, it } from 'vitest';
import { fitScale, fitScales, strap } from '../sim/kit';

describe('fitting bought and AI-made models into scene props (C2, C3)', () => {
  it('scales uniformly to the box, ignoring a very thin side so a board is not squashed', () => {
    expect(fitScale([2, 1, 1], [0.4, 0.2, 0.2])).toBeCloseTo(0.2);
    expect(fitScale([1, 1, 1], [0.3, 0.01, 0.2])).toBeCloseTo(0.2); // 0.01 is under a fifth of 0.3: ignored
    expect(fitScales([2, 1, 1], [0.4, 0.2, 0.2])).toEqual([0.2, 0.2, 0.2]);
  });

  it('C3: stretches each axis to the box for a model whose proportions are off (the AI graphics card)', () => {
    const k = fitScales([0.063, 0.049, 0.11], [0.11, 0.045, 0.26], true);
    expect(k.map((v) => Number(v.toFixed(3)))).toEqual([1.746, 0.918, 2.364]);
  });

  it('C3: the real wrist strap stays on the bench when worn (the plain one lifts)', () => {
    expect(strap().when?.[0]?.p).toBeDefined();
    const real = strap(0.9, 0.3, 'esd-wrist-strap.glb');
    expect(real.model).toBe('esd-wrist-strap.glb');
    expect(real.when?.[0]?.p).toBeUndefined();
  });
});
