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
