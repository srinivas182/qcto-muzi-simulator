// Story 2 run (Srini, 29 Dec 2026): Story 2 played end to end, as each person, on the stack under test, exactly as the
// tester's PDF says. A story PDF is only handed over after this passes; its screenshots come from this run.
// Run locally: E2E_SCHEME=http E2E_PORT=5173 npx playwright test story2.spec.ts (API on :8000 with TEST_OUTBOX=true,
// Vite on :5173, freshly seeded demo). Screenshots go to story-shots/.
import { mkdirSync, readFileSync } from 'node:fs';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { provider } from './playwright.config';
import { watchApi } from './api-watch';

const PASSWORD = process.env.E2E_PASSWORD || 'demo-password-2026';
const CLASS = 'Technical Support — February 2027';
const LEARNER = 'Thandiwe Khumalo';
const SHOTS = 'story-shots';
mkdirSync(SHOTS, { recursive: true });
const DURBAN = { latitude: -29.8588, longitude: 31.0219, accuracy: 15 }; // the demo centre

async function person(browser: Browser, email: string): Promise<Page> {
  const ctx = await browser.newContext({ permissions: ['geolocation'], geolocation: DURBAN });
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
const shot = (page: Page, name: string, full = false) => page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: full, animations: 'disabled', timeout: 15_000 }).then(() => undefined, () => undefined); // a picture for the PDF; never fails the run

test.describe.configure({ mode: 'serial' });

let facilitator: Page;
let learner: Page;
let admin: Page;
let assessor: Page;
let register = '';

test('B2/B3: the facilitator opens one register; a second asks first; the learner checks in', async ({ browser }) => {
  facilitator = await person(browser, 'facilitator@ubuntu.demo');
  await facilitator.goto(`${provider}/teach/attendance`);
  // Start clean: close any register still open for this class (Part A of the guide).
  await facilitator.getByLabel('Class').first().selectOption({ label: CLASS });
  await facilitator.getByLabel('Topic (optional)').fill('Networking');
  await facilitator.getByRole('button', { name: 'Open register' }).click();
  // A register left open earlier (another test, or yesterday) is closed and a new one started.
  const replace = facilitator.getByRole('button', { name: 'Close it and start new' });
  await expect(facilitator).toHaveURL(/\/teach\/attendance\/[0-9a-f-]{36}$/, { timeout: 4000 }).catch(async () => { await replace.click(); });
  await expect(facilitator).toHaveURL(/\/teach\/attendance\/[0-9a-f-]{36}$/);
  register = facilitator.url().split('/').pop()!;
  await expect(facilitator.getByRole('img', { name: 'Check-in QR code' })).toBeVisible();

  // A second register for the same class and hours asks first (ONE-1).
  await facilitator.goto(`${provider}/teach/attendance`);
  await facilitator.getByLabel('Class').first().selectOption({ label: CLASS });
  await facilitator.getByRole('button', { name: 'Open register' }).click();
  await expect(facilitator.getByText('This class already has a register open for these hours.')).toBeVisible();
  await shot(facilitator, 'attendance_open');
  await facilitator.getByRole('button', { name: 'Use the open register' }).click();
  await expect(facilitator).toHaveURL(new RegExp(`/teach/attendance/${register}$`));

  // The learner checks in with the code on the screen (signed in), with a selfie.
  learner = await person(browser, 'learner@ubuntu.demo');
  const code = (await facilitator.getByText(/^\d{3} \d{3}$/).textContent())!.replace(' ', '');
  await learner.goto(`${provider}/learn/check-in`);
  await learner.getByLabel('Code').fill(code);
  await learner.locator('#ck-selfie').setInputFiles('fixtures/selfie.jpg');
  await learner.getByLabel(/I agree my selfie is kept privately/).check();
  await shot(learner, 'checkin');
  await learner.getByRole('button', { name: 'Check in' }).click();
  await expect(learner.getByText(/^You're in!|^You're in — marked late$/)).toBeVisible();
  const row = facilitator.getByText(LEARNER).locator('xpath=ancestor::li');
  await expect(row.getByText(/^(Present|Late)$/)).toBeVisible({ timeout: 10_000 });
  await shot(facilitator, 'register');
});

const photo = () => ({ name: 'work.jpg', mimeType: 'image/jpeg', buffer: readFileSync('fixtures/selfie.jpg') }); // taken "now"

test('C1/C3/C5: practical work: today\'s task from the curriculum, Done with a photo, Not yet with a note', async () => {
  await facilitator.getByRole('link', { name: 'Practical work' }).click();
  await expect(facilitator).toHaveURL(new RegExp(`/teach/attendance/${register}/practical$`));
  const task = facilitator.locator('#prc-task');
  await expect(task).toBeVisible();
  // Today's task: the first one that has a matching simulator to send after class (C7); the content on each server differs.
  const values = (await task.locator('option').evaluateAll((os) => os.map((o) => (o as HTMLOptionElement).value))).filter(Boolean);
  for (const v of values) {
    await task.selectOption(v);
    await expect(facilitator.getByText(/Checklist \(\d+ items?\)/)).toBeVisible();
    if (await facilitator.getByRole('button', { name: /^Send to those who need more practice/ }).waitFor({ timeout: 2500 }).then(() => true, () => false)) break;
  }
  await shot(facilitator, 'practical');

  await facilitator.getByRole('checkbox', { name: LEARNER }).check();
  const dialog = facilitator.getByRole('dialog', { name: /Record for 1 learner/ });
  await dialog.getByRole('radio', { name: 'Done', exact: true }).click();
  for (const box of await dialog.locator('fieldset input[type="checkbox"]').all()) await box.check();
  await facilitator.getByTestId('prc-camera').setInputFiles(photo());
  await expect(dialog.getByRole('img', { name: 'Work photo' })).toBeVisible();
  await dialog.getByRole('button', { name: 'Save for 1' }).click();
  await expect(facilitator.getByText('Saved for 1')).toBeVisible();

  await facilitator.getByRole('checkbox', { name: LEARNER }).check();
  await dialog.getByRole('radio', { name: 'Not yet', exact: true }).click();
  await dialog.getByRole('button', { name: 'Save for 1' }).click();
  await expect(dialog.getByText(/Say what still needs practice/)).toBeVisible(); // a note is required
  await dialog.locator('#prc-note').fill('Cables loose at the back');
  await dialog.getByRole('button', { name: 'Save for 1' }).click();
  await expect(facilitator.getByText('Saved for 1')).toBeVisible();
});

test('C6: the learner asks for help; the facilitator sees the bar, the bell, and taps Helped', async () => {
  await learner.goto(`${provider}/learn`);
  const ask = learner.getByRole('button', { name: 'I need help' });
  await expect(ask).toBeVisible({ timeout: 20_000 });
  await expect(learner.getByText(new RegExp(`^${CLASS} · \\d{1,2}:\\d{2}`))).toBeVisible(); // the card names the class and its start
  await shot(learner, 'home_help');
  await ask.click();
  await learner.getByLabel(/What do you need help with/).fill("the cable won't click");
  await learner.getByRole('button', { name: 'Ask for help' }).click();
  await expect(learner.getByText('Your facilitator can see you need help.')).toBeVisible();

  await expect(facilitator.getByText('1 learner(s) need help')).toBeVisible({ timeout: 20_000 });
  await expect(facilitator.getByText(/Needs help · \d+ min ago · the cable won't click/).first()).toBeVisible();
  await facilitator.reload(); // the bell checks again on load
  const bell = facilitator.getByRole('button', { name: /^To do/ });
  await expect(facilitator.getByText('1 learner(s) need help')).toBeVisible({ timeout: 20_000 });
  await bell.click({ timeout: 5000 });
  await expect(facilitator.getByText('1 learner(s) need help now')).toBeVisible();
  await shot(facilitator, 'bell');
  await bell.click({ timeout: 5000 });
  await facilitator.getByRole('button', { name: 'Helped' }).first().click();
  await expect(facilitator.getByText('1 learner(s) need help')).toBeHidden({ timeout: 15_000 });
  await learner.reload();
  await expect(learner.getByRole('button', { name: 'I need help' })).toBeVisible({ timeout: 20_000 });
});

test('C9: no signal: the record waits on the phone ("1 saved") and sends by itself, once', async () => {
  const ctx = facilitator.context();
  await ctx.setOffline(true);
  await facilitator.getByRole('checkbox', { name: LEARNER }).check();
  const dialog = facilitator.getByRole('dialog', { name: /Record for 1 learner/ });
  await dialog.getByRole('radio', { name: 'Done with help', exact: true }).click();
  await dialog.locator('#prc-note').fill('Showed how to seat the cable');
  for (const box of await dialog.getByRole('checkbox').all()) await box.check();
  await facilitator.getByTestId('prc-camera').setInputFiles(photo());
  await dialog.getByRole('button', { name: 'Save for 1' }).click();
  await expect(facilitator.getByText('1 saved on this phone, waiting for signal')).toBeVisible();
  await shot(facilitator, 'offline');
  await ctx.setOffline(false);
  await expect(facilitator.getByText(/saved on this phone, waiting for signal/)).toBeHidden({ timeout: 30_000 }); // by itself, no Send now
  await facilitator.reload();
  await expect(facilitator.getByText('Showed how to seat the cable')).toHaveCount(1); // sent once
});

test('C7: practice after class goes to those who need more practice', async () => {
  const send = facilitator.getByRole('button', { name: /^Send to those who need more practice \(\d+\)$/ });
  await expect(send).toBeEnabled();
  await send.click();
  await expect(facilitator.getByText(/^Sent to \d+ learner\(s\)$/)).toBeVisible();
});

test('C13: the assessor\'s bell says work waits; the class review lists the records', async ({ browser }) => {
  assessor = await person(browser, 'assessor@ubuntu.demo');
  await assessor.goto(`${provider}/assess/practical`);
  await expect(assessor.getByText(CLASS).first()).toBeVisible();
  await expect(assessor.getByText(LEARNER).first()).toBeVisible();
  await shot(assessor, 'review', true);
  const alerts = await assessor.evaluate(async () => {
    const token = localStorage.getItem('sw.token') ?? '';
    const r = await fetch('/api/v1/staff/alerts', { headers: { Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, credentials: 'include' });
    return r.ok ? (await r.json()).data.items.map((i: { kind: string }) => i.kind) : [`HTTP ${r.status}`];
  });
  expect(alerts).toContain('practical_review');
});

let classUrl = '';
// Part D: the workplace. The demo centre has no real SMS or email, so the test outbox shows what would be sent.
const day = (back: number) => new Date(Date.now() - back * 86_400_000).toLocaleDateString('en-CA');
const outbox = async (page: Page, match: RegExp): Promise<string> => {
  let found = '';
  await expect(async () => {
    await page.goto(`${provider}/admin/test-outbox`);
    const card = page.locator('li', { hasText: match }).first();
    await expect(card).toBeVisible({ timeout: 3000 });
    found = (await card.innerText()).trim();
  }).toPass({ timeout: 30_000 });
  return found;
};

// The mentor's email: a made-up address locally; on the live test server a real mailbox (E2E_MENTOR_EMAIL), so Brevo
// never bounces. In test mode (OTP_TEST_CODE) codes are not sent: the page shows the code, "Use it" fills it in.
const MENTOR = process.env.E2E_MENTOR_EMAIL || 'mentor.pillay@example.com';
const MENTOR_RE = new RegExp(MENTOR.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
async function mentorCode(mentor: Page, admin: Page): Promise<void> {
  const use = mentor.getByRole('button', { name: 'Use it' });
  if (await use.waitFor({ timeout: 8000 }).then(() => true, () => false)) { await use.click(); return; } // test mode: the code is shown
  let code = '';
  await expect(async () => {
    code = /\b(\d{6})\b/.exec(await outbox(admin, /\b\d{6}\b/))?.[1] ?? '';
    expect(code).not.toBe('');
  }).toPass({ timeout: 30_000 });
  await mentor.getByLabel('Code').fill(code);
}

test('D0: the admin places the learner at a workplace, with the mentor\'s cell and email', async ({ browser }) => {
  admin = await person(browser, 'admin@ubuntu.demo');
  await admin.goto(`${provider}/admin/cohorts`);
  await admin.getByRole('link', { name: new RegExp(CLASS) }).first().click();
  await expect(admin).toHaveURL(/\/admin\/cohorts\/[0-9a-f-]{36}$/);
  classUrl = admin.url();
  const row = admin.locator('li', { hasText: LEARNER }).filter({ has: admin.getByRole('button', { name: 'Workplace' }) }).first();
  await row.getByRole('button', { name: 'Workplace' }).click();
  const drawer = admin.getByRole('dialog', { name: `Workplace for ${LEARNER}` });
  await drawer.getByLabel('Employer').fill('Durban IT Helpdesk');
  await drawer.getByLabel('Town or branch (optional)').fill('Umhlanga');
  await drawer.getByLabel('Mentor’s name').fill('Mrs Pillay');
  await drawer.locator('#wp-mentor-phone').fill('0825550101');
  await drawer.getByLabel('Mentor’s email').fill(MENTOR);
  await drawer.getByLabel('Starts', { exact: true }).fill(day(5));
  await drawer.getByRole('radio', { name: /Link and one-time code/ }).check();
  await shot(admin, 'place');
  await drawer.getByRole('button', { name: 'Save workplace' }).click();
  await expect(admin.getByText(/^Workplace saved\. The mentor link was sent \(.*email.*\)\.$/)).toBeVisible(); // sent on Save
});

test('D1: the learner gets the message, finds the Workplace logbook, and checks in two days', async () => {
  await learner.goto(`${provider}/learn`);
  await learner.getByRole('button', { name: /^Messages/ }).click();
  await expect(learner.getByText(/You are placed at Durban IT Helpdesk with Mrs Pillay/).first()).toBeVisible(); // in the list (and its preview)
  await shot(learner, 'placed_message');
  await learner.keyboard.press('Escape');
  // the path the message gives: Courses → the course → Assessments → Workplace logbook
  await learner.goto(`${provider}/learn/courses`);
  await learner.getByText('Technical Support', { exact: true }).first().click(); // the course tab
  await learner.getByRole('link', { name: /^Assessments/ }).first().click();
  await learner.getByRole('link', { name: /Workplace logbook: open/ }).click();
  await expect(learner.getByRole('heading', { name: 'Check in today' })).toBeVisible();
  await expect(learner.getByText('Durban IT Helpdesk · Umhlanga')).toBeVisible();
  for (const [back, what] of [[1, 'Logged 6 tickets'], [0, 'Reset two passwords']] as const) {
    await learner.getByLabel('Day', { exact: true }).fill(day(back));
    await learner.getByLabel('Hours worked').fill('8');
    await learner.locator('fieldset label').nth(0).click();
    await learner.locator('fieldset label').nth(1).click(); // two tasks: the mentor may confirm only one (Varad, 30 Dec)
    await learner.getByLabel('What you did (optional)').fill(what);
    await learner.getByRole('button', { name: 'Send check-in' }).click();
    await expect(learner.getByLabel('What you did (optional)')).toHaveValue(''); // the form clears when the day is saved
    await expect(learner.locator('li p', { hasText: what })).toBeVisible();
  }
  await expect(learner.getByText('Waiting for mentor')).toHaveCount(2);
  await shot(learner, 'logbook', true);
});

let mentorUrl = '';

test('D3: the link went on Save; Send mentor link again sends a fresh one; the link and the code arrive (test outbox)', async () => {
  await outbox(admin, MENTOR_RE); // the email from Save is there already
  await admin.goto(classUrl);
  await admin.locator('li', { hasText: LEARNER }).filter({ has: admin.getByRole('button', { name: 'Workplace' }) }).first().getByRole('button', { name: 'Workplace' }).click();
  await admin.getByRole('button', { name: 'Send mentor link again' }).click();
  await expect(admin.getByText(/^Link sent \(/)).toBeVisible();
  const mail = await outbox(admin, MENTOR_RE);
  await shot(admin, 'outbox');
  const token = /\/m\/([A-Za-z0-9_-]+)/.exec(mail)?.[1];
  expect(token, 'the mentor email carries the link').toBeTruthy();
  mentorUrl = `${provider}/m/${token}`;
  await outbox(admin, /\+?27\s?82|0825550101|•••/); // the SMS too
});

test('D3b/D4: the mentor opens the link, gets a code, confirms one day and asks about the other', async ({ browser }) => {
  const ctx = await browser.newContext({ ignoreHTTPSErrors: true });
  const mentor = await ctx.newPage();
  await mentor.goto(mentorUrl);
  await expect(mentor.getByRole('heading', { name: /Workplace days of Thandiwe/ })).toBeVisible();
  const before = Date.now();
  await mentor.getByRole('button', { name: 'Send me a code' }).click();
  await mentorCode(mentor, admin);
  expect(Date.now() - before).toBeLessThan(60_000);
  await mentor.getByRole('button', { name: 'Open' }).click();
  await expect(mentor.getByText('2 days to check')).toBeVisible();
  await shot(mentor, 'mentor_days', true);
  const cards = mentor.locator('div[role="radiogroup"]');
  await cards.nth(0).getByRole('radio', { name: 'Confirm' }).click();
  // Confirm ticks the day's tasks; the mentor unticks one not seen (Varad, 30 Dec).
  const seen = mentor.getByRole('group', { name: /^Tasks you saw/ });
  await expect(seen.getByRole('checkbox')).toHaveCount(2);
  await expect(seen.getByRole('checkbox').nth(1)).toBeChecked();
  await seen.getByRole('checkbox').nth(1).uncheck();
  await shot(mentor, 'mentor_some_tasks');
  await cards.nth(1).getByRole('radio', { name: 'Ask' }).click();
  await mentor.getByLabel('What is not right?').fill('You left at 13:00 that day');
  await mentor.getByRole('button', { name: 'Send (2)' }).click();
  await expect(mentor.getByText('Thank you. 1 confirmed, 1 sent back to the learner.')).toBeVisible();
  await ctx.close();

  await learner.reload();
  // The learner's bell says the mentor asked, and that one day was confirmed without a task.
  await learner.getByRole('button', { name: /^Messages/ }).click();
  await expect(learner.getByText(/Your mentor asked about your workday of .*: "You left at 13:00 that day"/).first()).toBeVisible();
  await expect(learner.getByText(/Your mentor confirmed your workday of .*, but not every task you listed/).first()).toBeVisible();
  await shot(learner, 'mentor_bell');
  // Tapping a message opens its page (Varad, 31 Dec): here the Workplace logbook.
  await learner.goto(`${provider}/learn`);
  await learner.getByRole('button', { name: /^Messages/ }).click();
  await learner.getByRole('button', { name: /Your mentor asked about your workday of/ }).first().click();
  await expect(learner).toHaveURL(/\/logbook$/);
  await expect(learner.getByRole('link', { name: 'Courses' })).toHaveAttribute('aria-current', 'page'); // the menu shows Courses, not Home
  await expect(learner.getByText(/^Your mentor asks: You left at 13:00 that day/)).toBeVisible();
  // The task the mentor did not confirm is shown crossed out, and can be sent to the mentor again.
  const removed = learner.getByRole('list', { name: 'Not confirmed by your mentor' });
  await expect(removed.getByRole('listitem')).toHaveCount(1);
  await expect(learner.getByRole('button', { name: 'Send these tasks to my mentor again' })).toBeVisible(); // sending them again: API test
  await shot(learner, 'not_confirmed', true);
  await expect(learner.getByText('Confirmed', { exact: true })).toBeVisible();
  await shot(learner, 'queried', true);
});

test('D5: a confirmed day is locked; the queried day can be fixed and sent again', async () => {
  const confirmedRow = learner.locator('li', { has: learner.getByText('Confirmed', { exact: true }) });
  const confirmedNote = (await confirmedRow.locator('p.text-muted').first().innerText()).trim();
  const back = confirmedNote === 'Logged 6 tickets' ? 1 : 0;
  await learner.getByLabel('Day', { exact: true }).fill(day(back));
  await learner.locator('fieldset label').first().click();
  await learner.getByRole('button', { name: 'Send check-in' }).click();
  await expect(learner.getByRole('alert')).toHaveText('Your mentor has already confirmed this day.');
  await learner.reload();
  // The asked-about day shows the tasks that were sent; Fix this day opens it with them ticked (Varad, 30 Dec).
  await expect(learner.getByRole('list', { name: 'Tasks you sent' }).first()).toBeVisible();
  await learner.getByRole('button', { name: 'Fix this day' }).click();
  await expect(learner.getByLabel('Day', { exact: true })).toHaveValue(day(1 - back));
  await expect(learner.getByText(/^You are fixing the day your mentor asked about\./)).toBeVisible();
  await expect(learner.locator('fieldset input[type="checkbox"]:checked').first()).toBeChecked();
  await shot(learner, 'fix_day');
  await learner.getByLabel('Hours worked').fill('4');
  await learner.getByLabel('What you did (optional)').fill('Half day: left at 13:00');
  await learner.getByRole('button', { name: 'Send check-in' }).click();
  await expect(learner.locator('li p', { hasText: 'Half day: left at 13:00' })).toBeVisible();
  await expect(learner.getByText(/Your mentor asks/)).toBeHidden();
});

test('D6: the assessor asks the mentor to check a confirmed day again; a fresh link replaces the old one', async () => {
  await assessor.goto(`${provider}/assess`);
  await assessor.getByRole('tab', { name: /^Observations/ }).click();
  await assessor.getByRole('link').filter({ hasText: LEARNER }).filter({ hasText: 'Done in class' }).first().click();
  await assessor.getByRole('button', { name: 'Ask the mentor to check days' }).click();
  const days = assessor.getByRole('group', { name: 'Days to check again' }).or(assessor.locator('fieldset', { hasText: 'Days to check again' }));
  await days.getByRole('checkbox').first().check();
  await assessor.getByLabel('What must the mentor check?').fill('Please check the hours on this day');
  await shot(assessor, 'ask_mentor', true);
  await assessor.getByRole('button', { name: 'Send back' }).click();
  await expect(assessor.getByText('Sent to the mentor with a fresh link.')).toBeVisible();

  const ctx = await assessor.context().browser()!.newContext({ ignoreHTTPSErrors: true });
  const old = await ctx.newPage();
  await old.goto(mentorUrl);
  await expect(old.getByText(/expired or was replaced/)).toBeVisible();
  await ctx.close();
  const mail = await outbox(admin, MENTOR_RE);
  const token = /\/m\/([A-Za-z0-9_-]+)/.exec(mail)?.[1];
  expect(`${provider}/m/${token}`).not.toBe(mentorUrl);

  await learner.reload();
  await expect(learner.getByText('Confirmed', { exact: true })).toHaveCount(0); // the day is open again for the mentor
});

// Part E: the quiet learner. The demo's Grace Banda started 10 days ago and has done nothing for 9.
const QUIET = 'Grace Banda';
test('E1: My classes and the progress board show who went quiet', async () => {
  await facilitator.goto(`${provider}/teach`);
  const card = facilitator.locator('li, article, div.rounded-2xl', { hasText: CLASS }).filter({ hasText: /quiet for 7\+ days/ }).first();
  await expect(card.getByText('1 quiet for 7+ days')).toBeVisible();
  await shot(facilitator, 'my_classes');
  await card.getByRole('link', { name: 'Progress grid' }).click();
  const row = facilitator.locator('tr', { hasText: QUIET });
  await expect(row.getByText('Quiet 7+ days')).toBeVisible();
  await expect(facilitator.locator('tbody tr').first()).toContainText(QUIET); // quiet learners come first
  // What Nudge does is said above the board, and every learner has one (Varad, 31 Dec).
  await expect(facilitator.getByText(/^Nudge sends the learner a short, friendly SMS/)).toBeVisible();
  await expect(facilitator.getByRole('button', { name: /^Nudge / })).toHaveCount(await facilitator.locator('tbody tr').count());
  await shot(facilitator, 'progress_quiet');
});

test('E2/E3: Nudge sends one reminder (test outbox); a second the same week says why not; a learner can turn reminders off', async () => {
  const nudger = (await facilitator.locator('tr', { hasText: QUIET }).getByRole('button', { name: 'Nudge' }).count()) > 0 ? facilitator : admin;
  if (nudger === admin) await admin.goto(facilitator.url());
  const row = nudger.locator('tr', { hasText: QUIET });
  await row.getByRole('button', { name: 'Nudge' }).click();
  await expect(nudger.getByText('Reminder sent.')).toBeVisible();
  await outbox(admin, /\+?27825550109|082 555 0109|0825550109/);
  await shot(admin, 'nudge_sms');
  await nudger.locator('tr', { hasText: QUIET }).getByRole('button', { name: 'Nudge' }).click();
  await expect(nudger.getByText('This learner already got a reminder in the last 7 days.')).toBeVisible(); // says why (Varad, 31 Dec)

  await learner.goto(`${provider}/learn/details`);
  const sw = learner.getByRole('switch', { name: 'Reminders' });
  await expect(sw).toHaveAttribute('aria-checked', 'true');
  await sw.click();
  await expect(sw).toHaveAttribute('aria-checked', 'false');
  await learner.reload();
  await expect(learner.getByRole('switch', { name: 'Reminders' })).toHaveAttribute('aria-checked', 'false');
  await shot(learner, 'reminders_off');
});
