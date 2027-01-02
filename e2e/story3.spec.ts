import { test, expect, type Browser, type Page } from '@playwright/test';
import { provider } from './playwright.config';
import { watchApi } from './api-watch';
import { followGuide } from './guide-solver';

// Story 3 (Srini, 30 Dec 2026): learning and knowledge tests, played exactly as the tester follows the PDF.
// Thandiwe learns Technical Support: lesson (read to me), guided simulator, practice and the real job, topic quiz,
// daily review cards, class mode with the facilitator, extra time and read-aloud set by the assessor, the mid-course
// assessment, and the reports the academy sees. Runs on a fresh demo academy (locally, CI, and the live test server).

const PASSWORD = process.env.E2E_PASSWORD || 'demo-password-2026';
const PROGRAMME = 'Technical Support';
const CLASS = 'Technical Support — February 2027';
const LEARNER = 'Thandiwe Khumalo';
const SHOTS = 'story-shots';
const EXPERT_CALL = [
  /^Good morning, IT service desk/, /^I understand, payslips by twelve/, /^Check who she is first/,
  /^What does the printer screen say/, /^Please open tray 2/, /^Great! It’s logged as ticket 2291/,
];

async function person(browser: Browser, email: string): Promise<Page> {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  watchApi(page);
  await page.addInitScript(() => { try { localStorage.setItem('sw.tour.off', '1'); } catch { /* ignore */ } });
  await page.goto(`${provider}/sign-in`);
  await expect(page.getByRole('button', { name: /^(Sign in|Send code)$/ })).toBeVisible();
  const emailTab = page.getByRole('tab', { name: 'Email' });
  if (await emailTab.count()) await emailTab.click();
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).not.toHaveURL(/sign-in/);
  return page;
}
const shot = (page: Page, name: string, full = false) => page.screenshot({ path: `${SHOTS}/s3_${name}.png`, fullPage: full, animations: 'disabled', timeout: 15_000 }).then(() => undefined, () => undefined);
const contents = (page: Page) => page.getByRole('complementary', { name: 'Course contents' });
async function openStep(page: Page, title: string | RegExp) {
  await page.goto(course);
  const c = contents(page);
  await expect(c.getByRole('radiogroup', { name: 'Show' })).toBeVisible();
  await c.locator('a').filter({ hasText: title }).first().click();
  await expect(page).not.toHaveURL(new RegExp(`${course.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}/?$`)); // the step has opened
}

/** Contents → Simulators → Expand all → the job: its page with the three ways (as the guide says). */
async function openSim(page: Page, title: RegExp) {
  await page.goto(course);
  const c = contents(page);
  await c.getByRole('radio', { name: 'Simulators' }).click();
  const expand = c.getByRole('button', { name: 'Expand all' });
  if (await expand.isVisible()) await expand.click();
  await c.locator('a[href*="/simulators/"]').filter({ hasText: title }).first().click();
}

/** The left menu, as a person would tap it. */
async function menu(page: Page, name: string) {
  await page.getByRole('navigation').getByRole('link', { name, exact: true }).first().click();
}

test.describe.configure({ mode: 'serial' });

let learner: Page;
let course = '';

test('L1: the course opens on "Up next"; the first lesson reads aloud and ends with Finish lesson', async ({ browser }) => {
  learner = await person(browser, 'learner@ubuntu.demo');
  await learner.goto(`${provider}/learn`);
  await learner.locator('a').filter({ has: learner.getByRole('heading', { name: PROGRAMME, exact: true }) }).first().click();
  await expect(contents(learner)).toBeVisible();
  course = learner.url().replace(/\/$/, '');
  await expect(learner.getByText(/^Up next · Topic 1 · Step 1 of \d+$/i)).toBeVisible();
  await expect(contents(learner).getByText('Logging a support request')).toBeVisible();
  await shot(learner, 'overview');
  await learner.getByRole('link', { name: 'Start', exact: true }).or(learner.getByRole('button', { name: 'Start', exact: true })).first().click();
  await expect(learner).toHaveURL(/\/lessons\//);
  await expect(learner.getByRole('button', { name: 'Read to me' })).toBeVisible();
  await expect(learner.getByRole('button', { name: 'Ask about this lesson' })).toBeVisible();
  await shot(learner, 'lesson');
  const answerChecks = async () => {
    for (const check of await learner.locator('fieldset').filter({ has: learner.getByText('Quick check', { exact: false }) }).all()) {
      for (let k = 0; k < 2; k++) { // "Fix it": a wrong first answer gets one more try
        const open = check.locator('button:not([disabled])');
        if ((await open.count()) === 0) break;
        await open.first().click();
      }
    }
  };
  for (let i = 0; i < 12; i++) {
    await answerChecks();
    const next = learner.getByRole('button', { name: /^Next: / });
    if (!(await next.isVisible().catch(() => false))) break;
    await next.click();
  }
  await answerChecks();
  await learner.getByRole('button', { name: 'Finish lesson' }).click();
  await learner.goto(course);
  await expect(contents(learner).getByText(/^1 of \d+ steps done$/).first()).toBeVisible({ timeout: 15_000 });
});

test('L2: a guided simulator shows every step; the learner does what the orange box says', async () => {
  // Contents → Simulators: the job's page shows the three ways in order: Guided (watch how), Practice (hints on), Real job (counts).
  await openSim(learner, /Shift change with open tickets/);
  const showMe = learner.getByRole('button', { name: 'Show me how' });
  await expect(showMe).toBeVisible();
  await shot(learner, 'three_ways');
  await showMe.click();
  await expect(learner.getByText('We show you every step. Do what the orange box says. Stuck? Tap Show me.')).toBeVisible();
  await learner.getByRole('button', { name: 'Start the job' }).click();
  await expect(learner.getByText(/^Do this:/).first()).toBeVisible();
  await learner.getByText(/Loading the 3D workplace/).waitFor({ state: 'hidden', timeout: 15_000 }).catch(() => undefined); // a picture with the workplace drawn
  await shot(learner, 'guided');
  expect(await followGuide(learner)).toBeGreaterThanOrEqual(3);
  await expect(learner.getByText("You've seen how it's done")).toBeVisible({ timeout: 20_000 });
  await expect(learner.getByRole('button', { name: 'Now practise it' }).or(learner.getByRole('link', { name: 'Now practise it' }))).toBeVisible();
  await shot(learner, 'guided_done');
});

test('L3: the real job opens after the practice is passed; an expert run earns stars and XP', async () => {
  // Contents → Simulators lists every job with its three ways (Guided, Practice, Real job).
  await openSim(learner, /A caller can’t print/);
  const call = async () => {
    await learner.getByRole('button', { name: 'Put on your headset and answer' }).click();
    for (const answer of EXPERT_CALL) await learner.getByRole('button', { name: answer }).click();
  };
  const card = (heading: string) => learner.locator('div').filter({ has: learner.getByRole('heading', { name: heading, exact: true }) }).filter({ has: learner.getByRole('button', { name: 'Start' }) }).last();
  const job = card('Real job').getByRole('button', { name: 'Start' });
  await expect(job).toBeVisible();
  await learner.waitForTimeout(1500);
  if (await job.isDisabled()) {
    await shot(learner, 'job_locked');
    await card('Practice').getByRole('button', { name: 'Start' }).click();
    await learner.getByRole('button', { name: 'Start the job' }).click({ timeout: 6000 }).catch(() => undefined);
    // Course contents opens over the full-screen run (Varad, 2 Jan: it opened behind it).
    await learner.getByRole('button', { name: 'Course contents' }).click();
    await expect(learner.getByRole('dialog', { name: 'Course contents' })).toBeVisible();
    await shot(learner, 'run_contents');
    await learner.keyboard.press('Escape');
    await expect(learner.getByRole('dialog', { name: 'Course contents' })).toBeHidden();
    await call();
    await expect(learner.getByText('How it went')).toBeVisible();
    await openSim(learner, /A caller can’t print/); // back to the job's page, the same way
    await expect(job).toBeEnabled({ timeout: 15_000 });
  }
  await job.click();
  await learner.getByRole('button', { name: 'Start the job' }).click({ timeout: 6000 }).catch(() => undefined);
  await call();
  await expect(learner.getByText('Passed. You can do this on the job.')).toBeVisible();
  await expect(learner.getByRole('img', { name: '3 of 3 stars' })).toBeVisible(); // 100% with no safety mistake
  await learner.waitForTimeout(1500); // the stars pop in one by one
  await shot(learner, 'real_job_passed');
});

test('L4: the topic quiz explains every answer and gives a score; practice never counts', async () => {
  await openStep(learner, 'Topic quiz');
  await expect(learner.getByText('Practice only: it never counts towards competence.')).toBeVisible();
  for (let i = 0; i < 10; i++) {
    const option = learner.locator('main button[aria-pressed]:not([disabled])').first();
    const score = learner.getByText(/^\d+ of \d+ correct$/);
    await expect(option.or(score)).toBeVisible();
    if (await score.isVisible()) break;
    await option.click();
    await expect(learner.locator('main [aria-live="polite"]').filter({ hasText: /^(Correct!|Not quite\.)/ })).toBeVisible();
    if (i === 0) await shot(learner, 'quiz_feedback');
    const next = learner.getByRole('button', { name: /^(Next question|See my score|Finish|Done)$/ });
    if (await next.isVisible().catch(() => false)) await next.click(); else break;
  }
  await expect(learner.getByText(/^\d+ of \d+ correct$/)).toBeVisible();
  await shot(learner, 'quiz_score');
});

test('L5: the daily review brings the finished lesson back as cards', async () => {
  await learner.goto(course);
  await learner.getByRole('link', { name: /^Daily review/ }).first().click();
  await expect(learner.getByRole('heading', { name: 'Daily review' })).toBeVisible();
  const gotIt = learner.getByRole('button', { name: 'Got it' });
  // Think first, then tap the card to turn it: Got it and Again open once the answer shows.
  const card = learner.locator('main button[aria-pressed]').first();
  await expect(card).toBeVisible();
  if ((await card.getAttribute('aria-pressed')) !== 'true') await card.click();
  await expect(gotIt).toBeEnabled({ timeout: 10_000 });
  await shot(learner, 'cards');
  await gotIt.click();
  await expect(learner.getByText(/in a row|left|cards reviewed/).first()).toBeVisible();
});

test('L6: class mode: the facilitator runs one simulator with the class; the learner joins from Home', async ({ browser }) => {
  const fac = await person(browser, 'facilitator@ubuntu.demo');
  await menu(fac, 'My classes');
  const card = fac.locator('li, article, div.rounded-2xl', { hasText: CLASS }).filter({ has: fac.getByRole('link', { name: 'Class mode' }) }).first();
  await card.getByRole('link', { name: 'Class mode' }).click();
  await expect(fac.getByRole('heading', { name: 'Class mode' })).toBeVisible();
  const end = fac.getByRole('button', { name: 'End class' });
  if (await end.isVisible({ timeout: 3000 }).catch(() => false)) { await end.click(); await expect(fac.getByText('Class ended.')).toBeVisible(); }
  await fac.getByLabel('Simulator').selectOption({ label: 'TS-S15 · Shift change with open tickets' });
  await fac.getByRole('button', { name: 'Start with the class' }).click();
  await expect(fac.getByText('Live now')).toBeVisible();
  await expect(fac.getByText('Not joined yet').first()).toBeVisible();
  await shot(fac, 'class_mode');
  await learner.goto(`${provider}/learn`);
  await expect(learner.getByText('Your class is doing this now')).toBeVisible({ timeout: 20_000 });
  await shot(learner, 'class_join');
  await learner.getByRole('link', { name: /Your class is doing this now/ }).click();
  await learner.getByRole('button', { name: 'Join', exact: true }).click();
  const start = learner.getByRole('button', { name: 'Start the job' });
  if (await start.waitFor({ timeout: 8000 }).then(() => true, () => false)) await start.click();
  await learner.getByText(/Loading the 3D workplace/).waitFor({ state: 'hidden', timeout: 15_000 }).catch(() => undefined); // a picture with the workplace drawn
  await shot(learner, 'class_learner');
  // The first move tells the facilitator's screen that Thandiwe has joined and where she is.
  await learner.getByText('Cannot print to the 2nd floor printer').click();
  await expect(learner.getByText(/^Step 2 of \d+$/)).toBeVisible();
  await expect(fac.getByText('Joined', { exact: true }).locator('..')).toContainText('1/7', { timeout: 30_000 });
  await expect(fac.getByText(/Step \d+ of \d+/).first()).toBeVisible({ timeout: 30_000 });
  await shot(fac, 'class_live');
  await fac.getByRole('button', { name: 'End class' }).click();
  await expect(fac.getByText('Class ended.')).toBeVisible();
  await fac.context().close();
});

test('L7: the assessor gives the learner extra time and read-aloud', async ({ browser }) => {
  const assessor = await person(browser, 'assessor@ubuntu.demo');
  await menu(assessor, 'To review');
  await assessor.getByRole('link', { name: /Take a service-desk call|A caller can’t print/ }).first().click();
  await expect(assessor).toHaveURL(/\/assess\/runs\//);
  await assessor.getByRole('button', { name: 'Accommodations' }).click();
  const dialog = assessor.getByRole('dialog', { name: `Accommodations for ${LEARNER}` });
  await dialog.getByLabel('Extra time on tests').selectOption({ label: '+25% time' });
  const read = dialog.getByRole('switch', { name: 'Read aloud' });
  if ((await read.getAttribute('aria-checked')) !== 'true') await read.click();
  await expect(read).toHaveAttribute('aria-checked', 'true');
  await shot(assessor, 'accommodations');
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(assessor.getByText('Saved')).toBeVisible();
  await assessor.context().close();
});

test('L8: the mid-course assessment: a fresh paper, the extra time and a Read aloud button on every question', async () => {
  // As the guide says (Varad, 2 Jan): the course page, the Assessments tile, then Mid-course assessment under Course assessments.
  await learner.goto(course);
  await learner.getByRole('link', { name: /^Assessments/ }).first().click();
  const stages = learner.getByRole('region', { name: 'Course assessments' });
  await expect(stages.getByRole('link', { name: /Final assessment/ })).toBeVisible();
  await shot(learner, 'assessments_page', true);
  await stages.getByRole('link', { name: /Mid-course assessment/ }).click();
  await expect(learner.getByRole('heading', { name: 'Mid-course assessment' })).toBeVisible();
  await expect(learner.getByText(/^Part A: \d+ questions, 38 minutes\.$/)).toBeVisible(); // 30 minutes + 25%
  await expect(learner.getByText('You have 25% extra time on this test.')).toBeVisible();
  await shot(learner, 'mid_intro');
  await learner.getByRole('button', { name: 'Start the assessment' }).click();
  await expect(learner.getByRole('timer')).toBeVisible();
  // Read aloud reads once; tapping again stops it (Varad, 2 Jan).
  await learner.getByRole('button', { name: 'Read question 1 aloud' }).click();
  const stop = learner.getByRole('button', { name: 'Stop reading question 1' });
  if (await stop.waitFor({ timeout: 1500 }).then(() => true, () => false)) { await stop.click(); } // no voice in the test browser: it may end at once
  await expect(learner.getByRole('button', { name: 'Read question 1 aloud' })).toHaveAttribute('aria-pressed', 'false');
  await shot(learner, 'mid_paper');
  for (const q of await learner.locator('form fieldset').all()) await q.locator('input[type="radio"]').first().check();
  await learner.getByRole('button', { name: /^Hand in Part A/ }).click();
  await expect(learner.getByText('Part A handed in. Now Part B.')).toBeVisible();
  await expect(learner.getByRole('heading', { name: 'Part B: real jobs' })).toBeVisible();
  // Check my marks says what it found: here, a real job still to do.
  await learner.getByRole('button', { name: 'Check my marks' }).click();
  await expect(learner.getByText(/^No new marks yet: \d+ real job\(s\) still to do\./)).toBeVisible();
  await shot(learner, 'mid_part_b');
});

test('L9: the academy sees every simulator try and every assessment attempt', async ({ browser }) => {
  const admin = await person(browser, 'admin@ubuntu.demo');
  await menu(admin, 'Reports');
  await admin.getByRole('row', { name: new RegExp(CLASS) }).getByRole('link', { name: 'Class report' }).click();
  await expect(admin.getByRole('heading', { name: 'Outcomes by learner' })).toBeVisible();
  // Back goes to where she came from; names keep their own column; Nudge says what happened (Varad, 2 Jan).
  await expect(admin.getByRole('link', { name: 'Back to reports' })).toBeVisible();
  await expect(admin.getByRole('columnheader', { name: 'Learner' })).toBeVisible();
  const nudge = admin.getByRole('button', { name: 'Nudge' }).first();
  if (await nudge.isVisible()) {
    await nudge.click();
    await expect(admin.getByText(/^(Reminder sent\.?|This learner already got a reminder in the last 7 days\.|This learner has no cellphone number to send a reminder to\.)$/).first()).toBeVisible();
  }
  await shot(admin, 'class_report', true);
  await admin.getByRole('link', { name: LEARNER }).first().click();
  await expect(admin).toHaveURL(/\/reports\/learners\//);
  await expect(admin.getByText(/A caller can’t print/).first()).toBeVisible();
  // One programme per report: her other programme is named, with a link (Varad, 2 Jan).
  await expect(admin.getByText(`This report is for Technical Support only. ${LEARNER} is also in:`)).toBeVisible();
  await shot(admin, 'learner_report', true);
  await admin.getByRole('tab', { name: 'Assessments' }).click();
  await expect(admin.getByText(/Mid-course assessment/).first()).toBeVisible();
  await expect(admin.getByText('No mid-course or final attempt yet.')).toBeHidden(); // a try is listed, so never "no attempt"
  await shot(admin, 'learner_report_assessments', true);
  await admin.context().close();
});
