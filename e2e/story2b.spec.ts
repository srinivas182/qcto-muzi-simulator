import { test, expect, type Browser, type Page } from '@playwright/test';
import { copyFileSync, mkdirSync, readFileSync, utimesSync } from 'node:fs';
import { provider } from './playwright.config';
import { watchApi } from './api-watch';

// Story 2, the rest of the scenes (Srini, 29 Dec 2026): every scene a tester follows is played here before the PDF.
// Runs after story2.spec.ts on the same demo academy (one worker): the Technical Support register from there is open.

const PASSWORD = process.env.E2E_PASSWORD || 'demo-password-2026';
const TS = 'Technical Support — February 2027';
const CPR = 'Cellphone Repair — February 2027';
const LEARNER = 'Thandiwe Khumalo';
const BY_HAND = 'Ayanda Khumalo';
const SHOTS = 'story-shots';
const DURBAN = { latitude: -29.8588, longitude: 31.0219, accuracy: 15 }; // the demo centre
const JOBURG = { latitude: -26.2041, longitude: 28.0473, accuracy: 15 }; // far from the centre

async function person(browser: Browser, email: string, geolocation = DURBAN): Promise<Page> {
  const ctx = await browser.newContext({ permissions: ['geolocation'], geolocation });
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
const shot = (page: Page, name: string, full = false) => page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: full, animations: 'disabled', timeout: 15_000 }).then(() => undefined, () => undefined);
const photo = () => ({ name: 'work.jpg', mimeType: 'image/jpeg', buffer: readFileSync('fixtures/selfie.jpg') });
const day = (back: number) => new Date(Date.now() - back * 86_400_000).toLocaleDateString('en-CA');

/** Open (or reuse) today's register for a class; returns its id and the code on the screen. */
async function openRegister(page: Page, cls: string): Promise<string> {
  await page.goto(`${provider}/teach/attendance`);
  await page.getByLabel('Class').first().selectOption({ label: cls });
  await page.getByRole('button', { name: 'Open register' }).click();
  const reuse = page.getByRole('button', { name: 'Use the open register' });
  await expect(page).toHaveURL(/\/teach\/attendance\/[0-9a-f-]{36}$/, { timeout: 4000 }).catch(async () => { await reuse.click(); });
  await expect(page).toHaveURL(/\/teach\/attendance\/[0-9a-f-]{36}$/);
  return page.url().split('/').pop()!;
}
const codeOn = async (page: Page) => (await page.getByText(/^\d{3} \d{3}$/).textContent())!.replace(' ', '');
const learnerRow = (page: Page) => page.locator('div.p-3', { has: page.getByRole('checkbox', { name: LEARNER }) }).first(); // on Practical work
const rowOf = (page: Page, name: string) => page.getByText(name, { exact: true }).locator('xpath=ancestor::li[1]');

test.describe.configure({ mode: 'serial' });

let fac: Page;
let learner: Page; // Thandiwe signed in (laptop)
let phone: Page; // Thandiwe's own phone (keeps its check-in key)
let admin: Page;
let ts = '';
let cpr = '';
let cprCode = '';

test('B1: the learner registers her phone; the facilitator approves it on the register', async ({ browser }) => {
  fac = await person(browser, 'facilitator@ubuntu.demo');
  ts = await openRegister(fac, TS);
  phone = await person(browser, 'learner@ubuntu.demo');
  await phone.goto(`${provider}/learn/attendance`);
  await phone.getByRole('button', { name: /^Register this phone/ }).click();
  await expect(phone.getByText(/Sent\. Your facilitator approves this phone at class\.|Waiting for approval/).first()).toBeVisible();
  await shot(phone, 'phone_register');
  await fac.reload();
  await rowOf(fac, LEARNER).getByRole('button', { name: 'Approve phone' }).click();
  await expect(rowOf(fac, LEARNER).getByRole('button', { name: 'Approve phone' })).toBeHidden();
  await phone.reload();
  await expect(phone.getByText('Ready', { exact: true })).toBeVisible();
});

test('B4: a wrong code is explained, not refused vaguely', async ({ browser }) => {
  cpr = await openRegister(fac, CPR);
  cprCode = await codeOn(fac);
  learner = await person(browser, 'learner@ubuntu.demo');
  await learner.goto(`${provider}/learn/check-in`);
  await learner.getByLabel('Code').fill('000000');
  await learner.getByRole('button', { name: 'Check in' }).click();
  await expect(learner.getByText('That code is not right. Check the code on the screen and try again.')).toBeVisible();
  await shot(learner, 'wrong_code');
});

test('B3 (way 1) and B7: scanning another class\'s code moves the learner there; one class at a time', async () => {
  await phone.goto(`${provider}/attend?s=${cpr}&c=${cprCode}`);
  await expect(phone.getByText(`Checked out of ${TS}.`)).toBeVisible();
  await shot(phone, 'moved');
  await fac.goto(`${provider}/teach/attendance/${ts}`);
  await expect(rowOf(fac, LEARNER).getByText(/^Left early/)).toBeVisible();
  const code = await codeOn(fac);
  await phone.goto(`${provider}/attend?s=${ts}&c=${code}`);
  await expect(phone.getByText(`Checked out of ${CPR}.`)).toBeVisible();
  await fac.reload();
  await expect(rowOf(fac, LEARNER).getByText(/^(Present|Late)$/)).toBeVisible();
});

test('B6: "Are you still here?" reaches the phone; the answer counts', async () => {
  await fac.getByRole('button', { name: 'Ask: still here?' }).click();
  await expect(fac.getByText(/Sent\. Phones show "I'm still here" for 3 minutes\./)).toBeVisible();
  // As in class: the check-in page stays open and looks for the question every 20 seconds (no reload).
  await expect(phone.getByText('Your facilitator asks: are you still here?')).toBeVisible({ timeout: 60_000 })
    .catch(async (e: unknown) => { console.log('B6 phone page:', (await phone.locator('main, body').first().innerText()).slice(0, 600)); throw e; });
  await shot(phone, 'still_here');
  await phone.getByRole('button', { name: "I'm still here" }).click();
  await expect(async () => {
    await fac.reload(); // the register also refreshes by itself; a reload makes the wait short and certain
    await expect(fac.getByText(/Still-here check: [1-9]\d* of \d+ answered/)).toBeVisible({ timeout: 5000 });
  }).toPass({ timeout: 60_000 });
});

test('B5: a learner without data is marked present by hand, with the reason kept', async () => {
  await rowOf(fac, BY_HAND).getByRole('button', { name: 'Change' }).click();
  const dlg = fac.getByRole('dialog', { name: BY_HAND });
  await dlg.getByText('Present', { exact: true }).click();
  await dlg.getByLabel('Reason').fill('Phone battery flat');
  await dlg.getByRole('button', { name: 'Save changes' }).click();
  await expect(fac.getByText('Mark saved')).toBeVisible();
  await expect(rowOf(fac, BY_HAND).getByText('By hand: Phone battery flat')).toBeVisible();
});

test('B4 (closed): the code of a closed register says so', async () => {
  await fac.goto(`${provider}/teach/attendance/${cpr}`);
  fac.once('dialog', (d) => void d.accept());
  await fac.getByRole('button', { name: 'Close register' }).click();
  await expect(fac.getByText('Register closed')).toBeVisible();
  await learner.goto(`${provider}/learn/check-in`);
  await learner.getByLabel('Code').fill(cprCode);
  await learner.getByRole('button', { name: 'Check in' }).click();
  await expect(learner.getByText(/This register is closed\. Ask your facilitator\.|That code has changed\. Type the code on the screen now\./)).toBeVisible();
});

test('B8: a headcount lower than the check-ins is called out', async () => {
  await fac.goto(`${provider}/teach/attendance/${ts}`);
  await fac.locator('#heads').fill('1');
  await fac.getByRole('button', { name: 'Save count' }).click();
  await expect(fac.getByRole('alert').filter({ hasText: /checked in but you counted 1 in the room/ })).toBeVisible();
  await shot(fac, 'headcount');
});

test('C2: the academy adds its own checklist item; the same item twice is refused', async () => {
  await fac.getByRole('link', { name: 'Practical work' }).click();
  const task = fac.locator('#prc-task');
  await task.selectOption((await task.locator('option').nth(1).getAttribute('value'))!);
  await fac.getByText(/^Checklist \(\d+ items?\)$/).click();
  const add = fac.getByRole('textbox', { name: 'Add an item' });
  await add.fill('Labels both cable ends');
  await fac.getByRole('button', { name: 'Add an item' }).click();
  await expect(fac.getByText("Item added to your academy's checklist")).toBeVisible();
  await expect(fac.getByText('Labels both cable ends').first()).toBeVisible();
  await expect(fac.getByText(/added by Lerato Mokoena/).first()).toBeVisible();
  await expect(add).toHaveValue(''); // the first one is saved and the field is empty again
  await add.fill('Labels both cable ends');
  await fac.getByRole('button', { name: 'Add an item' }).click();
  await expect(fac.getByRole('alert').filter({ hasText: 'Your academy already has this item.' })).toBeVisible();
  await shot(fac, 'own_item');
});

test('C4: Mark all done with one group photo', async () => {
  await fac.getByRole('button', { name: /^Mark all done \(\d+\)$/ }).click();
  const dialog = fac.getByRole('dialog', { name: /Record for \d+ learner/ });
  await dialog.getByRole('radio', { name: 'Done', exact: true }).click();
  for (const box of await dialog.locator('fieldset input[type="checkbox"]').all()) await box.check();
  await fac.getByTestId('prc-camera').setInputFiles(photo());
  await expect(dialog.getByText(/One photo for the group: it is tagged to all \d+ learners\./)).toBeVisible();
  await dialog.getByRole('button', { name: /^Save for \d+$/ }).click();
  await expect(fac.getByText(/^Saved for \d+$/)).toBeVisible();
});

test('C10: recorded far from the centre, or with an old photo: saved and flagged', async ({ browser }) => {
  // The same facilitator on a laptop in Johannesburg, with a photo file taken an hour ago.
  const far = await person(browser, 'facilitator@ubuntu.demo', JOBURG);
  await far.goto(`${provider}/teach/attendance/${ts}/practical`);
  const task = far.locator('#prc-task');
  if (!(await task.inputValue())) await task.selectOption((await task.locator('option').nth(1).getAttribute('value'))!);
  mkdirSync('/tmp/story-files', { recursive: true });
  copyFileSync('fixtures/selfie.jpg', '/tmp/story-files/old.jpg');
  const hourAgo = new Date(Date.now() - 3_600_000);
  utimesSync('/tmp/story-files/old.jpg', hourAgo, hourAgo);
  await far.getByRole('checkbox', { name: LEARNER }).check();
  const dialog = far.getByRole('dialog', { name: /Record for 1 learner/ });
  await dialog.getByRole('radio', { name: 'Done', exact: true }).click();
  for (const box of await dialog.locator('fieldset input[type="checkbox"]').all()) await box.check();
  await far.getByTestId('prc-camera').setInputFiles('/tmp/story-files/old.jpg');
  await dialog.getByRole('button', { name: 'Save for 1' }).click();
  await expect(far.getByText('Saved for 1')).toBeVisible();
  await far.context().close();
  await fac.reload();
  const records = learnerRow(fac);
  await records.getByText(/^Records \(\d+\)$/).click();
  await expect(records.getByText('Outside the centre').first()).toBeVisible();
  await expect(records.getByText('Old photo').first()).toBeVisible();
  await shot(fac, 'flags', true);
});

test('C11: a wrong record is withdrawn with a reason and stays in the history', async () => {
  const records = learnerRow(fac);
  fac.once('dialog', (d) => void d.accept('Wrong learner'));
  await records.getByRole('button', { name: 'Withdraw' }).first().click();
  await expect(fac.getByText('Record withdrawn')).toBeVisible();
  await expect(fac.getByText('Withdrawn: Wrong learner').first()).toBeVisible();
});

test('C8: a practical task of the academy\'s own: add, use today, retire', async () => {
  await fac.getByRole('button', { name: "+ Add a practical task of your academy's own" }).click();
  await fac.locator('#prt-title').fill('Crimp an RJ45 network cable');
  const mod = fac.locator('#prt-module');
  await mod.selectOption({ index: 1 }).catch(() => undefined);
  await fac.locator('#prt-items').fill('Cuts the cable square\nPuts the wires in the right order\nCrimps and tests both ends');
  await fac.getByRole('button', { name: 'Add and use today' }).click();
  const added = fac.getByText("Task added: it is today's task");
  const refused = fac.locator('form [role="alert"]');
  await expect(added.or(refused).first()).toBeVisible();
  expect(await refused.count() ? await refused.first().innerText() : 'added').toBe('added'); // a refusal is named in the report
  await expect(fac.getByText(/^Your academy's own task · /)).toBeVisible();
  await shot(fac, 'own_task');
  await fac.getByRole('checkbox', { name: LEARNER }).check();
  const dialog = fac.getByRole('dialog', { name: /Record for 1 learner/ });
  await dialog.getByRole('radio', { name: 'Done', exact: true }).click();
  for (const box of await dialog.locator('fieldset input[type="checkbox"]').all()) await box.check();
  await fac.getByTestId('prc-camera').setInputFiles(photo());
  await dialog.getByRole('button', { name: 'Save for 1' }).click();
  await expect(fac.getByText('Saved for 1')).toBeVisible();
  fac.once('dialog', (d) => void d.accept());
  await fac.getByRole('button', { name: 'Retire it' }).click();
  await expect(fac.getByText('Task removed from the list. Records already made are kept.')).toBeVisible();
});

test('C12: the learner says "That\'s not right"; the facilitator\'s bell shows the reply', async () => {
  await learner.goto(`${provider}/learn/practical`);
  await learner.getByRole('button', { name: "That's not right" }).first().click();
  await learner.locator('textarea').first().fill('I did both cable ends myself');
  await learner.getByRole('button', { name: 'Send', exact: true }).click();
  await expect(learner.getByText('Sent to your facilitator')).toBeVisible();
  await expect(learner.getByText('You said not right').first()).toBeVisible();
  await shot(learner, 'not_right');
  await fac.reload();
  await fac.getByRole('button', { name: /^To do/ }).click();
  await expect(fac.getByText(/learner reply\(ies\) on practical work/)).toBeVisible();
  await fac.keyboard.press('Escape');
});

test('D2: no signal at work: the workday waits on the phone and is sent later', async () => {
  await learner.goto(`${provider}/learn/courses`);
  await learner.getByText('Technical Support', { exact: true }).first().click();
  await learner.getByRole('link', { name: /^Assessments/ }).first().click();
  await learner.getByRole('link', { name: /Workplace logbook: open/ }).click();
  await expect(learner.getByRole('heading', { name: 'Check in today' })).toBeVisible();
  await learner.context().setOffline(true);
  await learner.getByLabel('Day', { exact: true }).fill(day(2));
  await learner.locator('fieldset label').first().click();
  await learner.getByLabel('What you did (optional)').fill('Set up two new PCs');
  await learner.getByRole('button', { name: 'Send check-in' }).click();
  await expect(learner.getByText('1 check-ins are waiting on this device and will be sent when you are online.')).toBeVisible();
  await shot(learner, 'logbook_offline');
  await learner.context().setOffline(false);
  await learner.reload();
  await expect(learner.locator('li p', { hasText: 'Set up two new PCs' })).toBeVisible({ timeout: 30_000 });
  await expect(learner.getByText(/check-ins are waiting on this device/)).toBeHidden();
});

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

test('D8: the mentor confirms with the fresh link; the Statement of Work Experience downloads as a PDF', async ({ browser }) => {
  admin = await person(browser, 'admin@ubuntu.demo');
  const mail = await outbox(admin, MENTOR_RE);
  const token = /\/m\/([A-Za-z0-9_-]+)/.exec(mail)?.[1];
  // The mentor allows location, as a real phone would: signing records where (else it waits up to 8 s for an answer).
  const ctx = await browser.newContext({ ignoreHTTPSErrors: true, permissions: ['geolocation'], geolocation: DURBAN });
  const mentor = await ctx.newPage();
  await mentor.goto(`${provider}/m/${token}`);
  await mentor.getByRole('button', { name: 'Send me a code' }).click();
  await mentorCode(mentor, admin);
  await mentor.getByRole('button', { name: 'Open' }).click();
  await mentor.getByRole('button', { name: 'Confirm all' }).click();
  await mentor.getByRole('button', { name: /^Send \(\d+\)$/ }).click();
  await expect(mentor.getByText(/^Thank you\. \d+ confirmed, 0 sent back to the learner\.$/)).toBeVisible();
  // Only the mentor's own name signs the statement (Varad, 30 Dec).
  await expect(mentor.getByText('Type your name as the academy has it: Mrs Pillay.')).toBeVisible();
  await mentor.getByLabel('Type your full name to sign').fill('John Doe');
  await mentor.getByRole('button', { name: 'Sign the statement' }).click();
  await expect(mentor.getByRole('alert').filter({ hasText: 'Sign with your own name as the academy has it: Mrs Pillay.' })).toBeVisible();
  await shot(mentor, 'sign_wrong_name');
  await mentor.getByLabel('Type your full name to sign').fill('Mrs Pillay');
  await mentor.getByRole('button', { name: 'Sign the statement' }).click();
  await expect(mentor.getByText('Signed. The academy can now issue the statement.').or(mentor.getByText(/^You signed on /)).first()).toBeVisible({ timeout: 30_000 });
  await expect(mentor.getByRole('alert').filter({ hasText: 'Sign with your own name' })).toBeHidden();
  await ctx.close();
  await learner.reload();
  const link = learner.getByRole('link', { name: 'Download my Statement of Work Experience' });
  await expect(link).toBeVisible();
  const href = (await link.getAttribute('href'))!;
  const got = await learner.evaluate(async (url) => {
    const token = localStorage.getItem('sw.token') ?? '';
    const r = await fetch(url, { credentials: 'include', headers: token ? { Authorization: `Bearer ${token}` } : {} });
    return { status: r.status, type: r.headers.get('content-type') ?? '' };
  }, href);
  expect(got.status).toBe(200);
  expect(got.type).toContain('pdf');
});

test('C16: the centre manager sees practical-work flags per facilitator', async ({ browser }) => {
  const centre = await person(browser, 'centre@ubuntu.demo');
  await centre.goto(`${provider}/teach/attendance`);
  const box = centre.locator('section, div', { hasText: /^Practical work checks \(last 30 days\)/ }).first();
  await expect(centre.getByText(/Practical work checks \(last \d+ days\)/)).toBeVisible();
  await expect(box.getByText('Lerato Mokoena').first()).toBeVisible();
  await shot(centre, 'centre_checks');
});

test('C14: the academy chooses who may sign off practical work', async () => {
  await admin.goto(`${provider}/admin/academy`);
  await expect(admin.getByText('Practical work sign-off')).toBeVisible();
  await admin.getByRole('radio', { name: 'Chosen people' }).click();
  const sibusiso = admin.getByRole('checkbox', { name: /Sibusiso Nkosi/ });
  await sibusiso.click(); // saved on tap: ticked once the server has it
  await expect(sibusiso).toBeChecked();
  await expect(admin.getByText('Saved').first()).toBeVisible();
  await shot(admin, 'signoff_settings');
  // the facilitator is not chosen: the class review tells her who decides
  await fac.goto(`${provider}/assess/practical`);
  await expect(fac.getByText(/The academy has not set you to sign off practical work/)).toBeVisible();
  // put it back for the next run on this demo
  await admin.getByRole('radio', { name: "Everyone with the assessor's sign-off right" }).click();
  await expect(admin.getByRole('radio', { name: "Everyone with the assessor's sign-off right" })).toBeChecked();
});

test('B8 (close): closing the register marks the rest absent', async () => {
  await fac.goto(`${provider}/teach/attendance/${ts}`);
  fac.once('dialog', (d) => void d.accept());
  await fac.getByRole('button', { name: 'Close register' }).click();
  await expect(fac.getByText('Register closed')).toBeVisible();
  await expect(fac.getByText('Absent', { exact: true }).first()).toBeVisible();
});
