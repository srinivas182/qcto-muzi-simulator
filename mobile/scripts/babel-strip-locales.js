/**
 * The app bundles all four languages. Texts for screens only on the web (HQ studios, provider admin, billing,
 * QA) are dropped from the app's copy of the language files at build time, which keeps the app under its
 * JavaScript budget (scripts/bundle-size.mjs). The web is unaffected: it splits languages by part on its own.
 * A prefix belongs here only when no app screen uses it; the app tests check every screen the app shows.
 */
const WEB_ONLY = new Set([
  'acad', 'action', 'hold', 'palette', 'qd', 'rep', 'rp', 'shell', 'ap', 'audit', 'bill', 'branding', 'cat', 'cm', 'coh', 'cov', 'cs', 'gal', 'guide', 'gw', 'inv', 'lic', 'lrn', 'ls',
  'cr', 'hr', 'mo', 'pr', 'pay', 'pb', 'pc', 'pg', 'pkg', 'prog', 'prov', 'qc', 'roles', 'rq', 'rv', 'set', 'shop', 'sr', 'ss', 'wp', 'wb', 'wd', 'apl', 'rush', 'try', 'tour', 'tad', 'bd', 'hs', 'pt', 'ptr', 'tpa', 'tph', 'cpth', 'mc', 'svr', 'hqt', 'cw', 'pilot', 'launch', 'st', 'lsec', 'lh2', 'cp', 'r1', 'r2', 'pstat', 'code', 'cj',
  'prc', 'prv', 'prs', 'lpw', 'sba', 'lat', 'cid', 'hsec', 'pn', 'prt', 'hlp', // PE-1: practical work from class, sign-off and the staff bell are web pages for now
  'tsd', 'lr', 'lh4', 'pv', 'ca', 'rb', 'mb', 'rv2', 'nr', // SC-2: engine desks, reports, provider board and report builder are web only (keeps the app under 3.6 MB)
  // U4–U7 and CP-2/3 (price list, onboarding): HQ readiness, build controls, programme routes and document templates (web only)
  'cv', 'rd', 'tpx', 'dif', 'hp', 'bq', 'rt', 'dt', 'pj', 'cmp', 'iv', 'ivs', 'sg', 'ctr', 'mcv', 'stp', 'ad', 'prp', 'ext', 'a2e', 'pl', 'onb', 'su', 'plan', 'team', 'lhd', 'vfy', 'ind', 'mst', 'vr', 'sgt', 'cen', 'mict', 'ust', 'vdoc', 'mpk', 'adr', 'pdf', 'pop', 'lgl', 'acct', 'ph', 'cls', 'atp', 'ob6', 'opn', 'chk', 'acs', 'shl', 'pck', 'sc3', // U4–U7 and CP-2/3 (price list, onboarding): HQ readiness, build controls, programme routes and document templates (web only)
]);
/** Web-only keys inside shared prefixes: speaking replies and AR are in the browser for now (W5). */
const WEB_ONLY_KEYS = ['sim.mic.', 'sim.ar.', 'sim.explore.', 'sim.talk.ring', 'sim.talk.answer', 'sim.talk.liveAlt', 'rw.rushTop', 'rw.improved',
  // J1: the path's "Up next" and Today cards are on the web learner home; the app shows the units and tests.
  'pth.upNext', 'pth.start', 'pth.continue', 'pth.allDone', 'pth.recapDo', 'pth.nextPractice', 'pth.nextRecap', 'pth.other', 'pth.thinking', 'pth.today', 'pth.cards', 'pth.week',
  // Web-only screens inside shared prefixes: HQ sign-in, admin home set-up, the mentor and public record pages,
  // the 3D scene look picker and the web simulator sections.
  'auth.hq', 'auth.hero', 'home.setup', 'home.adminLead', 'home.hqLead', 'jr.public.', 'as.mt.', 'sim.look', 'lp.sec.',
  // J3a: HQ suggestions, the provider card and the web-only microphone texts.
  'ask.s.hq', 'ask.card.', 'ask.speak', 'ask.stop', 'ask.listening', 'ask.transcribing', 'ask.noMic', 'ask.noVoice', 'ask.stopReading', 'ask.new', 'ask.try', 'ask.lead', 'ask.off', 'ask.action.',
  // J2: the public badge page and the badge list are on the web.
  'pth.badge',
  // Web-only parts of shared prefixes (checked against every app screen): guided-mode picker, sound and voice
  // toggles, talk transcript, results downloads, logbook statement, account recovery.
  'sim.guide.choose', 'sim.guide.thisOne', 'sim.guide.why', 'sim.guided', 'sim.showMe', 'sim.watched', 'sim.talk.transcript', 'sim.talk.reply', 'sim.sound', 'sim.voice',
  'sim.loading3d', 'sim.no3d', 'sim.backToBench', 'as.sr.', 'as.lb.open', 'as.lb.photoSize', 'as.lb.saved', 'as.lb.statement', 'lh.detailsPage', 'lh.detailsLead', 'lh.notRegistered',
  'auth.forgot', 'auth.useRecovery', 'auth.recovery', 'auth.sendLink', 'auth.backToSignIn', 'auth.linkSent',
  // P2b-3: the web Rewards page (league, strengths, badges, weekly goal); the app shows level, streak and stars.
  'rw.league', 'rw.badge', 'rw.st.', 'rw.strengths', 'rw.week', 'rw.xp',
  // SC-1: HQ's Simulator health menu item (HQ is on the web only).
  'nav.hq.simulators.health', 'nav.hq.websites', 'nav.admin.centresite', 'nav.hq.websitequestions', 'nav.admin.phonecheck', 'nav.hq.phonecheck'];
/**
 * C5: single web-only keys inside shared prefixes, matched exactly (a prefix like 'sim.at' would also catch a
 * future 'sim.atRisk'): the 3D tip and parts toggles, Explore the bench, and the web runner's extra lines; and (M1)
 * web pages' words the app never shows (sharing management, the join page, web home, empty states, class set-up). A test checks
 * that no key the app uses is ever stripped (test/strip.test.ts).
 */
const WEB_ONLY_EXACT = new Set([
  'rw.title', 'rw.practise', 'rw.toNext', 'rw.levelN', 'rw.streakHelp', 'rw.streakToday', 'rw.streakKeep', 'rw.starsLead', 'rw.earned', 'rw.notYet', 'rw.fair', 'rw.newBest', 'rw.levelUp',
  'sim.right', 'sim.customer', 'sim.at', 'sim.nowPractise', 'sim.tip3d', 'sim.tapHere', 'sim.partsShow',
  'sim.partsHide', 'common.search', 'common.saving', 'common.loading', 'common.retry', 'common.builtIn',
  'common.custom', 'common.assigned', 'common.noAccess.title', 'common.noAccess.body', 'common.notFound.title',
  'common.notFound.body', 'common.goHome', 'rw.streakHelp', 'rw.streakToday', 'rw.streakKeep', 'auth.tabPhone',
  'auth.tabEmail', 'auth.useCode', 'home.quickLinks', 'home.statsSoon', 'home.learnEmpty', 'common.done',
  'join.title', 'join.lead', 'join.toHome', 'lh.started', 'lh.back', 'lv.noPicture', 'lp.optional', 'lp.best',
  'lp.dataSaver', 'jr.share.label', 'jr.share.labelPh', 'jr.share.make', 'jr.share.send', 'jr.share.copied',
  'jr.share.stopped', 'jr.share.noLabel', 'jr.share.meta', 'jr.share.stop', 'as.resume', 'as.start', 'ck.present',
  'ck.late', 'ck.absent', 'ex.role', 'ex.replay', 'av.trainer', 'fc.comesBack',
  // Class register: making classes, the big-screen QR and exports are web pages; the app marks the register.
  'at.lead', 'at.new', 'at.class', 'at.topic', 'at.topicHint', 'at.length', 'at.hours', 'at.online', 'at.start',
  'at.placeOnline', 'at.placeCentre', 'at.grace', 'at.closedMsg', 'at.bigScreen', 'at.smaller', 'at.noLearners',
  'at.saved', 'at.pdf', 'at.export', 'at.from', 'at.to', 'at.csv', 'at.noSelfie',
]);

/** Shared prefixes where the app uses only a few keys: everything else under them is web-only. */
const APP_KEEPS = {
  rw: ['rw.starsCount', 'rw.starsOf', 'rw.streak', 'rw.level.'], // the app shows stars, streak and level; leagues and badges are web pages
  nav: ['nav.learn'], // the app's tabs; staff and HQ menus are web only
};
const webOnlyInShared = (name) => {
  const keep = APP_KEEPS[name.split('.')[0]];
  return keep !== undefined && !keep.some((k) => name.startsWith(k));
};
const LOCALE_FILE = /packages[\\/]core[\\/]src[\\/]locales[\\/](en|af|zu|xh)\.ts$/;

/** Whether a text key is left out of the app (exported for test/strip.test.ts). */
const isWebOnly = (name) => WEB_ONLY.has(name.split('.')[0]) || WEB_ONLY_EXACT.has(name) || WEB_ONLY_KEYS.some((k) => name.startsWith(k)) || webOnlyInShared(name);

module.exports = function stripWebOnlyLocales() {
  return {
    name: 'strip-web-only-locales',
    visitor: {
      ObjectProperty(path, state) {
        if (!LOCALE_FILE.test(state.filename ?? '')) return;
        const key = path.node.key;
        const name = key.type === 'StringLiteral' ? key.value : key.type === 'Identifier' ? key.name : null;
        if (name && isWebOnly(name)) path.remove();
      },
    },
  };
};
module.exports.isWebOnly = isWebOnly;
