export interface Branding {
  display_name: string;
  logo_url: string | null;
  primary: string;
  accent: string;
  nav: string;
  default_locale: string;
}

export interface PublicTenant {
  id: string;
  name: string;
  slug: string;
  status: string;
  branding: Branding;
  locales: Record<string, string>;
  /** Test servers only: every one-time code is this number (OTP_TEST_CODE); shown wherever a code is asked for. */
  otp_test_code?: string | null;
}

export interface User {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  locale: string | null;
  tenant_id: string | null;
  is_platform_staff: boolean;
  two_factor_enabled: boolean;
  consent_required: string[];
  /** The first-run tour was finished or skipped (remembered for the person, not the browser). */
  tour_done?: boolean;
}

export interface NavItem {
  id: string;
  section: string;
  label: string;
  icon: string;
  path: string;
}

export interface SupportInfo {
  id: string;
  staff_name: string;
  reason: string;
  expires_at: string;
}

export interface Session {
  area: 'platform' | 'tenant';
  user: User;
  permissions: string[];
  /** The person's role names, shown in the account menu (empty in a support view). */
  roles?: string[];
  navigation: NavItem[];
  /** Test servers only: one-time codes are fixed and not sent (banner for staff and HQ). */
  otp_test_mode?: boolean;
  /** SEC-1d: two-step sign-in, once HQ requires it (null in a support view). */
  two_step?: { required: boolean; set_up: boolean; deadline: string | null; blocked: boolean } | null;
  /** CS-2: the centres this staff member works in (for the centre picker; empty for learners). */
  centres?: { id: string; name: string }[];
  tenant: { id: string; name: string; slug: string; status?: ProviderStatus; on_hold?: boolean; branding: Branding } | null;
  support: SupportInfo | null;
  locales: Record<string, string>;
}

export interface Role {
  id: string;
  key: string;
  name: string;
  description: string | null;
  scope: 'platform' | 'tenant' | 'external';
  is_system: boolean;
  permissions: string[];
  permission_labels: string[];
  people: number;
}

export interface PermissionGroup {
  group: string;
  permissions: { key: string; label: string }[];
}

export interface RolePreview {
  role: string;
  permissions: string[];
  navigation: NavItem[];
}

export interface AuditEntry {
  id: string;
  tenant_id: string | null;
  actor_id: string | null;
  actor_name: string | null;
  support_session_id: string | null;
  action: string;
  subject_type: string | null;
  subject_id: string | null;
  changes: Record<string, unknown> | null;
  meta: Record<string, unknown> | null;
  ip_address: string | null;
  user_agent: string | null;
  created_at: string;
}

export interface CursorPage<T> {
  data: T[];
  next_cursor: string | null;
}

export interface SupportSessionRow {
  id: string;
  staff_name: string;
  reason: string;
  expires_at: string;
  ended_at: string | null;
  ended_by: string | null;
  active: boolean;
}

export interface ProgrammeSummary {
  code: string;
  /** 21 Dec 2026: for an academy, whether it holds seats for this programme (otherwise it is one it could add). */
  held?: boolean;
  prefix: string;
  title: string;
  family: string;
  summary: string | null;
  version: number | null;
  published_at: string | null;
  counts: { duty_areas: number; outcomes: number; evidence: number } | null;
  status?: string;
  draft?: { version: number; status: 'draft' | 'in_review' } | null;
  /** U7-0: the route to certification and who certifies it (HQ list only). */
  route?: ProgrammeRoute['route'];
  quality_body?: string | null;
}

/** U7-0: QCTO (Occupational Certificates, EISA) or legacy (unit standards, SETA verification), set by HQ. */
export interface ProgrammeRoute {
  route: 'qcto' | 'legacy' | null;
  quality_body: string | null;
  quality_partner: string | null;
  last_enrolment: string | null;
  confirmed: boolean;
  /** SF-4a-6: set from the curriculum, not yet changed by HQ */
  automatic?: boolean;
  suggested: { route: 'qcto' | 'legacy'; body: string | null; reason: string } | null;
}

export type EvidenceType = 'document' | 'photo' | 'observation' | 'sign_off' | 'feedback' | 'record';
export type QualificationKind = 'occupational' | 'legacy' | 'skills_programme' | 'related' | 'note';
export type VersionStatus = 'draft' | 'in_review' | 'published' | 'retired';

export interface OutcomeItem {
  code: string;
  statement: string;
  plain_words: string | null;
}

export interface EvidenceItem {
  id: string;
  description: string;
  type: EvidenceType;
  min_count: number;
}

export interface DutyAreaItem {
  number: number;
  title: string;
  outcomes: OutcomeItem[];
  evidence: EvidenceItem[];
}

export interface ProgrammeVersionContent {
  programme: { code: string; prefix: string; title: string; family: string };
  version: number;
  status: VersionStatus;
  summary: string;
  purpose: string;
  occupations: string[];
  workplace_requirements: string[];
  tools: string[];
  to_confirm: string[];
  source: { document?: string; publisher?: string; edition?: string; page?: number } | null;
  change_notes: string | null;
  published_at: string | null;
  qualifications: { kind: QualificationKind; saqa_id: string | null; title: string | null; nqf_level: number | null; credits: number | null; source_text: string }[];
  duty_areas: DutyAreaItem[];
  review?: {
    submitted_at: string | null;
    submitted_by: string | null;
    reviewed_at: string | null;
    reviewed_by: string | null;
    comment: string | null;
    published_by: string | null;
  };
}

export interface ProgrammeStudioData {
  /** pilot_live: the programme's content is live before the experts' review (they review afterwards). */
  programme: { code: string; prefix: string; title: string; family: string; status: string; pilot_live?: boolean; route?: ProgrammeRoute };
  versions: { version: number; status: VersionStatus; change_notes: string | null; published_at: string | null; created_at: string | null }[];
  current: ProgrammeVersionContent | null;
}

export interface VersionChange {
  area: 'overview' | 'duty_areas' | 'outcomes' | 'evidence';
  change: 'added' | 'removed' | 'changed';
  item: string;
  before?: string | null;
  after?: string | null;
}

export type CoverageChannel = 'simulator' | 'course';
export type CoverageStatus = 'planned' | 'in_production' | 'linked';

export interface CoverageScore {
  outcomes: number;
  ready: number;
  planned: number;
  readiness: number;
}

export interface ProgrammeCoverage {
  version: number | null;
  summary: CoverageScore;
  outcomes: Record<string, Partial<Record<CoverageChannel, { status: CoverageStatus; title: string | null }>>>;
}

export interface ProviderCheck {
  key: string;
  text: string;
  status: 'confirmed' | 'not_applicable' | null;
  note: string | null;
  answered_by: string | null;
  answered_at: string | null;
}

export interface ProviderLayer {
  checks: ProviderCheck[];
  checks_done: number;
  additions: {
    enabled: boolean;
    outcomes: { id: string; duty_area: number; code: string; statement: string; plain_words: string | null }[];
    evidence: { id: string; duty_area: number; description: string; type: EvidenceType; min_count: number | null }[];
  };
}

export type ProviderStatus = 'trial' | 'active' | 'suspended' | 'archived';

export interface AccreditationState {
  state: 'missing' | 'ok' | 'expiring' | 'expired';
  days_left: number | null;
}

export interface ProviderRow {
  id: string;
  name: string;
  slug: string;
  status: ProviderStatus;
  programme_additions: boolean;
  /** U7-6: HQ switched the apply-to-exit package on */
  apply_exit?: boolean;
  accreditation?: AccreditationState;
  created_at?: string | null;
}

export interface ProviderAddress {
  line1?: string | null;
  line2?: string | null;
  city?: string | null;
  province?: string | null;
  postal_code?: string | null;
}

export interface ProviderDetails extends ProviderRow {
  accreditation: AccreditationState;
  legal_name: string | null;
  registration_number: string | null;
  vat_number: string | null;
  accreditation_number: string | null;
  accreditation_expires_at: string | null;
  contact_email: string | null;
  contact_phone: string | null;
  billing_email: string | null;
  qcto_sdp_code: string | null;
  address: ProviderAddress;
  payment_terms: { mode: 'pay_first' | 'on_account'; days: number };
  status_reason: string | null;
  status_changed_at: string | null;
}

export interface ProviderForHq extends ProviderDetails {
  centres: number;
  people: { id: string; name: string; email: string | null; phone: string | null; status: string; roles: string[]; last_login_at: string | null }[];
  domains: { host: string; type: string; primary: boolean; verified: boolean }[];
  /** 21 Dec 2026: the academy's seats per programme (none = no programmes to teach), and its free trial. */
  seats?: { programme: string; code: string; centre: string | null; seats: number; status: string; ends_on: string | null }[];
  /** OPS-3: staff invitations not yet accepted (HQ can correct the address). */
  invited?: { id: string; name: string; email: string | null; role: string; expires_at: string; mail: { sent_at: string | null; failed_at: string | null; error: string | null } }[];
  on_trial?: boolean;
  renews_on?: string | null;
}

export interface ReferencePageSummary {
  slug: string;
  title: string;
  position: number;
}

export interface ReferencePageContent {
  slug: string;
  title: string;
  markdown: string;
  source: { document?: string; page?: number } | null;
}

export type InvoiceStatus = 'issued' | 'paid' | 'credited';

export interface InvoiceRow {
  id: string;
  number: string;
  kind: 'order' | 'monthly';
  issue_date: string;
  due_date: string;
  period_start: string | null;
  period_end: string | null;
  subtotal_cents: number;
  vat_rate: number;
  vat_cents: number;
  total_cents: number;
  paid_cents: number;
  balance_cents: number;
  status: InvoiceStatus;
  overdue_days: number;
  buyer_name: string | null;
  tenant_id: string;
  description: string;
  /** OB-4: the academy's latest proof of EFT payment and HQ's check of it. */
  proof?: { status: 'pending' | 'confirmed' | 'rejected'; paid_on: string; reference: string | null; note: string | null; uploaded_at: string } | null;
}

export interface InvoiceDetail extends InvoiceRow {
  lines: { description: string; quantity: number; unit_cents: number; amount_cents: number }[];
  seller: { name: string; vat_number: string | null; registration_number: string | null; email: string | null; phone: string | null; bank: { bank?: string; account_name?: string; account_number?: string; branch_code?: string; account_type?: string } };
  buyer: { name: string; trading_name?: string; vat_number: string | null; email: string | null };
  payments: { id: string; method: 'eft' | 'gateway'; gateway: string | null; amount_cents: number; reference: string | null; paid_on: string }[];
  credit_note: { number: string; reason: string; issue_date: string } | null;
}

export interface LicencePoolItem {
  id: string;
  package: { code: string; name: string; min_seats: number; includes_simulators: boolean; includes_courses: boolean };
  programme: { code: string; title: string; prefix: string };
  /** CP-1: the training centre whose classes use these seats (null: any centre) */
  centre?: { id: string; name: string } | null;
  billing: 'term' | 'monthly';
  term_months: number | null;
  unit_price_cents: number;
  seats: number;
  seats_used: number;
  seats_free: number;
  /** Holding a seat but not started yet; the seat comes back after 14 days. */
  seats_not_started: number;
  next_return_on: string | null;
  /** Seats given back by the no-show and early-withdrawal rules. */
  seats_returned: number;
  seats_next_month: number | null;
  starts_on: string | null;
  ends_on: string | null;
  days_left: number | null;
  cancel_at_period_end: boolean;
  status: 'pending' | 'active' | 'expired' | 'cancelled';
}

export interface LicenceAccount {
  blocked: boolean;
  open_invoices: number;
  owed_cents: number;
  overdue_cents: number;
  payment_terms: { mode: 'pay_first' | 'on_account'; days: number };
}

export interface BillingSettingsData {
  seller_name: string | null;
  registration_number: string | null;
  vat_number: string | null;
  address: ProviderAddress;
  email: string | null;
  phone: string | null;
  bank: { bank?: string | null; account_name?: string | null; account_number?: string | null; branch_code?: string | null; account_type?: string | null };
  vat_rate: number;
  invoice_prefix: string;
  credit_note_prefix: string;
  due_days: number;
  complete: boolean;
}

export interface BillingSummary {
  paid_this_month_cents: number;
  invoiced_this_month_cents: number;
  outstanding_cents: number;
  overdue_cents: number;
  monthly_recurring_cents: number;
  active_seats: number;
  seats_by_programme: { title: string; prefix: string; seats: number }[];
  blocked_providers: { id: string; name: string }[];
  proofs_to_check?: number;
}

export interface GatewaySetting {
  driver: string;
  label: string;
  enabled: boolean;
  mode: 'test' | 'live';
  display_order: number;
  complete: boolean;
  fields: { key: string; label: string; secret: boolean; set: boolean; hint: string | null }[];
  last_test: { at: string; ok: boolean | null; message: string | null } | null;
  notify_url: string;
}

export interface PaymentOption {
  driver: string;
  label: string;
  test_mode: boolean;
}
