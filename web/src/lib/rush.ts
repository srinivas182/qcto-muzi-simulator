import type { LearnActivity } from '@simuwork/core';

/**
 * Rush hour (W5.3): three jobs back to back on one clock. Pure rules here; the page plays them.
 */
export const RUSH_JOBS = 3;
export const RUSH_PASS = 70;

/** The programme's shortest published simulators (fast jobs suit a rush), up to three. */
export function pickRushJobs(activities: LearnActivity[]): LearnActivity[] {
  return activities.filter((a) => a.kind === 'scenario').sort((a, b) => a.minutes - b.minutes || a.code.localeCompare(b.code)).slice(0, RUSH_JOBS);
}

/** One shared clock: 60% of the jobs' usual minutes, in seconds. */
export const rushSeconds = (jobs: { minutes: number }[]): number => Math.max(120, Math.round(jobs.reduce((n, j) => n + j.minutes, 0) * 60 * 0.6));

/**
 * Each job's score times the combo (which grows with every job finished at 70% or more, and resets on a miss),
 * plus the seconds left when all three are done.
 */
export function rushScore(results: { score: number; completed: boolean }[], spareSeconds: number): { total: number; combo: number; best: number } {
  let combo = 1;
  let best = 1;
  let total = 0;
  for (const r of results) {
    total += Math.round(r.score * combo);
    if (r.completed && r.score >= RUSH_PASS) { combo += 1; best = Math.max(best, combo); } else combo = 1;
  }
  const allDone = results.length > 0 && results.every((r) => r.completed);
  return { total: total + (allDone ? Math.max(0, spareSeconds) : 0), combo, best };
}

const key = (eid: string) => `sw.rush.${eid}`;
export const rushBest = (eid: string): number | null => { try { const v = localStorage.getItem(key(eid)); return v === null ? null : Number(v); } catch { return null; } };
export const saveRushBest = (eid: string, score: number) => { try { localStorage.setItem(key(eid), String(score)); } catch { /* this visit only */ } };
