/** Sprint 9: consolidated performance reports. */
import type { BadgeId, RewardLevel } from './rewards';

export type SkillStatus = 'strong' | 'growing' | 'weak' | 'untried';
export interface LearnerReport {
  learner: { name: string; enrolment_id: string; cohort: string; programme: string; status: string; started_at: string | null; progress: number };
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
  at_risk: { enrolment_id: string; name: string; risks: Risk[] }[];
  attendance: { average: number | null };
}
