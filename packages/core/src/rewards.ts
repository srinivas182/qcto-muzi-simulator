/**
 * Learner rewards (Sprint W3): the same rules as the server (App\Learning\Rewards), so a finished run can show its
 * stars straight away, even offline; XP, levels, streaks and badges come from the server once it syncs.
 */
export type LevelId = 'trainee' | 'apprentice' | 'technician' | 'senior' | 'pro';
export interface RewardLevel { id: LevelId; number: number; xp: number; next: number | null }
export interface RewardSummary {
  xp: number;
  level: RewardLevel;
  streak: { days: number; today: boolean };
  week: { done: number; goal: number };
  stars: { earned: number; max: number };
}
export type BadgeId = 'first_run' | 'three_stars' | 'first_time_fix' | 'real_job' | 'safety_first' | 'customer_champion' | 'streak_7' | 'job_ready';
export interface LearnRewards extends RewardSummary {
  simulators: Record<string, { stars: number; best: number; runs: number }> | [];
  badges: { id: BadgeId; earned: boolean }[];
}

/** Stars for one finished run: 1 finished, 2 passed, 3 passed with 90+ and no critical mistake. */
export function starsFor(completed: boolean, passed: boolean, score: number | null, critical: boolean): 0 | 1 | 2 | 3 {
  if (!completed) return 0;
  if (passed && !critical && (score ?? 0) >= 90) return 3;
  return passed ? 2 : 1;
}

/** How far through the current level, 0–1 (1 at the top level). */
export function levelProgress(xp: number, level: RewardLevel): number {
  if (level.next === null) return 1;
  return Math.max(0, Math.min(1, (xp - level.xp) / (level.next - level.xp)));
}
