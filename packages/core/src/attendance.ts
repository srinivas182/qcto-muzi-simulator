/** Sprint 8: attendance registers and check-in. */
export type AttendanceStatus = 'present' | 'late' | 'absent';
export type AttendanceFlag = 'outside' | 'no_location' | 'offline' | 'not_registered' | 'same_phone' | 'missed_check' | 'left_early';
export type AttendanceMethod = 'phone' | 'code' | 'manual';
/** 5c-4: a learner's check-in phone. */
export interface AttendancePhone { id: string; label: string | null; status: 'pending' | 'active' | 'declined' | 'revoked'; at: string }

export interface AttendanceRow {
  enrolment_id: string; name: string; status: AttendanceStatus | 'waiting'; flags: AttendanceFlag[]; source: 'learner' | 'manual' | null;
  checked_in_at: string | null; distance_m: number | null; reason: string | null; mark_id: string | null; selfie: boolean;
  /** 5c-4: how they checked in, when they left, "still here" checks missed, and their check-in phone. */
  method?: AttendanceMethod | null; checked_out_at?: string | null; missed?: number; phone?: 'active' | 'pending' | null;
  phone_request?: { id: string; label: string | null; at: string; replaces: boolean } | null;
  /** PUSH-1: notifications on, and how the learner was reached for the latest check. */
  notifications?: boolean; reached?: ('push' | 'whatsapp' | 'sms')[];
  /** HELP-1: an open "I need help" and how often the learner asked in this class. */
  help?: { at: string; note: string | null } | null; help_count?: number;
}
export interface AttendanceRegister {
  id: string; cohort: { id: string; name: string }; title: string | null; place: 'centre' | 'online'; starts_at: string; ends_at: string;
  grace_minutes: number; closed: boolean; auto_closed?: boolean; closed_at?: string | null; counts: Record<AttendanceStatus | 'waiting' | 'flagged', number>; rows: AttendanceRow[];
  /** The code on screen now (open registers only). */
  now?: { code: string; qr: string; seconds_left: number } | null;
  /** 5c-4 */
  headcount?: number | null; headcount_at?: string | null; over_headcount?: boolean; ping?: { until: string; answered: number } | null; pings?: number;
  opener_distance_m?: number | null; opener_located?: boolean; phone_requests?: number; phones?: number;
  /** PUSH-1 */
  still_here_fallback?: boolean; notifications_ready?: boolean;
}
/** 5c-4: the class's learners and their check-in phones. */
export interface CohortPhone { enrolment_id: string; name: string; active: AttendancePhone | null; pending: AttendancePhone | null; pending_same_as?: string | null } // pending_same_as: OB-17
/** 5c-4: the public door page's view of one register for this phone. */
export interface AttendChallenge { nonce: string; checked_in: boolean; checked_out: boolean; ping: { id: string; until: string } | null; answered: boolean; closed: boolean; help?: { at: string; note: string | null } | null }
export interface AttendanceToday { sessions: AttendanceRegister[]; cohorts: { id: string; name: string }[] }
export interface MyAttendance {
  rate: number | null;
  /** The provider asks for a selfie at check-in (on by default). */
  selfie_required?: boolean;
  sessions: { id: string; title: string | null; starts_at: string; open: boolean; status: AttendanceStatus | null }[];
}
export interface AttendanceCheckIn {
  client_id: string; enrolment_id?: string; code: string; session_id?: string | null; at?: string; offline?: boolean;
  latitude?: number | null; longitude?: number | null; accuracy_m?: number | null; consent?: boolean;
}

/**
 * What the class screen's QR code holds. The web shows a link (`…/attend?s=<session>&c=<code>`; 5c-4: the door page,
 * where a registered phone checks in without signing in), so a phone's own camera opens it; older screens showed
 * `…/learn/check-in?s=…&c=…`; the app also reads the plain form `simuwork:attend:<session>:<code>`.
 */
export function parseAttendanceQr(text: string): { session_id: string; code: string } | null {
  const plain = /^simuwork:attend:([0-9a-f-]{36}):(\d{6})$/i.exec(text.trim());
  if (plain) return { session_id: plain[1]!, code: plain[2]! };
  const link = /\/(?:learn\/check-in|attend)\?s=([0-9a-f-]{36})&c=(\d{6})/i.exec(text);
  return link ? { session_id: link[1]!, code: link[2]! } : null;
}

export const attendanceLink = (origin: string, session: string, code: string) => `${origin}/attend?s=${session}&c=${code}`;

/** Attended sessions in a row, newest first, ignoring sessions still open (the attendance streak). */
export function attendanceStreak(sessions: MyAttendance['sessions']): number {
  let n = 0;
  for (const s of sessions) {
    if (s.open && s.status === null) continue;
    if (s.status === 'present' || s.status === 'late') n++;
    else break;
  }
  return n;
}

/** Below this attendance (%), a learner is at risk (most SETA funding agreements require 80%). */
export const ATTENDANCE_AT_RISK = 80;

/** The staff app's home (GET /staff/today, Sprint 8.4): only the parts this person's role can use. */
export interface StaffTodayData {
  registers?: Omit<AttendanceRegister, 'rows'>[];
  classes?: { id: string; name: string }[];
  mentor_days?: number;
  assess?: { runs: number; observe: number; mark: number; next: import('./assessment').QueueRun[] };
  moderation?: { open: number; next: { id: string; reason: string; learner: string; at: string }[] };
  numbers?: { learners: number; attendance_week: number | null; at_risk: number; runs_week: number };
  /** U3-1: what needs this person today, each with where to go or what one click does. */
  needs?: { id: 'quiet' | 'registers' | 'judge' | 'assessments' | 'workplace' | 'seats_ending' | 'seats_free'; count: number; to: string; action: 'nudge' | null }[];
  /** U3-1: learners in a lesson or simulator right now (first names). */
  live?: { count: number; people: { enrolment_id?: string; name: string; activity: string; mode: string; minutes: number; left?: number | null }[] };
  /** U5-2 (preview T1): the provider board: headline numbers, per-learner cases, and my classes. */
  board?: ProviderBoard;
  /** U3-1: seats in use across the academy's active licences (managers). */
  seats?: { used: number; total: number; ending_soon: number };
}

/** U5-2: the provider home (preview T1). */
export interface ProviderBoard {
  kpis: { learners: number; active_week: number; jobs_passed: number; jobs_week: number; mid_avg: number | null; mid_pass: number; ready_final: number };
  cases: { kind: 'safety' | 'stuck' | 'retake'; enrolment_id: string; learner: string; activity_id: string | null; activity: string | null; attempt_id: string | null; score: number | null; tries: number | null; stage?: 'mid' | 'final'; at: string | null }[];
  classes: { id: string; name: string; programme: string; learners: number; progress: number; jobs_passed: number; mid_avg: number | null; final_passed: number }[];
}

/** PE-1a: practical evidence from the live class (the Practical tab of a register). */
export type PracticalStatus = 'done' | 'done_with_help' | 'not_yet' | 'not_today' | 'note';
export interface PracticalRecordRow {
  id: string; status: PracticalStatus | 'withdrawn'; note: string | null; try: number; flags: string[]; task_id: string | null;
  checklist: boolean[] | null; photo_ids: string[]; by: string | null; at: string; where: string; withdrawn_reason: string | null;
  replies?: PracticalReplyRow[];
}
export interface PracticalBoard {
  session: { id: string; class: string; title: string | null; starts_at: string; ends_at: string; place: 'centre' | 'online'; open: boolean };
  task_id: string | null;
  /** PE-2b: `academy` items are the academy's own, on top of the curriculum's `items` (ticked after them). */
  tasks: { id: string; code: string; title: string; items: string[]; academy?: { id: string; item: string; by: string | null; mine: boolean }[];
    /** PE-2c: the academy's own task, its module, the centre it came from, and whether this person may change it. */
    own?: boolean; module?: string | null; centre?: string | null; editable?: boolean; used?: boolean }[];
  /** PE-2c: the programme's modules or duty areas, to file an academy task under. */
  modules?: string[];
  learners: { enrolment_id: string; name: string; present: 'checked_in' | 'by_hand' | null; records: PracticalRecordRow[]; mark_id?: string | null; help?: { at: string; note: string | null } | null }[];
  photos: { id: string; flags: string[]; at: string; url: string }[];
  /** PE-1b: live simulators that practise today's task, and how many learners each was sent to. */
  practice?: { id: string; code: string; title: string; sent: number }[];
  not_there_yet?: number;
  /** On the class list but not here today (Varad, 28 Dec 2026). */
  absent?: number;
}
export interface PracticeSent { id: string; enrolment_id: string; activity_id: string; title: string; by: string | null; at: string }
export interface PracticalPatternsData { days: number; staff: { name: string; records: number; flagged: number; flags: Record<string, number> }[] }

/** PE-1b: the learner's practical work from class, with their replies. */
export interface PracticalReplyRow { id: string; author: 'learner' | 'staff'; name: string | null; body: string; not_right: boolean; photo: boolean; at: string }
export interface MyPracticalRecord {
  id: string; status: PracticalStatus; note: string | null; try: number; by: string | null; at: string;
  task: { code: string; title: string } | null; class: string | null; session_title: string | null; session_at: string | null;
  photo_ids: string[]; not_right: boolean; replies: PracticalReplyRow[];
  decision?: { result: 'competent' | 'not_yet'; feedback: string | null; by: string | null; at: string } | null;
}

/** PE-1b: the assessor's class review of practical work from class. */
export interface PracticalReviewGroup {
  session: { id: string; class: string; title: string | null; starts_at: string };
  records: {
    id: string; enrolment_id: string; learner: string; status: 'done' | 'done_with_help'; try: number;
    task: { id: string; code: string; title: string; items: string[] }; checklist: boolean[] | null; note: string | null; flags: string[];
    photo_ids: string[]; by: string | null; where: string; replies: number; may_sign: boolean;
  }[];
}
export interface PracticalSettingsData {
  who: 'permission' | 'roles' | 'people'; role_keys: string[]; user_ids: string[]; recorder_may_sign: boolean; photo_years: number;
  staff: { id: string; name: string; roles: string[] }[]; roles: { key: string; name: string }[];
}
