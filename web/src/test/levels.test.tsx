import { screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { challenges, familyPicks, topicSteps, type LearnActivity, type PathUnit } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const sim = (id: string, difficulty: LearnActivity['difficulty'], over: Partial<LearnActivity> = {}): LearnActivity => ({
  id, kind: 'scenario', code: id, title: `Job ${id}`, summary: null, minutes: 10, required: true, content_version: 1, outcomes: [], status: 'new', best_score: null, attempts: 0,
  family: 'Boot faults', difficulty, practice: null, job: null, ...over,
});

describe('U2-1 scenario pools and levels', () => {
  it('guided, practice and real job are different scenarios, easiest first, and never a repeat while unseen ones are left', () => {
    const pool = [sim('a', 'tough'), sim('b', 'easy'), sim('c', 'easy'), sim('d', 'medium')];
    const first = familyPicks('e1', pool);
    expect(new Set([first.guided.id, first.practice.id, first.job.id]).size).toBe(3);
    expect([first.job, first.practice].every((m) => m.difficulty === 'easy')).toBe(true); // easiest first, no jumping to L3
    // After practising and passing a job on two of them, the picks move on to scenarios not yet done.
    const later = pool.map((m) => (m.id === first.practice.id ? { ...m, practice: { best: 90, passed: true } } : m.id === first.job.id ? { ...m, job: { best: 85, passed: true, passed_at: '2027-02-01T10:00:00Z' } } : m));
    const next = familyPicks('e1', later);
    expect(next.practice.id).not.toBe(first.practice.id);
    expect(next.job.id).not.toBe(first.job.id);
  });

  it('a new, harder challenge opens three days after a real job is passed', () => {
    const pool = [sim('b', 'easy', { job: { best: 80, passed: true, passed_at: '2027-02-01T10:00:00Z' } }), sim('d', 'medium'), sim('a', 'tough')];
    const [c] = challenges(pool, new Date('2027-02-03T10:00:00Z'));
    expect(c).toMatchObject({ family: 'Boot faults', level: 2, open: false, opens_at: '2027-02-04T10:00:00.000Z' });
    expect(c!.activity.id).toBe('d');
    expect(challenges(pool, new Date('2027-02-04T10:00:01Z'))[0]!.open).toBe(true);
    expect(challenges([sim('x', 'easy')])).toEqual([]); // nothing passed yet: no challenge
  });

  it('the topic outline shows each simulator step with its level, and the course shows the open challenge', async () => {
    const unit: PathUnit = { type: 'unit', number: 1, title: 'Boot faults', credits: 5, outcomes: 1, lessons: [], check: null, minutes: 30, done: false, started: true, percent: 40,
      simulators: [sim('b', 'easy', { practice: { best: 90, passed: true }, job: { best: 80, passed: true, passed_at: new Date(Date.now() - 4 * 86_400_000).toISOString() } }), sim('d', 'medium'), sim('a', 'tough')] };
    const steps = topicSteps('e1', unit, new Set());
    // Passed an L1 job: the next real job is L2 (one level up), and all three modes are different scenarios.
    expect(steps.find((s) => s.kind === 'job')).toMatchObject({ activity: 'd', level: 2 });
    expect(new Set(steps.map((s) => s.activity)).size).toBe(3);
    mockApi({ '/learn/enrolments/e1/path': { data: { progress: 40, credits: { earned: 0, total: 5 }, units_done: 0, units: 1, next: null, stops: [unit] } } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1');
    expect(await screen.findByText((_, el) => el?.tagName === 'P' && el.textContent === 'New challenge unlocked · Level 2')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Take the challenge' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/d?run=job');
    expect(await screen.findByText('New challenge unlocked: level 2.')).toBeInTheDocument(); // the one-time pop-up
  });
});
