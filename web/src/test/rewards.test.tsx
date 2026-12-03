import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { levelProgress, simReducer, starsFor, startRun, type LearnRewards, type ScenarioContent } from '@simuwork/core';
import { ExpertReplay } from '../components/sim/ExpertReplay';
import { Stars } from '../components/rewards/Rewards';
import { I18nProvider } from '../lib/i18n';
import { mockApi, nav, renderAt, session } from './harness';

/** Sprint W3.3: stars, levels, streak, weekly goal and badges on screen. */
const rewards: LearnRewards = {
  xp: 275, level: { id: 'apprentice', number: 2, xp: 150, next: 400 }, streak: { days: 4, today: true }, week: { done: 3, goal: 5 },
  stars: { earned: 7, max: 15 }, simulators: { s1: { stars: 3, best: 96, runs: 4 } },
  badges: [{ id: 'first_run', earned: true }, { id: 'safety_first', earned: false }],
  strengths: [
    { outcome: 'TS-1.1', text: 'Log calls clearly', ratio: 0.9, status: 'strong', practise: 's1' },
    { outcome: 'TS-2.3', text: 'Replace faulty parts safely', ratio: 0.3, status: 'weak', practise: 's1' },
  ],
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
    mockApi({ '/learn/enrolments/e1/rewards': { data: rewards }, '/learn/enrolments/e1/league': { data: { joined: false, resets: '2027-02-15T00:00:00+02:00', rows: [{ rank: 1, you: false, xp: 120, name: 'Thandiwe M.' }, { rank: 2, you: true, xp: 60, name: null }] } } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/rewards');
    expect(await screen.findByText('Apprentice')).toBeInTheDocument();
    expect(screen.getByText('125 XP to the next level')).toBeInTheDocument();
    expect(screen.getByText('4-day streak')).toBeInTheDocument();
    expect(screen.getByText('Done for today. See you tomorrow!')).toBeInTheDocument();
    expect(screen.getByText('3 of 5 this week')).toBeInTheDocument();
    expect(screen.getByText('7 of 15 stars')).toBeInTheDocument();
    expect(screen.getByText('Badges (1 of 2)')).toBeInTheDocument();
    expect(screen.getByText('10 runs without a safety mistake.')).toBeInTheDocument();
    // Strengths: weakest first, with a link to the simulator that trains it.
    const rows = screen.getAllByRole('listitem').filter((li) => li.textContent?.includes('TS-'));
    expect(rows[0]).toHaveTextContent('Practise this');
    expect(rows[0]).toHaveTextContent('Replace faulty parts safely');
    expect(screen.getByRole('link', { name: 'Practise' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/s1');
    // The class league: classmates who joined by first name and initial; me as "You".
    expect(await screen.findByText('Thandiwe M.')).toBeInTheDocument();
    expect(screen.getByText('You')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Join' })).toBeInTheDocument();
  });

  it('the expert replay shows, for each step, what you did first and what the expert did', () => {
    const content = { scene: 'pc-bench', pass_mark: 70, job: null, variants: [], steps: [
      { id: 'safe', type: 'tap', target: 'wall-switch', prompt: 'Make it safe.', hints: [], why: '', outcome: null, lesson: null, critical: true, only: [], sets: {}, wrong: [] },
      { id: 'cause', type: 'choose', prompt: 'Cause?', options: ['PSU', 'RAM'], answer: 1, hints: [], why: '', outcome: null, lesson: null, critical: false, only: [], sets: {}, wrong: [] },
    ] } as unknown as ScenarioContent;
    let run = startRun(content, 'practice', null);
    run = simReducer(run, { type: 'tap', object: 'pc-power', t: 1 });
    run = simReducer(simReducer(run, { type: 'dismiss' }), { type: 'tap', object: 'wall-switch', t: 2 });
    run = simReducer(simReducer(run, { type: 'dismiss' }), { type: 'choose', index: 1, t: 3 });
    render(<I18nProvider><ExpertReplay content={content} run={run} /></I18nProvider>);
    const [first, second] = screen.getAllByRole('listitem') as [HTMLElement, HTMLElement];
    expect(first).toHaveTextContent('PC power button'); // your first move (wrong)
    expect(first).toHaveTextContent('Wall socket switch'); // the expert's
    expect(second).toHaveTextContent('RAM');
    fireEvent.click(screen.getByRole('button', { name: 'Next step' }));
    expect(first.className).toMatch(/bg-brand/);
  });
});
