import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { levelProgress, starsFor, type LearnRewards } from '@simuwork/core';
import { Stars } from '../components/rewards/Rewards';
import { I18nProvider } from '../lib/i18n';
import { mockApi, nav, renderAt, session } from './harness';

/** Sprint W3.3: stars, levels, streak, weekly goal and badges on screen. */
const rewards: LearnRewards = {
  xp: 275, level: { id: 'apprentice', number: 2, xp: 150, next: 400 }, streak: { days: 4, today: true }, week: { done: 3, goal: 5 },
  stars: { earned: 7, max: 15 }, simulators: { s1: { stars: 3, best: 96, runs: 4 } },
  badges: [{ id: 'first_run', earned: true }, { id: 'safety_first', earned: false }],
};

describe('Rewards', () => {
  it('stars follow the server’s rule, and the level ring knows how far through the level you are', () => {
    expect(starsFor(true, true, 95, false)).toBe(3);
    expect(starsFor(true, true, 95, true)).toBe(2);
    expect(starsFor(true, false, 40, false)).toBe(1);
    expect(starsFor(false, false, null, false)).toBe(0);
    expect(levelProgress(275, rewards.level)).toBe(0.5);
    expect(levelProgress(2000, { id: 'pro', number: 5, xp: 1400, next: null })).toBe(1);
    render(<I18nProvider><Stars n={2} /></I18nProvider>);
    expect(screen.getByRole('img', { name: '2 of 3 stars' })).toBeInTheDocument();
  });

  it('the progress page shows the level, XP to go, streak, weekly goal, stars and badges', async () => {
    mockApi({ '/learn/enrolments/e1/rewards': { data: rewards } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/rewards');
    expect(await screen.findByText('Apprentice')).toBeInTheDocument();
    expect(screen.getByText('125 XP to the next level')).toBeInTheDocument();
    expect(screen.getByText('4-day streak')).toBeInTheDocument();
    expect(screen.getByText('Done for today. See you tomorrow!')).toBeInTheDocument();
    expect(screen.getByText('3 of 5 this week')).toBeInTheDocument();
    expect(screen.getByText('7 of 15 stars')).toBeInTheDocument();
    expect(screen.getByText('Badges (1 of 2)')).toBeInTheDocument();
    expect(screen.getByText('10 runs without a safety mistake.')).toBeInTheDocument();
  });
});
