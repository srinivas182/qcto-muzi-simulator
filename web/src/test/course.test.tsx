import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { highlightParts, type FlashcardSession, type LessonBlock, type LearnRecap } from '@simuwork/core';
import { turnTo, mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());
const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });

const blocks: LessonBlock[] = [
  { id: 'avataraa', type: 'avatar', script: 'Hi, I am Thandi. Today we fix a PC that will not boot.', presenter: 'thandi', video_asset_id: null, low_asset_id: null },
  { id: 'explaina', type: 'explainer', icons: ['plug', 'clock'], captions: ['Unplug the PC first.', 'Wait ten seconds.'], highlights: ['Unplug', ''] },
  { id: 'keyptsaa', type: 'keypoints', items: ['Unplug before you open a PC'] },
  { id: 'cardsaaa', type: 'cards', fronts: ['ESD', 'PSU'], backs: ['Electrostatic discharge', 'Power supply unit'] },
];

describe('Course blocks (W4)', () => {
  it('splits a caption around its highlight word', () => {
    expect(highlightParts('Unplug the PC first.', 'unplug')).toEqual(['', 'Unplug', ' the PC first.']);
    expect(highlightParts('Wait.', '')).toEqual(['Wait.', '', '']);
  });

  it('shows the animated narrator, steps through the explainer, flips cards, and ends with "You learned"', async () => {
    mockApi({ '/learn/enrolments/e1/lessons/a1': { data: { id: 'a1', code: 'L1', title: 'Safety', minutes: 5, content_version: 1, locale: 'en', blocks, assets: {}, scenarios: {}, audio: {} } } }, learner());
    renderAt('/learn/enrolments/e1/lessons/a1');
    expect(await screen.findByText('Thandi says')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Listen to Thandi' })).toBeInTheDocument();
    // Explainer: scene 1 with its highlight, then scene 2.
    expect(await turnTo(() => screen.queryByLabelText('Scene 1 of 2'))).toBeInTheDocument(); // SL-3: the next part
    expect(screen.getByText('Unplug', { selector: 'mark' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Next scene' }));
    expect(screen.getByLabelText('Scene 2 of 2')).toBeInTheDocument();
    // Cards: flip, then the next card (SL-3: one part of the lesson at a time).
    const card = await turnTo(() => screen.queryByRole('button', { name: /Question: ESD/ }));
    fireEvent.click(card);
    expect(screen.getByRole('button', { name: 'Answer: Electrostatic discharge' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('heading', { name: 'You learned' })).toBeInTheDocument();
  });
});

describe('Daily review (W4)', () => {
  const s: FlashcardSession = {
    due: [{ card: 'a1:checkaaa:0', front: 'What do you do first?', back: 'Unplug it — Power kills.', lesson: 'Safety', lesson_id: 'a1', outcome: null, from: 'check', box: 1 }],
    new: [{ card: 'a1:cardsaaa:0', front: 'ESD', back: 'Electrostatic discharge', lesson: 'Safety', lesson_id: 'a1', outcome: null, from: 'cards', box: 0 }],
    stats: { total: 3, learned: 0, due_today: 1, reviewed_today: 0, xp_today: 0 },
  };

  it('flips, grades, brings a missed card back once, and sends the reviews', async () => {
    const calls = mockApi({ '/learn/enrolments/e1/cards': { data: s }, '/learn/enrolments/e1/cards/reviews': { data: { recorded: 1, stats: s.stats } } }, learner());
    renderAt('/learn/enrolments/e1/cards');
    const first = await screen.findByRole('button', { name: /Question: What do you do first\?/ });
    expect(screen.getByRole('button', { name: 'Got it' })).toBeDisabled(); // think first
    fireEvent.click(first);
    fireEvent.click(screen.getByRole('button', { name: 'Got it' }));
    fireEvent.click(await screen.findByRole('button', { name: /Question: ESD/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Again' }));
    // The missed card comes back at the end.
    fireEvent.click(await screen.findByRole('button', { name: /Question: ESD/ }));
    fireEvent.keyDown(window, { key: '2' });
    expect(await screen.findByText('Review done!')).toBeInTheDocument();
    await waitFor(() => expect(localStorage.getItem('sw.cards')).toBe('[]'));
    const posts = calls.mock.calls.filter(([u, i]) => String(u).includes('/cards/reviews') && (i as RequestInit).method === 'POST');
    const grades = posts.flatMap(([, i]) => (JSON.parse(String((i as RequestInit).body)) as { reviews: { grade: string }[] }).reviews.map((r) => r.grade));
    expect(grades).toEqual(['good', 'again', 'good']);
  });

  it('keeps reviews on the device when offline and sends them later', async () => {
    let online = false;
    mockApi({ '/learn/enrolments/e1/cards': { data: { ...s, new: [] } },
      '/learn/enrolments/e1/cards/reviews': () => { if (!online) throw new TypeError('Failed to fetch'); return { data: { recorded: 1, stats: s.stats } }; } }, learner());
    renderAt('/learn/enrolments/e1/cards');
    fireEvent.click(await screen.findByRole('button', { name: /Question: What do you do first\?/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Got it' }));
    expect(await screen.findByText('1 reviews waiting to send')).toBeInTheDocument();
    online = true;
    await act(async () => { window.dispatchEvent(new Event('online')); });
    await waitFor(() => expect(localStorage.getItem('sw.cards')).toBe('[]'));
  });

  it('shows the recap on the class page', async () => {
    const recap: LearnRecap = { cards: { due: 2, new: 3, total: 10, learned: 4, due_today: 2, reviewed_today: 0, xp_today: 0 },
      learned: [{ lesson_id: 'a1', title: 'Safety', points: ['Unplug before you open a PC'] }],
      next: { outcome: 'TS-2.2', status: 'weak', text: 'Diagnose faults in power supplies', lesson: { id: 'a1', title: 'Safety' }, simulator: { id: 's1', title: 'A PC won’t boot' } } };
    mockApi({ '/learn/enrolments/e1/activities': { data: { progress: 20, activities: [] } }, '/learn/enrolments/e1/recap': { data: recap } }, learner());
    renderAt('/learn/enrolments/e1');
    expect(await screen.findByText('5 cards to review')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /5 cards to review/ })).toHaveAttribute('href', '/learn/enrolments/e1/cards');
    expect(screen.getByRole('link', { name: 'A PC won’t boot' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/s1');
    expect(screen.getByText('• Unplug before you open a PC')).toBeInTheDocument();
  });
});
