/**
 * The web app loads each non-English language in two parts, so a learner on a cheap phone downloads only what
 * learner screens use. Keys whose first segment is listed here are in the "learner" part (shared shell,
 * sign-in, learner home, joining a class, the learner's own QCTO details); HQ's content studios are "hq"
 * (only HQ staff download them); everything else is "staff".
 * English ships whole with the app. The source stays one file per language (translators and the mobile app
 * see no change); the split happens when the web app is built.
 */
export const LEARNER_PREFIXES = ['common', 'sl', 'ob8', 'nav', 'auth', 'm', 'home', 'lh', 'shell', 'palette', 'section', 'hold', 'lv', 'lp', 'jr', 'off', 'as', 'rw', 'ck', 'rep', 'ex', 'av', 'fc', 'rc', 'rush', 'tour', 'ask', 'lsec', 'lh2', 'cp', 'lh3', 'lq', 'lh4', 'ind'] as const;

/**
 * OB-5c (20 Dec 2026): joining, consent and the person's own account and sign-in settings ("account"). Loaded for
 * everyone with the learner and play parts; split off because the learner part reached 14.4 KB.
 */
export const ACCOUNT_PREFIXES = ['join', 'consent', 'acct', 'qd', 'wal', 'nr', 'ph', 'ob6', 'nph', 'lat', 'pn', 'hlp'] as const; // 'nph' (SEC-1d): a learner's check on a new phone, web and app // 'ob6' (OB-6): the learning journey's plain words // 'ph' (5c-4): the check-in phone and the door page // 'qd' (5c-2): the learner's QCTO details

/**
 * W10: the simulator itself, its replay and the website taster ("play"). Loaded with the learner part for everyone
 * (a learner and a website visitor both play), kept apart so neither file grows past its 15 KB budget.
 */
export const PLAY_PREFIXES = ['sim', 'gl', 'rp', 'try', 'pth', 'code', 'pc', 'ca', 'rv2'] as const; // 'iv', 'sg' moved to the site part (PE-1a): the first load reached 170 KB // 'wal' moved to the account part (5c-3) // 'iv' (U7-3b): an applicant's interview page (public) // 'rv2' (U5-4c): review mode // 'ca' (U2-2): the mid-course and final assessments // 'pc' (U1-2): the public phone check page

/** Course Studio, Lesson Studio, Scenario Studio and the assessment plan: used only by HQ. */
export const HQ_PREFIXES = ['cs', 'ls', 'ss', 'ap', 'pb', 'rq', 'set', 'hr', 'hs', 'bd', 'pt', 'tph', 'svr', 'hqt', 'cw', 'st', 'r2', 'sc3', 'hsec'] as const; // 'sc3' (SC-3): the Studio's publish check

/** P2b-2: the coding job form in Scenario Studio (and V-1..3: classroom videos, 'cv'). Loaded with the HQ part, kept apart so neither file passes 15 KB. */
export const HQ_CODE_PREFIXES = ['cj', 'cv', 'rd', 'tpx', 'dif', 'hp', 'bq', 'rt', 'pl', 'su', 'pilot', 'launch', 'pstat', 'ust', 'adr'] as const; // 'pilot', 'launch', 'pstat', 'ust', 'adr' moved from the HQ part (OPS-1), which reached 15.2 KB // 'su' (CP-3): HQ's sign-ups // 'pl' (CP-2): HQ's price list // 'rd' (U4-1): readiness; 'bq' (U6): build controls and the import plan

/**
 * Quality assurance (Sprint 5.4): the assessor workspace, workplace placements, moderation and results; and the
 * website builder and applications inbox (Sprint 10). Loaded with the staff part (both are for provider staff);
 * kept apart so neither file grows past its 15 KB budget.
 */
export const QA_PREFIXES = ['prt', 'prv', 'prs', 'rv', 'ad', 'wp', 'mo', 'sr', 'sa', 'cr', 'pr', 'ptr', 'tpa', 'cpth', 'mc', 'r1', 'mb', 'pv', 'lr', 'rb', 'team', 'cen', 'pop', 'ivs', 'cls', 'chk', 'acs', 'shl'] as const; // 'prv' (PE-1b): the assessor's class review of practical work // 'opn' (OB-7): learnership openings // 'cls' (5c-4): the class page's sections // 'lgl' (OB-5b): the academy's terms and POPIA notice // 'ivs' (OB-5): moved from the flow part, which reached 14.7 KB // 'team', 'cen' (20 Dec 2026): moved from the flow part, which reached 15 KB // 'mb' (U3-2): tries, assessment attempts and the marks book

/**
 * U7 (apply to exit): document templates ('dt'), SETA projects ('pj') and contracting companies ('cmp'), and the
 * steps that follow. Loaded with the staff part (provider staff, HQ and company contacts), kept apart so no file
 * passes its 15 KB budget.
 */
export const FLOW_PREFIXES = ['atp', 'dt', 'pj', 'cmp', 'ctr', 'mcv', 'stp', 'prp', 'ext', 'a2e', 'onb', 'plan', 'lhd', 'vfy', 'mst', 'vr', 'sgt', 'mict', 'vdoc', 'mpk', 'pdf'] as const; // 'onb' (CP-3): the public set-up wizard (it calls needStaff)

/**
 * WT-1 (21 Dec 2026): the academy website builder ('wb'), applications ('apl'), learnership openings ('opn') and the
 * academy's legal pages ('lgl'). Loaded with the staff part; moved out of the QA part, which reached its 15 KB budget.
 */
export const SITE_PREFIXES = ['wb', 'wd', 'apl', 'opn', 'lgl', 'pck', 'lrn', 'tst', 'sec', 'iv', 'sg'] as const; // 'lrn', 'tst', 'sec' moved from the staff part (OB-13), which reached 15.0 KB // 'pck' (OPS-2): phone numbers to fix // 'wd' (WT-2): choosing the website design at sign-up

/**
 * U2-4c: the Technical Support simulator desks (command prompt, network builder, Windows, help desk): loaded with the
 * desk. PE-1b: also the learner's practical work page ('lpw'), loaded with that page (kept out of the first load).
 */
export const SIMS_PREFIXES = ['tsd', 'lpw'] as const;

export type LocalePart = 'learner' | 'account' | 'play' | 'staff' | 'qa' | 'site' | 'flow' | 'hq' | 'hqcode' | 'sims';
export const LOCALE_PARTS: LocalePart[] = ['learner', 'account', 'play', 'staff', 'qa', 'site', 'flow', 'hq', 'hqcode', 'sims'];

/** Menu sections only staff see; their labels are not needed on a learner's first load. */
const STAFF_NAV = ['hq', 'admin', 'teach', 'qa', 'review', 'moderate', 'mentor', 'company', 'assess'];

export const partOf = (key: string): LocalePart => {
  const head = key.split('.')[0] ?? '';
  // 28 Dec 2026: staff menu labels load with the staff (QA) part (the menu shows the server's English label until then).
  if (head === 'nav' && STAFF_NAV.includes(key.split('.')[1] ?? '')) return 'qa';
  if ((LEARNER_PREFIXES as readonly string[]).includes(head)) return 'learner';
  if ((ACCOUNT_PREFIXES as readonly string[]).includes(head)) return 'account';
  if ((PLAY_PREFIXES as readonly string[]).includes(head)) return 'play';
  if ((SIMS_PREFIXES as readonly string[]).includes(head)) return 'sims';
  if ((QA_PREFIXES as readonly string[]).includes(head)) return 'qa';
  if ((SITE_PREFIXES as readonly string[]).includes(head)) return 'site';
  if ((FLOW_PREFIXES as readonly string[]).includes(head)) return 'flow';
  if ((HQ_CODE_PREFIXES as readonly string[]).includes(head)) return 'hqcode';
  return (HQ_PREFIXES as readonly string[]).includes(head) ? 'hq' : 'staff';
};
