import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { blockWords, lessonReading, plainWords, type LearnLesson } from '@simuwork/core';
import { turnTo, mockApi, nav, renderAt, session } from './harness';

/** Sprint W2.4: lessons read aloud in a natural voice, block by block, with the device voice where no clip exists. */
const played: string[] = [];
const spoken: string[] = [];
let voices: { lang: string }[] = [];

class FakeAudio {
  onended: (() => void) | null = null; onerror: (() => void) | null = null; onpause: (() => void) | null = null;
  src: string;
  constructor(src: string) { this.src = src; }
  play() { played.push(this.src); setTimeout(() => this.onended?.(), 0); return Promise.resolve(); }
  pause() { this.onpause?.(); }
}
class FakeUtterance { lang = ''; rate = 1; onend: (() => void) | null = null; onerror: (() => void) | null = null; text: string; constructor(text: string) { this.text = text; } }

beforeEach(() => {
  played.length = 0;
  spoken.length = 0;
  voices = [];
  localStorage.clear();
  vi.stubGlobal('Audio', FakeAudio);
  vi.stubGlobal('SpeechSynthesisUtterance', FakeUtterance);
  vi.stubGlobal('speechSynthesis', { cancel: vi.fn(), getVoices: () => voices, speak: (u: FakeUtterance) => { spoken.push(`${u.lang}:${u.text}`); setTimeout(() => u.onend?.(), 0); } });
});
afterEach(() => vi.unstubAllGlobals());

const lesson: LearnLesson = {
  id: 'a1', code: 'CPR-L01', title: 'Battery safety', minutes: 4, content_version: 1, locale: 'zu', assets: {}, scenarios: {},
  blocks: [
    { id: 'b1', type: 'text', body: '## A swollen battery\nNever **press** on it.' },
    { id: 'b2', type: 'image', asset_id: 'x', alt: 'A swollen battery' },
    { id: 'b3', type: 'keypoints', items: ['Wear eye protection', 'Use the fire bin'] },
  ],
  audio: { b1: ['/storage/speech/zu/aa/1.mp3', '/storage/speech/zu/aa/2.mp3'] },
};

describe('Read-aloud', () => {
  it('reads plain words, the same as the server sends to the voice service', () => {
    expect(plainWords('## Switch it **off** first.\n- See the [guide](https://x.test).')).toBe('Switch it off first. See the guide.');
    expect(blockWords({ id: 'c', type: 'check', prompt: 'Which tool?', options: ['Spudger', 'Hammer'], answer: 0, explain: '', outcome: null })).toBe('Which tool? Spudger. Hammer.');
    expect(lessonReading(lesson.blocks, lesson.audio).map((p) => [p.blockId, p.clips.length])).toEqual([['b1', 2], ['b3', 0]]);
  });

  it('"Read to me" plays the natural clips in order, then reads blocks without clips with the device voice', async () => {
    localStorage.setItem('sw.dataSaver', 'off');
    mockApi({ '/learn/enrolments/e1/lessons/a1': { data: lesson } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/lessons/a1');
    fireEvent.click(await screen.findByRole('button', { name: 'Read to me' }));
    await waitFor(() => expect(spoken).toEqual(['zu-ZA:Wear eye protection. Use the fire bin.']));
    expect(played).toEqual(['/storage/speech/zu/aa/1.mp3', '/storage/speech/zu/aa/2.mp3']);
    await screen.findByRole('button', { name: 'Read to me' }); // finished: back to the start button
  });

  it('on data saver the device voice reads when it speaks the language; otherwise the clips still play', async () => {
    voices = [{ lang: 'zu-ZA' }];
    mockApi({ '/learn/enrolments/e1/lessons/a1': { data: lesson } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/lessons/a1');
    await screen.findAllByRole('button', { name: 'Read from here' });
    fireEvent.click(screen.getByRole('button', { name: /^Next: / })); // SL-3: one part at a time
    fireEvent.click(await turnTo(() => screen.queryAllByRole('button', { name: 'Read from here' })[0] ?? null));
    await waitFor(() => expect(spoken).toHaveLength(1));
    expect(played).toEqual([]);
  });

  it('on data saver with no isiZulu voice on the device, the natural clips play so the learner still hears it', async () => {
    mockApi({ '/learn/enrolments/e1/lessons/a1': { data: lesson } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/lessons/a1');
    fireEvent.click(await screen.findByRole('button', { name: 'Read to me' }));
    await waitFor(() => expect(played).toHaveLength(2));
  });
});
