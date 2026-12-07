import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import type { LearnActivity, LearnScenario } from '@simuwork/core';
import { pickRushJobs, rushScore, rushSeconds } from '../lib/rush';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const act = (id: string, minutes: number, kind: 'scenario' | 'lesson' = 'scenario'): LearnActivity => ({
  id, kind, code: id.toUpperCase(), title: `Job ${id}`, summary: null, minutes, required: true, content_version: 1, outcomes: [], status: 'new', best_score: null, attempts: 0,
});
const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };
const job = (id: string, title: string, right: string): LearnScenario => ({
  id, code: id, title, summary: null, minutes: 4, content_version: 1, locale: 'en', lessons: {}, results: { practice: null, job: null },
  content: { scene: 'phone-call', pass_mark: 70, variants: [], job: { minutes: 4, customer: 'A customer' },
    steps: [{ ...base, id: 'greet', type: 'choose', prompt: 'Answer the call.', options: [right, 'What?'], answer: 0, line: 'Hello?' }] },
});

describe('rush hour rules (W5.3)', () => {
  it('picks the three shortest simulators and sets one shared clock', () => {
    const jobs = pickRushJobs([act('a', 10), act('l', 2, 'lesson'), act('b', 5), act('c', 6), act('d', 8)]);
    expect(jobs.map((j) => j.id)).toEqual(['b', 'c', 'd']);
    expect(rushSeconds(jobs)).toBe(684); // 19 minutes × 60% = 11:24
  });

  it('builds a combo for every job done well, resets on a miss, and adds spare seconds only when all are done', () => {
    expect(rushScore([{ score: 100, completed: true }, { score: 90, completed: true }, { score: 80, completed: true }], 30)).toEqual({ total: 100 + 180 + 240 + 30, combo: 4, best: 4 });
    expect(rushScore([{ score: 100, completed: true }, { score: 50, completed: true }, { score: 80, completed: true }], 30).total).toBe(100 + 100 + 80 + 30);
    expect(rushScore([{ score: 100, completed: true }, { score: 0, completed: false }], 99).total).toBe(100);
  });
});

describe('rush hour page (W5.3)', () => {
  it('plays the jobs back to back on one clock and shows the score and a personal best', async () => {
    const sync = (init?: RequestInit) => ({ data: { accepted: JSON.parse(String(init?.body)).attempts.map((a: { client_id: string }) => a.client_id), rejected: [], progress: {} } });
    mockApi({
      '/learn/enrolments/e1/activities': { data: { progress: 10, activities: [act('j1', 4), act('j2', 4)] } },
      '/learn/enrolments/e1/scenarios/j1': { data: job('j1', 'The printer call', 'Good morning, service desk') },
      '/learn/enrolments/e1/scenarios/j2': { data: job('j2', 'The password call', 'Good afternoon, how can I help') },
      '/learn/attempts/sync': sync, '/learn/enrolments/e1/rewards': { data: null },
    }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/rush');
    fireEvent.click(await screen.findByRole('button', { name: 'Start rush hour' }));
    expect(await screen.findByText('Job 1 of 2')).toBeInTheDocument();
    expect(screen.getByText(/left$/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Good morning, service desk' }));
    expect(await screen.findByText('Job 2 of 2')).toBeInTheDocument();
    expect(screen.getByText('Combo ×2')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Good afternoon, how can I help' }));
    expect(await screen.findByText('Rush hour over')).toBeInTheDocument();
    expect(screen.getByText('Personal best!')).toBeInTheDocument();
    await waitFor(() => expect(localStorage.getItem('sw.rush.e1')).not.toBeNull());
    expect(Number(localStorage.getItem('sw.rush.e1'))).toBeGreaterThan(300); // 100 + 200 + spare seconds
  });
});
