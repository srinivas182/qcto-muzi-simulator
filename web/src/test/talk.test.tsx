import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { matchSpoken, similarity } from '@simuwork/core';
import { SpeakReply } from '../components/sim/SpeakReply';
import { createQueryClient, Providers } from '../app/Providers';

const REPLIES = [
  'Good morning, IT service desk, this is Thabo speaking. How can I help?',
  'What do you want?',
  'Hold on, I am busy with another call.',
];

describe('matching what was said (W5.1)', () => {
  it('picks the reply with the same meaning, in the learner’s own words', () => {
    expect(matchSpoken('morning, it service desk, Thabo here, how can I help you', REPLIES).index).toBe(0);
    expect(matchSpoken('what do you want', REPLIES).index).toBe(1);
    expect(matchSpoken('hold on I’m busy with another call', REPLIES).index).toBe(2);
  });

  it('does not guess when nothing is close or two replies are too close', () => {
    expect(matchSpoken('banana', REPLIES).index).toBeNull();
    expect(matchSpoken('', REPLIES).index).toBeNull();
    expect(matchSpoken('call the printer team', ['Call the printer team now', 'Call the printer team later']).index).toBeNull();
    expect(similarity('Restart the router', 'restart router')).toBeGreaterThan(0.6);
  });
});

class FakeRecognition {
  static last: FakeRecognition | null = null;
  lang = ''; interimResults = false; maxAlternatives = 1; continuous = false;
  onresult: ((e: unknown) => void) | null = null; onerror: ((e: unknown) => void) | null = null; onend: (() => void) | null = null;
  constructor() { FakeRecognition.last = this; }
  start() {}
  stop() { this.onend?.(); }
  abort() {}
  say(text: string) {
    const r = Object.assign([{ transcript: text }], { isFinal: true });
    this.onresult?.({ results: [r] });
    this.onend?.();
  }
}

describe('Say your reply (W5.1)', () => {
  afterEach(() => { vi.unstubAllGlobals(); localStorage.clear(); });

  it('asks once, listens in the learner’s language and picks the reply they said', async () => {
    vi.stubGlobal('webkitSpeechRecognition', FakeRecognition);
    const pick = vi.fn();
    render(<Providers client={createQueryClient()}><SpeakReply replies={REPLIES} onPick={pick} /></Providers>);
    fireEvent.click(await screen.findByRole('button', { name: 'Say your reply' }));
    expect(screen.getByRole('dialog', { name: 'Speaking your replies' })).toHaveTextContent('never the recording');
    fireEvent.click(screen.getByRole('button', { name: 'OK, use the microphone' }));
    await act(async () => { await new Promise((r) => setTimeout(r, 5)); });
    expect(FakeRecognition.last!.lang).toBe('en-ZA');
    act(() => FakeRecognition.last!.say('good morning IT service desk how can I help'));
    expect(pick).toHaveBeenCalledWith(0);

    fireEvent.click(screen.getByRole('button', { name: 'Say your reply' })); // no note the second time
    act(() => FakeRecognition.last!.say('banana bread'));
    expect(screen.getByRole('status')).toHaveTextContent('I heard “banana bread”, but it doesn’t match a reply clearly');
    expect(pick).toHaveBeenCalledTimes(1);
  });

  it('is hidden when the browser has no speech service', () => {
    render(<Providers client={createQueryClient()}><SpeakReply replies={REPLIES} onPick={() => undefined} /></Providers>);
    expect(screen.queryByRole('button', { name: 'Say your reply' })).toBeNull();
  });
});
