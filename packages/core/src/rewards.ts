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
  /** U1-3: steps finished today against the daily goal. */
  today?: { done: number; goal: number; minutes?: number; goal_minutes?: number; week?: boolean[] };
  stars: { earned: number; max: number };
}
export type BadgeId = 'first_run' | 'three_stars' | 'first_time_fix' | 'real_job' | 'safety_first' | 'customer_champion' | 'streak_7' | 'job_ready' | 'always_there';
export interface LearnRewards extends RewardSummary {
  simulators: Record<string, { stars: number; best: number; runs: number }> | [];
  badges: { id: BadgeId; earned: boolean }[];
  /** Per outcome: how cleanly its steps went lately, and the simulator that trains it most (W3.4). */
  strengths: { outcome: string; text: string; ratio: number | null; status: 'strong' | 'growing' | 'weak' | 'untried'; practise: string }[];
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

/**
 * The expert's moves for a run (W3.4): what an expert does at each step, as simulator actions, so the app can
 * replay it in the scene. A place step is two taps (pick up, put down); a choice is the right answer.
 */
export function expertMoves(steps: { type: string; target?: string; slot?: string; answer?: number; answers?: string[] }[]): ({ type: 'tap'; object: string } | { type: 'choose'; index: number } | { type: 'type'; object: string; text: string })[][] {
  return steps.map((st) => {
    if (st.type === 'choose') return [{ type: 'choose', index: st.answer ?? 0 }];
    if (st.type === 'place') return [{ type: 'tap', object: st.target ?? '' }, { type: 'tap', object: st.slot ?? '' }];
    if (st.type === 'type') return [{ type: 'type', object: st.target ?? '', text: st.answers?.[0] ?? '' }];
    return [{ type: 'tap', object: st.target ?? '' }];
  });
}

/** U5-1b: facilitator messages to the learner (the bell and Coming up). */
export interface LearnMessages {
  unread: number;
  items: { id: string; enrolment_id: string; programme: string; from: string | null; body: string; at: string; read: boolean; kind?: string | null }[];
}
