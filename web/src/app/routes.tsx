import type { RouteObject } from 'react-router';
import { Fallback } from './access';
import { RequireSession } from './RequireSession';
import { RootLayout } from './RootLayout';
import { RouteError, ShellSkeleton } from './states';

type Module = { default: React.ComponentType };
/**
 * After a deploy, a tab opened on the old version asks for page files that no longer exist. Reload once (not in a
 * loop) to pick up the new version instead of showing the error page (20 Dec 2026, Srini's HQ Providers report).
 */
export function reloadForNewVersion(): boolean {
  try {
    const last = Number(sessionStorage.getItem('sw-version-reload') ?? 0);
    if (Date.now() - last < 60_000) return false;
    sessionStorage.setItem('sw-version-reload', String(Date.now()));
  } catch {
    return false;
  }
  location.reload();
  return true;
}
const page = (load: () => Promise<Module>) => async () => {
  try {
    return { Component: (await load()).default };
  } catch (e) {
    if (reloadForNewVersion()) return new Promise<never>(() => {}); // the page reloads
    throw e;
  }
};

/**
 * Every route is a child of RootLayout, which renders the locked MCS footer.
 * Pages load on demand so the first paint only ships the shell.
 */
export const routes: RouteObject[] = [
  {
    element: <RootLayout />,
    errorElement: <RouteError />,
    hydrateFallbackElement: <ShellSkeleton />,
    children: [
      { path: 'sign-in', lazy: page(() => import('../pages/auth/SignIn')) },
      { path: 'forgot-password', lazy: page(() => import('../pages/auth/ForgotPassword')) },
      { path: 'reset-password', lazy: page(() => import('../pages/auth/ResetPassword')) }, // SEC-1a: the reset, welcome and set-up links land here
      { path: 'secure-account', lazy: page(() => import('../pages/auth/SecureAccount')) }, // SEC-1a: "This wasn't me" from a new-device alert
      { path: 'c/:token', lazy: page(() => import('../pages/public/SharedChecklist')) },
      { path: 'm/:token', lazy: page(() => import('../pages/public/MentorDays')) },
      { path: 'join/:token', lazy: page(() => import('../pages/auth/Join')) }, // accept an invitation (the link in the invite email or text)
      { path: 'sign/:token', lazy: page(() => import('../pages/public/Sign')) }, // public (U7-3c): sign a learner's documents (code, name, location)
      { path: 'interview/:token', lazy: page(() => import('../pages/public/Interview')) }, // public (U7-3b): invite-only interview, code to the applicant's phone
      { path: 'phone-check', lazy: page(() => import('../pages/public/PhoneCheck')) }, // public: how well this phone runs the 3D
      { path: 'try', lazy: page(() => import('../pages/public/Try')) }, // public (W6.2): try a simulator from the academy's website
      { path: 'presenter-trial/:token', lazy: page(() => import('../pages/public/PresenterTrialReview')) }, // public (A3): the prospect's blind presenter trial
      { path: 'badge/:token', lazy: page(() => import('../pages/public/Badge')) }, // public (J2): a learner's shared unit badge
      { path: 'verify/:code', lazy: page(() => import('../pages/public/VerifyDocument')) }, // public (SF-3a): the QR check on issued documents
      { path: 'attend', lazy: page(() => import('../pages/public/Attend')) }, // public (5c-4): a registered phone checks in at the door
      { path: 'start', lazy: page(() => import('../pages/public/StartAcademy')) }, // public (CP-3): set up an academy (HQ approves)
      { path: 'start/:token', lazy: page(() => import('../pages/public/StartAcademy')) }, // public (CP-3): HQ's set-up link
      { path: 'try/:slug', lazy: page(() => import('../pages/public/Try')) }, // public (W8): each programme's guided taster
      {
        element: <RequireSession />,
        children: [
          { index: true, element: null },
          { path: 'admin', lazy: page(() => import('../pages/shared/Dashboard')) },
          { path: 'admin/team', lazy: page(() => import('../pages/admin/Team')) }, // CS-1
          { path: 'admin/centres', lazy: page(() => import('../pages/admin/Centres')) },
          { path: 'admin/roles', lazy: page(() => import('../pages/shared/Roles')) },
          { path: 'admin/documents', lazy: page(() => import('../pages/admin/Documents')) }, // U7-1
          { path: 'admin/audit', lazy: page(() => import('../pages/shared/Audit')) },
          { path: 'admin/branding', lazy: page(() => import('../pages/admin/Branding')) },
          { path: 'admin/website', lazy: page(() => import('../pages/admin/Website')) },
          { path: 'admin/centresite', lazy: page(() => import('../pages/admin/CentreSite')) }, // WT-4
          { path: 'admin/applications', lazy: page(() => import('../pages/admin/Applications')) },
          { path: 'admin/phonecheck', lazy: page(() => import('../pages/admin/PhoneNumbers')) }, // OPS-2
          { path: 'admin/academy', lazy: page(() => import('../pages/admin/Academy')) },
          { path: 'admin/presenters', lazy: page(() => import('../pages/admin/Presenters')) }, // A4
          { path: 'admin/learners', lazy: page(() => import('../pages/admin/Learners')) },
          { path: 'company', lazy: page(() => import('../pages/company/CompanyHome')) }, // U7-2b
          { path: 'admin/projects', lazy: page(() => import('../pages/admin/Projects')) }, // U7-2a
          { path: 'admin/projects/:id', lazy: page(() => import('../pages/admin/ProjectDetail')) },
          { path: 'admin/cohorts', lazy: page(() => import('../pages/admin/Cohorts')) },
          { path: 'admin/cohorts/:id', lazy: page(() => import('../pages/admin/CohortDetail')) },
          { path: 'admin/cohorts/:id/progress', lazy: page(() => import('../pages/admin/CohortProgress')) },
          { path: 'admin/reports', lazy: page(() => import('../pages/reports/ProviderReports')) },
          { path: 'admin/cohorts/:id/report', lazy: page(() => import('../pages/reports/ClassReport')) },
          { path: 'reports/learners/:eid', lazy: page(() => import('../pages/reports/LearnerReport')) },
          { path: 'admin/cohorts/:id/class', lazy: page(() => import('../pages/admin/ClassMode')) },
          { path: 'admin/licences', lazy: page(() => import('../pages/admin/Licences')) },
          { path: 'admin/billing', lazy: page(() => import('../pages/admin/Billing')) },
          { path: 'admin/programmes', lazy: page(() => import('../pages/provider/Programmes')) },
          { path: 'admin/programmes/:code', lazy: page(() => import('../pages/provider/ProgrammeView')) },
          { path: 'admin/simulators', lazy: page(() => import('../pages/shared/SimulatorGallery')) },
          { path: 'admin/simulators/:id', lazy: page(() => import('../pages/shared/SimulatorGallery')) },
          { path: 'teach', lazy: page(() => import('../pages/admin/MyClasses')) }, // J3b
          { path: 'teach/attendance', lazy: page(() => import('../pages/admin/Attendance')) },
          { path: 'teach/attendance/:id', lazy: page(() => import('../pages/admin/Attendance')) },
          { path: 'teach/attendance/:id/practical', lazy: page(() => import('../pages/admin/Practical')) },
          { path: 'admin/test-outbox', lazy: page(() => import('../pages/admin/TestOutbox')) }, // test servers only
          { path: 'admin/guide', lazy: page(() => import('../pages/provider/Guide')) },
          { path: 'admin/guide/:slug', lazy: page(() => import('../pages/provider/Guide')) },
          { path: 'hq', lazy: page(() => import('../pages/shared/Dashboard')) },
          { path: 'hq/reports', lazy: page(() => import('../pages/hq/Reports')) },
          { path: 'hq/roles', lazy: page(() => import('../pages/shared/Roles')) },
          { path: 'hq/audit', lazy: page(() => import('../pages/shared/Audit')) },
          { path: 'hq/simulators', lazy: page(() => import('../pages/shared/SimulatorGallery')) },
          { path: 'hq/simulators/:id', lazy: page(() => import('../pages/shared/SimulatorGallery')) },
          { path: 'hq/programmes', lazy: page(() => import('../pages/hq/Programmes')) },
          { path: 'hq/programmes/:code', lazy: page(() => import('../pages/hq/ProgrammeDetail')) },
          { path: 'hq/programmes/:code/lessons/:id', lazy: page(() => import('../pages/hq/LessonStudio')) },
          { path: 'hq/programmes/:code/scenarios/:id', lazy: page(() => import('../pages/hq/ScenarioStudio')) },
          { path: 'hq/programmes/:code/assessment/:id', lazy: page(() => import('../pages/hq/AssessmentTask')) },
          { path: 'hq/studio/scenarios', lazy: async () => { const S = (await import('../pages/hq/StudioHome')).default; return { Component: () => <S kind="scenario" /> }; } },
          { path: 'hq/studio/courses', lazy: async () => { const S = (await import('../pages/hq/StudioHome')).default; return { Component: () => <S kind="lesson" /> }; } },
          // Studio cards (13 Dec 2026): a programme's own page of lessons or simulators.
          { path: 'hq/studio/scenarios/:code', lazy: async () => { const S = (await import('../pages/hq/StudioHome')).StudioProgramme; return { Component: () => <S kind="scenario" /> }; } },
          { path: 'hq/studio/courses/:code', lazy: async () => { const S = (await import('../pages/hq/StudioHome')).StudioProgramme; return { Component: () => <S kind="lesson" /> }; } },
          { path: 'hq/readiness', lazy: page(() => import('../pages/hq/Readiness')) }, // U4-1
          { path: 'hq/build', lazy: page(() => import('../pages/hq/BuildProgramme')) }, // B1
          { path: 'hq/trial', lazy: page(() => import('../pages/hq/PresenterTrial')) }, // A3
          { path: 'hq/presenters', lazy: page(() => import('../pages/hq/TrainerPresenters')) }, // A4
          { path: 'hq/review', lazy: page(() => import('../pages/hq/ReviewQueue')) },
          { path: 'hq/templates', lazy: page(() => import('../pages/hq/Templates')) }, // U7-1
          { path: 'hq/feedback', lazy: page(() => import('../pages/hq/FeedbackInbox')) }, // U2-3b
          { path: 'hq/simulators/health', lazy: page(() => import('../pages/hq/SimulatorHealth')) }, // SC-1
          { path: 'hq/websites', lazy: page(() => import('../pages/hq/Websites')) }, // WT-4
          { path: 'hq/simulators/health/:id', lazy: page(() => import('../pages/hq/SimulatorPlay')) }, // SC-2
          { path: 'hq/websitequestions', lazy: page(() => import('../pages/hq/WebsiteQuestions')) }, // LP-2
          { path: 'hq/phonecheck', lazy: page(() => import('../pages/hq/PhoneCheckSummary')) }, // OPS-2
          { path: 'hq/settings', lazy: page(() => import('../pages/hq/Settings')) },
          { path: 'hq/security', lazy: page(() => import('../pages/hq/Security')) }, // SEC-4
          { path: 'hq/providers', lazy: page(() => import('../pages/hq/Providers')) },
          { path: 'hq/packages', lazy: page(() => import('../pages/hq/Packages')) },
          { path: 'hq/signups', lazy: page(() => import('../pages/hq/Signups')) }, // CP-3
          { path: 'hq/prices', lazy: page(() => import('../pages/hq/PriceList')) }, // CP-2
          { path: 'hq/billing', lazy: page(() => import('../pages/hq/Billing')) },
          { path: 'hq/providers/:id', lazy: page(() => import('../pages/hq/ProviderDetail')) },
          { path: 'assess', lazy: page(() => import('../pages/assess/Queue')) },
          { path: 'assess/practical', lazy: page(() => import('../pages/assess/PracticalReview')) }, // PE-1b
          { path: 'mentor', lazy: page(() => import('../pages/assess/MentorAccount')) },
          { path: 'moderate', lazy: page(() => import('../pages/assess/Moderate')) },
          { path: 'qa/eisa', lazy: page(() => import('../pages/assess/Eisa')) },
          { path: 'qa/verification', lazy: page(() => import('../pages/assess/VerificationDocuments')) }, // SF-4a-1
          { path: 'moderate/:id', lazy: page(() => import('../pages/assess/ModerateItem')) },
          { path: 'assess/runs/:id', lazy: page(() => import('../pages/assess/Run')) },
          { path: 'assess/observe/:eid/:tid', lazy: page(() => import('../pages/assess/Observe')) },
          { path: 'assess/sittings/:id', lazy: page(() => import('../pages/assess/Sitting')) },
          { path: 'account', lazy: page(() => import('../pages/shared/Account')) }, // OB-5c: sign-in and security, for everyone
          { path: 'learn/account', lazy: page(() => import('../pages/shared/Account')) }, // 5c-2: the same page in the learner's menu
          { path: 'learn', lazy: page(() => import('../pages/learn/LearnHome')) },
          // 13 Dec 2026: the learner menu's Simulate, Courses and Progress (they showed "On the way").
          { path: 'learn/simulate', lazy: page(() => import('../pages/learn/sections/Simulate')) },
          { path: 'learn/courses', lazy: page(() => import('../pages/learn/sections/Courses')) },
          { path: 'learn/progress', lazy: page(() => import('../pages/learn/sections/Progress')) },
          { path: 'learn/join/:code', lazy: page(() => import('../pages/learn/JoinCohort')) },
          { path: 'learn/details', lazy: page(() => import('../pages/learn/MyDetails')) },
          { path: 'learn/documents', lazy: page(() => import('../pages/learn/Documents')) }, // SF-4e-2
          // 13 Dec 2026: the course player: contents on the left, the open lesson on the right.
          { path: 'learn/enrolments/:eid', lazy: page(() => import('../pages/learn/CoursePlayer')), children: [
            { index: true, lazy: async () => ({ Component: (await import('../pages/learn/CoursePlayer')).CourseOverview }) },
            { path: 'lessons/:aid', lazy: page(() => import('../pages/learn/Lesson')) },
          ] },
          { path: 'learn/enrolments/:eid/checklist', lazy: page(() => import('../pages/learn/Checklist')) },
          { path: 'learn/enrolments/:eid/cards', lazy: page(() => import('../pages/learn/Cards')) },
          { path: 'learn/enrolments/:eid/report', lazy: page(() => import('../pages/learn/Report')) },
          { path: 'learn/enrolments/:eid/rewards', lazy: page(() => import('../pages/learn/Rewards')) },
          { path: 'learn/enrolments/:eid/assess/:stage', lazy: page(() => import('../pages/learn/CourseAssessment')) }, // U2-2
          { path: 'learn/enrolments/:eid/assessments', lazy: page(() => import('../pages/learn/Assessments')) },
          { path: 'learn/check-in', lazy: page(() => import('../pages/learn/Attendance')) },
          { path: 'learn/attendance', lazy: page(() => import('../pages/learn/LearnAttendance')) }, // OB-15: in the learner's menu
          { path: 'learn/practical', lazy: page(() => import('../pages/learn/LearnPractical')) }, // PE-1b
          { path: 'learn/enrolments/:eid/attendance', lazy: page(() => import('../pages/learn/Attendance')) },
          { path: 'learn/enrolments/:eid/induction', lazy: page(() => import('../pages/learn/Induction')) }, // SF-3c
          { path: 'learn/enrolments/:eid/logbook', lazy: page(() => import('../pages/learn/Logbook')) },
          { path: 'learn/enrolments/:eid/tests/:tid', lazy: page(() => import('../pages/learn/Test')) },
          { path: 'learn/enrolments/:eid/simulators/:aid', lazy: page(() => import('../pages/learn/Simulator')) },
          { path: 'learn/enrolments/:eid/rush', lazy: page(() => import('../pages/learn/Rush')) },
          { path: 'learn/enrolments/:eid/practice/:kind/:n', lazy: page(() => import('../pages/learn/Practice')) }, // J1
          { path: 'learn/enrolments/:eid/mastery', lazy: page(() => import('../pages/learn/Mastery')) }, // P5-1
          { path: '*', element: <Fallback /> },
        ],
      },
    ],
  },
];
