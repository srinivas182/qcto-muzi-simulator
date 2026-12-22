import '@testing-library/jest-dom/vitest';

// jsdom has no layout. CodeMirror measures text ranges after a frame; without these it throws
// asynchronously, and the stray error can fail an unrelated test in the same worker (CI only).
const emptyRects = (): DOMRectList =>
  Object.assign([], { item: () => null }) as unknown as DOMRectList;
const zeroRect = (): DOMRect => new DOMRect(0, 0, 0, 0);
if (typeof Range !== 'undefined') {
  Range.prototype.getClientRects ??= emptyRects;
  Range.prototype.getBoundingClientRect ??= zeroRect;
}

// SL-1: simulators open with the job story card. Tests that play from the first step skip it, as if the learner
// had tapped "Start the job"; the story card's own tests set `briefOn` to see it.
if (typeof Storage !== 'undefined') {
  const realGetItem = Storage.prototype.getItem;
  Storage.prototype.getItem = function getItem(this: Storage, key: string): string | null {
    if (key === 'sw.brief.off' && !(globalThis as { briefOn?: boolean }).briefOn) return '1';
    return realGetItem.call(this, key);
  };
}
