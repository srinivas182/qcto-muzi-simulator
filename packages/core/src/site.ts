/** Sprint 10: a provider's public website (the builder's draft) and the applications it collects. */
/** WT-1: the photo-led designs (jacaranda, editorial, vivid, corporate, night); the older three stay for academies that chose them. */
export type SiteLayout = 'bold' | 'clean' | 'warm' | 'jacaranda' | 'editorial' | 'vivid' | 'corporate' | 'night';

/** WT-3: the home page sections of the photo-led designs, in their starting order, and the photos an academy can replace. */
export const SITE_SECTIONS = ['doors', 'results', 'programmes', 'openings', 'why', 'employers', 'funding', 'graduates', 'path', 'questions'] as const;
export type SiteSectionKey = (typeof SITE_SECTIONS)[number];
export const SITE_PHOTO_SLOTS = ['door_learners', 'door_employers', 'why', 'employers', 'graduates', 'about'] as const;
export type SitePhotoSlot = (typeof SITE_PHOTO_SLOTS)[number];

export interface SiteProgramme { code: string; pitch: string; cost: string; intake: string; requirements: string }

export interface SiteDraft {
  enabled: boolean;
  layout: SiteLayout;
  /** WT-1: facts only the academy knows, shown once filled in. */
  trust?: { accreditation: string; setas: string; bbbee: string };
  /** WT-3: empty means the design's starting order with every section shown. */
  sections?: { key: SiteSectionKey; on: boolean }[];
  photos?: Partial<Record<SitePhotoSlot, string>>;
  employers?: { headline: string; text: string; points: string[] };
  about?: { headline: string; text: string };
  hero: { headline: string; subline: string; image_url: string | null };
  why: { title: string; text: string }[];
  programmes: SiteProgramme[];
  faqs: { q: string; a: string }[];
  contact: { phone: string; email: string; whatsapp: string; address: string; hours: string };
  show_stats: boolean;
  show_simulators: boolean;
  /** W6.2: visitors may try one simulator without signing up. */
  /** `code`: the featured taster on /try; `per`: the academy's pick for each programme's guided taster (W8). */
  taster?: { enabled: boolean; code: string | null; per?: Record<string, string> };
}

export interface SiteEditor {
  draft: SiteDraft;
  published: boolean;
  published_at: string | null;
  changed: boolean;
  offered: { code: string; title: string }[];
  centres: { id: string; name: string }[];
  tasters?: { code: string; title: string; programme: string; programme_code?: string; minutes: number }[];
}

export type ApplicationStatus = 'new' | 'contacted' | 'accepted' | 'waitlist' | 'declined';

export const APPLICATION_STATUSES: ApplicationStatus[] = ['new', 'contacted', 'accepted', 'waitlist', 'declined'];

export interface SiteApplication {
  id: string;
  /** 20 Dec 2026: the reference the applicant was given. */
  ref?: string;
  status: ApplicationStatus;
  first_names: string;
  surname: string;
  id_type: 'sa_id' | 'passport';
  id_last4: string;
  phone: string;
  email: string | null;
  programme: { code: string; title: string };
  centre: string | null;
  start: string | null;
  highest_grade: string | null;
  heard_from: string | null;
  locale: string;
  note: string | null;
  learner_id: string | null;
  created_at: string;
  /** U7-3a: what the provider can rely on: ID read from its photo, names match, certified copy age, already a learner. */
  checks?: { id_read?: boolean; names_match?: boolean; certified?: 'ok' | 'warn'; existing_learner?: boolean };
  has_id_document?: boolean;
  has_certified_copy?: boolean;
  /** 20 Dec 2026: the ID file is also the certified copy (one file); an optional CV. */
  certified_same?: boolean;
  has_cv?: boolean;
  certified_on?: string | null;
  /** U7-3b: the latest interview. */
  interview?: { status: 'invited' | 'booked' | 'done'; outcome: string | null; company: string | null; starts_at: string | null; screening: string | null;
    /** OB-5: interviewers' notes and the average 1-5 score */
    id?: string; notes?: { id: string; by: string | null; company: string | null; body: string | null; scores: Record<string, number> | null; shared: boolean; mine: boolean; at: string }[]; average?: number | null } | null;
  /** OB-7: the learnership opening it came through, and whether the applicant agreed to share the CV with the host company. */
  opening?: { id: string; title: string; project: string | null } | null;
  cv_shared?: boolean;
}

/** OB-7: a learnership opening with its own page and apply link. */
export interface Opening {
  id: string; slug: string; title: string; summary: string | null; requirements: string | null; seats: number | null; closes_on: string | null;
  status: 'draft' | 'open' | 'closed'; taking: boolean; programme: { code: string; title: string };
  project: { id: string; name: string; seta: string; type: string } | null; company: { id: string; name: string } | null; centre: { id: string; name: string } | null;
  applications: number; new: number; cv_shared: number; path: string; apply_path: string;
}
export interface OpeningProject { id: string; name: string; seta: string; type: string; programme_ids: string[]; allowance_cents: number | null; companies: { id: string; name: string }[] }

export interface ApplicationsPage {
  data: SiteApplication[];
  counts: Record<ApplicationStatus, number>;
  classes: { id: string; name: string; programme: string; starts_on: string }[];
  /** OB-7 */
  openings?: { id: string; title: string; status: Opening['status'] }[];
}

/** wa.me wants the number in international form without "+" or spaces. */
export const whatsappLink = (phone: string, text = ''): string => {
  let d = phone.replace(/\D/g, '');
  if (d.startsWith('0')) d = '27' + d.slice(1);
  else if (d.length === 9 && !phone.trim().startsWith('+')) d = '27' + d; // 20 Dec 2026: typed without its 0
  return `https://wa.me/${d}${text ? `?text=${encodeURIComponent(text)}` : ''}`;
};
