import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import type { LearnActivity, LearnHomeData, PathUnit } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const act = (id: string, kind: LearnActivity['kind'], over: Partial<LearnActivity> = {}): LearnActivity => ({
  id, kind, code: id, title: kind === 'lesson' ? `Lesson ${id}` : `Job ${id}`, summary: null, minutes: 10, required: true, content_version: 1, outcomes: [], status: 'new', best_score: null, attempts: 0,
  ...(kind === 'scenario' ? { family: 'Boot faults', difficulty: 'easy' as const, practice: null, job: null } : {}), ...over,
});
const home: LearnHomeData = {
  learner: { name: 'Sipho Ndlovu', qcto_missing: 0 },
  enrolments: [{
    id: 'e1', status: 'enrolled', progress: 20, started: true, programme: { code: 'technical-support', title: 'Technical Support', prefix: 'TS' }, version: 1,
    cohort: { name: 'TS February 2027', centre: 'Durban campus', facilitators: [] }, starts_on: '2020-02-03', ends_on: null, days_left: null, seat_returns_on: null,
    next: { id: 'l2', kind: 'lesson', title: 'Lesson l2', minutes: 10, started: false },
    rewards: { xp: 120, level: { id: 'apprentice', number: 2, xp: 100, next: 300 } as never, streak: { days: 4, today: true }, week: { done: 3, goal: 5 }, today: { done: 1, goal: 2, minutes: 9, goal_minutes: 15, week: [true, true, false, false, false, false, false] }, stars: { earned: 5, max: 9 } },
  }],
};
const unit: PathUnit = { type: 'unit', number: 1, title: 'Boot faults', credits: 5, outcomes: 1, check: null, minutes: 60, done: false, started: true, percent: 20,
  lessons: [act('l1', 'lesson', { status: 'done' }), act('l2', 'lesson')], simulators: [act('b', 'scenario'), act('d', 'scenario', { difficulty: 'medium' }), act('a', 'scenario', { difficulty: 'tough' })] };

describe('U1-3 learner home', () => {
  it('Continue opens the next step of the path; coming up, today\'s goal and skills by outcome', async () => {
    mockApi({
      '/learn/home': { data: home },
      '/learn/enrolments/e1/path': { data: { progress: 20, credits: { earned: 0, total: 5 }, units_done: 0, units: 1, next: null, stops: [unit] } },
      '/learn/enrolments/e1/today': { data: { next: null, cards_due: 0, week: { lessons: 1, simulators: 2, practice: null }, credits: { earned: 0, total: 5 }, units_done: 0, units: 1 } },
      '/learn/enrolments/e1/assessments': { data: [] },
      '/learn/enrolments/e1/rewards': { data: { strengths: [
        { outcome: 'TS-2.2', text: 'Diagnose faults in memory and power', ratio: 0.3, status: 'weak', practise: 'b' },
        { outcome: 'TS-1.1', text: 'Log each request as a ticket', ratio: 0.9, status: 'strong', practise: 'b' },
      ], badges: [{ id: 'real_job', earned: true }, { id: 'streak_7', earned: false }] } },
    }, session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.courses', 'learn.simulate', 'learn.progress') }));
    renderAt('/learn');
    const hero = await screen.findByRole('region', { name: 'Continue' });
    expect(await within(hero).findByText('Lesson: Lesson l2')).toBeInTheDocument();
    expect(within(hero).getByRole('link', { name: 'Continue' })).toHaveAttribute('href', '/learn/enrolments/e1/lessons/l2');
    expect(await screen.findByRole('heading', { name: 'Coming up' })).toBeInTheDocument();
    expect(screen.getAllByRole('img', { name: '9 of 15 minutes today' }).length).toBeGreaterThan(0); // once for the phone, once for the wide screen
    expect(screen.getAllByText('6 more keeps your 4-day streak').length).toBeGreaterThan(0);
    const skills = await screen.findByRole('region', { name: 'Skills by outcome' });
    // Can do first, then Practise, then Needs help.
    expect(within(skills).getAllByRole('listitem')[0]).toHaveTextContent('Can doLog each request as a ticket');
    expect(within(skills).getAllByRole('listitem')[1]).toHaveTextContent('Needs helpDiagnose faults in memory and power');
    expect(within(skills).getByText('1 of 2 outcomes')).toBeInTheDocument();
    expect(within(skills).getByRole('link', { name: 'Practise my weakest skill' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/b?run=practice');
    expect(screen.getByRole('link', { name: 'My skills passport' })).toHaveAttribute('href', '/learn/enrolments/e1/rewards');
    // The phone bar reads Home · Courses · Challenges · Me.
    const bar = screen.getAllByRole('navigation', { name: 'Main' }).at(-1)!;
    expect(within(bar).getAllByRole('link').map((a) => a.textContent)).toEqual(['Home', 'Courses', 'Challenges', 'Me']);
  });

  it('U5-1b: the top bar has the streak and the bell; the facilitator message shows in Coming up and opening the bell reads it', async () => {
    const calls = mockApi({
      '/learn/home': { data: home },
      '/learn/enrolments/e1/path': { data: { progress: 20, credits: { earned: 0, total: 5 }, units_done: 0, units: 1, next: null, stops: [unit] } },
      '/learn/messages': { data: { unread: 1, items: [{ id: 'm1', enrolment_id: 'e1', programme: 'Technical Support', from: 'Mr Moyo', body: 'Watch the ESD strap step again', at: '2027-02-10T09:00:00Z', read: false }] } },
      '/learn/messages/read': { data: { read: 1 } },
    }, session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.courses', 'learn.simulate', 'learn.progress') }));
    renderAt('/learn');
    expect(await screen.findByText('4-day streak')).toBeInTheDocument();
    const coming = await screen.findByRole('region', { name: 'Coming up' });
    expect(await within(coming).findByText('Message from Mr Moyo')).toBeInTheDocument();
    // The wide bar says My courses and My skills.
    const top = screen.getAllByRole('navigation', { name: 'Main' })[0]!;
    expect(within(top).getAllByRole('link').map((a) => a.textContent)).toEqual(['Home', 'My courses', 'Challenges', 'My skills']);
    fireEvent.click(screen.getByRole('button', { name: 'Messages, 1 new' }));
    expect(await screen.findByText('Messages from your facilitator')).toBeInTheDocument();
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/learn/messages/read') && (i as RequestInit | undefined)?.method === 'POST')).toBe(true));
  });
});
