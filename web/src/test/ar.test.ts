import { afterEach, describe, expect, it, vi } from 'vitest';
import { arSupported } from '../sim/ar';

describe('AR bench (W5.2)', () => {
  afterEach(() => vi.unstubAllGlobals());
  it('is offered only where the phone supports immersive AR', async () => {
    expect(await arSupported()).toBe(false); // no WebXR in this browser
    vi.stubGlobal('navigator', { ...navigator, xr: { isSessionSupported: async (mode: string) => mode === 'immersive-ar' } });
    expect(await arSupported()).toBe(true);
    vi.stubGlobal('navigator', { ...navigator, xr: { isSessionSupported: async () => { throw new Error('blocked'); } } });
    expect(await arSupported()).toBe(false);
  });
});
