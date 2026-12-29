import { describe, expect, it, vi } from 'vitest';
import { dataUrlToBlob } from '../lib/photo';

describe('photos saved on the phone (Varad, 29 Dec 2026)', () => {
  it('turns a saved photo back into a file without fetch (the security policy blocks fetching data: URLs)', async () => {
    const fetchSpy = vi.fn(() => { throw new TypeError('Refused to connect (connect-src)'); });
    vi.stubGlobal('fetch', fetchSpy);
    const blob = await dataUrlToBlob('data:image/jpeg;base64,/9j/4AAQ');
    expect(blob.type).toBe('image/jpeg');
    expect(blob.size).toBe(6);
    expect(new Uint8Array(await blob.arrayBuffer())[0]).toBe(0xff);
    expect(fetchSpy).not.toHaveBeenCalled();
    vi.unstubAllGlobals();
  });
});
