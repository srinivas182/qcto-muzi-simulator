/** Sprint 9: consolidated performance reports. */
import type { BadgeId, RewardLevel } from './rewards';

export type SkillStatus = 'strong' | 'growing' | 'weak' | 'untried';
export interface LearnerReport {
  learner: { name: string; enrolment_id: string; cohort: string; programme: string; status: string; started_at: string | null; progress: number };
  /** The learner's other programmes (Varad, 2 Jan 2027: a report is for one programme). */
  other_programmes?: { enrolment_id: string; programme: string; cohort: string; tries: number; assessments: number }[];
  rewards: { xp: number; level: RewardLevel; stars: { earned: number; max: number }; streak: { days: number; today: boolean }; badges: { id: BadgeId; earned: boolean }[] };
  attendance: { rate: number | null; at_risk: boolean };
  simulators: { id: string; code: string; title: string; stars: number; best: number; runs: number }[];
  strengths: { outcome: string; ratio: number | null; status: SkillStatus; practise: string; text: string }[];
  next: { outcome: string; text: string; activity_id: string; title: string } | null;
  lessons: { done: number; of: number };
  tasks: { id: string; code: string; title: string; component: 'knowledge' | 'practical' | 'workplace'; kind: string; result: 'competent' | 'not_yet' | null; score: number | null; rounds: number }[];
  workplace: { days: number; confirmed_days: number; hours: number; confirmed_hours: number; min_days: number | null };
  readiness: {
    components: Record<'knowledge' | 'practical' | 'workplace', { done: boolean; tasks: number; competent: number; date: string | null }>;
    blockers: string[]; sor_ready: boolean; sor: { number: string; issued_on: string } | null; eisa_ready: boolean; qcto_missing: string[];
  };
}

export type PipelineStage = 'enrolled' | 'started' | 'practising' | 'job_ready' | 'competent' | 'sor';
export type RiskReason = 'quiet' | 'attendance' | 'stuck' | 'not_yet';
export interface Risk { reason: RiskReason; action: 'nudge' | 'call' | 'practise' | 'plan'; activity_id?: string; title?: string; detail?: number }
export interface HardStep {
  activity_id: string; code: string; title: string; step: string; prompt: string; outcome: string | null; reached: number; wrong: number; rate: number; common_wrong: string | null;
}
export interface ClassReport {
  cohort: { id: string; name: string };
  pipeline: { stage: PipelineStage; count: number }[];
  outcomes: { code: string; text: string; strong: number; weak: number; tried: number }[];
  learners: { enrolment_id: string; name: string; progress: number; level: number; stars: number; attendance: number | null; cells: (SkillStatus | 'none')[]; stage: PipelineStage; risks: Risk[] }[];
  hardest: HardStep[];
  /** phone: only on rows with a "call" action (Varad, 2 Jan 2027). */
  at_risk: { enrolment_id: string; name: string; risks: Risk[]; phone?: string | null }[];
  attendance: { average: number | null };
  /** W6.3: the learner whose simulator average rose most this week. */
  most_improved?: { enrolment_id: string; name: string | null; from: number; to: number; gain: number } | null;
}

/** Sprint 9.3: the provider's reports page. */
export interface ProviderReport {
  trends: { week: string; active: number; runs: number; passes: number; lessons: number; attendance: number | null; decisions: number; competent: number }[];
  classes: { id: string; name: string; programme: string; learners: number; progress: number; attendance: number | null; below_80: number; quiet: number }[];
  seats: { id: string; package: string; seats: number; used: number; ends_on: string | null; billing: string }[];
  programmes: { code: string; title: string; job_runs: number; job_pass_rate: number | null; decisions: number; competent_rate: number | null }[];
}
/** Sprint 9.3: HQ's reports (counts only). */
export interface HqReport {
  providers: { id: string; name: string; status: string; seats: number; used: number; active_week: number; last_activity: string | null; quiet: boolean }[];
  programmes: { code: string; title: string; simulators: number; runs: number; providers: number; pass_rate: number | null }[];
}
export interface HqSimulators {
  programme: { code: string; title: string };
  simulators: { id: string; code: string; title: string; runs: number; providers: number; pass_rate: number | null; average: number | null; hardest: HardStep | null }[];
}

/** U3-2: one simulator try, as the provider reports it. */
export interface TryRow {
  id: string; at: string | null; activity_id: string; title: string; family: string; level: number | null; unit: number; mode: 'practice' | 'job';
  seconds: number; limit_seconds: number | null; timed_out: boolean; away: number; score: number | null; passed: boolean; critical?: boolean; completed: boolean;
  criteria: { outcome: string; right: number; total: number }[];
}
/** U3-2: a learner's tries, topics, assessment attempts and the consolidated mark. */
export interface AttemptsReport {
  consolidated: { mark: number | null; topics: number; with_job: number };
  topics: { unit: number; title: string; practice: number; jobs: number; best_job: number | null; passed: boolean; avg_job?: number | null; first_job?: number | null; level?: number | null }[];
  /** U5-4a: outcomes right first time over every try, weakest first. */
  weak?: { outcome: string; right: number; total: number; percent: number }[];
  simulators: TryRow[];
  assessments: import('./path').CourseAssessmentAttempt[];
  mid: { best: number | null; tries: number; passed: boolean };
  final: { best: number | null; tries: number; passed: boolean };
}
/** U3-2: one row of the class marks book. */
export interface MarksRow {
  enrolment_id: string; name: string; consolidated: number | null; topics_passed: number; topics: number;
  practice_tries: number; job_tries: number; jobs_passed: number;
  mid: { best: number | null; tries: number; passed: boolean }; final: { best: number | null; tries: number; passed: boolean }; last_active: string | null;
}

/** U5-4b (preview T4): one class's consolidated marks over a date range. */
export interface ClassConsolidated {
  class: { id: string; name: string };
  rows: { enrolment_id: string; name: string; sim_tries: number; job_tries: number; jobs_passed: number; best_job: number | null; avg_job: number | null; level: number | null; seconds: number;
    mid: { best: number | null; tries: number; passed: boolean }; final: { best: number | null; tries: number; passed: boolean }; consolidated: number | null;
    status: 'ready' | 'on_track' | 'retake' | 'at_risk'; retake_on: string | null }[];
  totals: { learners: number; sim_tries: number; job_tries: number; jobs_passed: number; avg_job: number | null; mid_avg: number | null; final_passed: number; final_tried: number; seconds: number; consolidated: number | null };
  hardest: { activity_id: string; title: string; unit: number; level: number | null; tries: number; avg: number; critical: number; lost_on: string[] }[];
}
