import { describe, expect, it } from 'vitest';
import { shuffledOrder } from '@simuwork/core';

describe('CW1 answer order', () => {
  it('is a stable permutation for one seed, and the right answer is not always first across runs', () => {
    expect(shuffledOrder(3, 'abc')).toEqual(shuffledOrder(3, 'abc'));
    expect([...shuffledOrder(5, 'x')].sort()).toEqual([0, 1, 2, 3, 4]);
    const firsts = new Set(Array.from({ length: 40 }, (_, i) => shuffledOrder(3, `run${i}step`)[0]));
    expect(firsts.size).toBe(3); // over 40 runs, each option comes first at least once
  });
});
