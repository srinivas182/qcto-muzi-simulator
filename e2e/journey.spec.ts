// Sprint 7.4: the journey Muzi will see, end to end in a real browser, against the stack under test.
// Run locally: E2E_SCHEME=http E2E_PORT=5173 npx playwright test (API on :8000, Vite on :5173, freshly seeded demo).
import { expect, test, type Page } from '@playwright/test';
import { hq, provider } from './playwright.config';

// A demo server has a private demo password (DEMO_PASSWORD); a laptop uses the public one.
const PASSWORD = process.env.E2E_PASSWORD || 'demo-password-2026';
const FOOTER = 'Developed and Maintained by Mayura Consultancy Services';

// TS-S02 "A caller can’t print": the expert answer at each step (see DemoSeeder::DEMO_TALKS).
const EXPERT_CALL = [
  /^Good morning, IT service desk/,
  /^I understand, payslips by twelve/,
  /^Check who she is first/,
  /^What does the printer screen say/,
  /^Please open tray 2/,
  /^Great! It’s logged as ticket 2291/,
];

// CPR-S03 "Replacing a cracked screen": the expert's moves, as the learner taps them (place steps: the part, then where it goes).
const SCREEN_REPAIR = [
  'Phone power button', 'Antistatic wrist strap', 'Heat pad', 'Plastic spudger', 'Short screw', 'Connector shield', 'Battery connector', 'Display connector',
  'New screen', 'Display connector', 'Battery connector', 'Connector shield', 'Short screw', 'Screw hole over the board', 'Long screw', 'Screw hole in the frame',
  'Phone power button', 'New screen',
];

/** On the learner's home, opens one programme's lessons and simulators (the learner may be in several classes). */
async function openProgramme(page: Page, programme: string) {
  // 13 Dec 2026: the learner home has one card per programme; it opens the course player.
  await page.locator('a').filter({ has: page.getByRole('heading', { name: programme, exact: true }) }).first().click();
  await expect(page.getByRole('complementary', { name: 'Course contents' })).toBeVisible();
}

/** Open a lesson or simulator from the course contents, expanding every module first. */
async function openOnPath(page: Page, kind: 'lessons' | 'simulators', name: RegExp) {
  const contents = page.getByRole('complementary', { name: 'Course contents' });
  await expect(contents).toBeVisible();
  await expect(contents.getByRole('radiogroup', { name: 'Show' })).toBeVisible(); // the modules have loaded
  // U1-1: the outline shows each topic's steps; "Simulators" lists every scenario, to open a named one.
  if (kind === 'simulators') await contents.getByRole('radio', { name: 'Simulators' }).click();
  const expand = contents.getByRole('button', { name: 'Expand all' });
  if (await expand.isVisible()) await expand.click();
  const folded = contents.locator('button[aria-expanded="false"]');
  while ((await folded.count()) > 0) await folded.first().click();
  await contents.locator(`a[href*="/${kind}/"]`).filter({ hasText: name }).first().click();
}

async function signIn(page: Page, base: string, email: string) {
  await page.addInitScript(() => { try { localStorage.setItem('sw.tour.off', '1'); } catch { /* ignore */ } }); // the first-run tour has its own test
  await page.goto(`${base}/sign-in`);
  await expect(page.getByRole('button', { name: /^(Sign in|Send code)$/ })).toBeVisible();
  const emailTab = page.getByRole('tab', { name: 'Email' });
  if (await emailTab.count()) await emailTab.click(); // providers offer phone or email; HQ is email only
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).not.toHaveURL(/sign-in/);
}

async function footerIsLocked(page: Page) {
  const link = page.getByRole('link', { name: 'Mayura Consultancy Services' });
  await expect(page.getByText(FOOTER, { exact: false }).first()).toBeVisible();
  await expect(link.first()).toHaveAttribute('href', /mayuraconsultancy\.com/);
}

test('the whole journey: HQ, the provider, a learner in the simulators, and the assessor', async ({ browser }) => {
  // HQ: the programme catalogue and the production board.
  const hqPage = await (await browser.newContext()).newPage();
  await signIn(hqPage, hq, 'srini@hq.demo');
  // W11: HQ's home shows the set-up checklist, and Settings has the email provider card.
  await expect(hqPage.getByRole('heading', { name: 'Set up the platform' })).toBeVisible();
  await hqPage.getByRole('link', { name: /Connect email/ }).click();
  await expect(hqPage.getByRole('radio', { name: 'Brevo (API)' })).toBeVisible();
  await hqPage.goto(`${hq}/hq/programmes/technical-support`);
  await hqPage.getByRole('tab', { name: 'Production' }).click();
  await expect(hqPage.getByText(/Duty area 1/).first()).toBeVisible();

  // The provider admin sees the demo learner.
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, provider, 'admin@ubuntu.demo');
  await footerIsLocked(admin);

  // The learner signs in by email and plays the service-desk call as a real job, answering like an expert.
  const learner = await (await browser.newContext()).newPage();
  await signIn(learner, provider, 'learner@ubuntu.demo');
  await footerIsLocked(learner);
  await learner.goto(`${provider}/learn`);
  // Thandiwe is in two classes: open the one by its programme name.
  await openProgramme(learner, 'Technical Support');
  await openOnPath(learner, 'simulators', /A caller can’t print/);
  const start = learner.getByRole('button', { name: 'Start' });
  const job = learner.locator('div').filter({ has: learner.getByRole('heading', { name: 'Real job' }) }).filter({ has: start }).last();
  await job.getByRole('button', { name: 'Start' }).click();
  // C5: the phone rings at the agent's desk; the learner answers before the customer speaks.
  await learner.getByRole('button', { name: 'Put on your headset and answer' }).click();
  for (const answer of EXPERT_CALL) {
    await learner.getByRole('button', { name: answer }).click();
  }
  await expect(learner.getByText('How it went')).toBeVisible();
  await expect(learner.getByText('Passed. You can do this on the job.')).toBeVisible();

  // The Cellphone Repair flagship (W1.4): the screen replacement as a real job, through the object buttons.
  // 18 Dec 2026: the CI runner's Chrome 159 has no software WebGL for this heavy scene, so this run uses the 2D view
  // (the same object buttons and rules); the gallery test below still opens every simulator, 3D included.
  await learner.evaluate(() => localStorage.setItem('sw.sim.view3d', '2d'));
  await learner.goto(`${provider}/learn`);
  await openProgramme(learner, 'Cellphone Repair');
  await openOnPath(learner, 'simulators', /Replacing a cracked screen/);
  await learner.locator('div').filter({ has: learner.getByRole('heading', { name: 'Real job' }) }).filter({ has: start }).last().getByRole('button', { name: 'Start' }).click();
  const list = learner.getByRole('button', { name: 'List of parts' }); // W10: in 3D the parts list is folded away
  if (await list.isVisible()) await list.click();
  try {
    for (const part of SCREEN_REPAIR) await learner.getByRole('button', { name: part, exact: true }).click({ timeout: 20_000 });
  } catch (e) {
    // 18 Dec 2026: what the learner's screen showed when a part could not be found (CI keeps no screenshots we can read).
    console.log('SCREEN:', (await learner.locator('body').innerText()).slice(0, 3000));
    console.log('BUTTONS:', (await learner.getByRole('button').allInnerTexts()).join(' | ').slice(0, 2000));
    console.log('PART:', await learner.evaluate(() => {
      const el = [...document.querySelectorAll('button, [role=button]')].find((b) => b.textContent?.includes('Phone power button'));
      if (!el) return 'no element';
      const hidden = el.closest('[aria-hidden], [inert], [hidden]');
      const cs = getComputedStyle(el);
      return JSON.stringify({ tag: el.tagName, role: el.getAttribute('role'), label: el.getAttribute('aria-label'), disabled: (el as HTMLButtonElement).disabled,
        hiddenBy: hidden ? hidden.outerHTML.slice(0, 300) : null, display: cs.display, visibility: cs.visibility, opacity: cs.opacity, pe: cs.pointerEvents,
        modal: [...document.querySelectorAll('[aria-modal=true], dialog[open]')].map((d) => d.outerHTML.slice(0, 200)) });
    }));
    console.log('ARIA:', (await learner.locator('body').ariaSnapshot()).slice(0, 3000));
    throw e;
  }
  await expect(learner.getByText('Passed. You can do this on the job.')).toBeVisible();
  // W3: an expert run earns three stars and XP, and the progress page shows the level and badges.
  await expect(learner.getByRole('img', { name: '3 of 3 stars' })).toBeVisible();
  await expect(learner.getByText(/^\+\d+ XP$/)).toBeVisible();
  await learner.goto(`${provider}/learn`);
  await openProgramme(learner, 'Cellphone Repair');
  await learner.getByRole('link', { name: 'Job-ready checklist' }).waitFor();
  await learner.goto(learner.url().replace(/\/?$/, '/rewards'));
  await expect(learner.getByRole('heading', { name: 'My progress' })).toBeVisible();
  await expect(learner.getByText('First-time fix')).toBeVisible();
  // Sprint 9: "My report", the consolidated report as a player profile.
  await learner.goto(learner.url().replace(/\/rewards$/, '/report'));
  await expect(learner.getByRole('heading', { name: 'My report' })).toBeVisible();
  await expect(learner.getByRole('heading', { name: 'Skills' })).toBeVisible();
  await expect(learner.getByRole('link', { name: 'Download PDF' })).toBeVisible();

  // The provider admin's reports: the class at a glance, then the class report.
  await admin.goto(`${provider}/admin/reports`);
  await expect(admin.getByRole('heading', { name: 'Classes' })).toBeVisible();
  await admin.getByRole('row', { name: /Cellphone Repair — February 2027/ }).getByRole('link', { name: 'Class report' }).click();
  await expect(admin.getByRole('heading', { name: 'Outcomes by learner' })).toBeVisible();
  await expect(admin.getByRole('link', { name: 'Thandiwe Khumalo' }).first()).toBeVisible();

  // The assessor finds that run waiting for review and replays it step by step.
  const assessor = await (await browser.newContext()).newPage();
  await signIn(assessor, provider, 'assessor@ubuntu.demo');
  await assessor.goto(`${provider}/assess`);
  await expect(assessor.getByRole('heading', { name: 'To review' })).toBeVisible();
  await assessor.getByRole('link', { name: /Take a service-desk call/ }).first().click();
  await expect(assessor).toHaveURL(/\/assess\/runs\//);
  await expect(assessor.getByText(/Good morning, IT service desk/).first()).toBeVisible();
  await assessor.goto(`${provider}/assess`);
  await expect(assessor.getByRole('link', { name: /Replace a cracked screen/ }).first()).toBeVisible();
  await footerIsLocked(assessor);
});

// Sprint C1.7: the Simulator gallery Muzi will browse. Every programme has simulators, and each programme's
// simulators open and start in practice (the first step shows), as a provider admin, with nothing saved.
test('the Simulator gallery: all 13 programmes have simulators that open and start', async ({ browser }) => {
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, provider, 'admin@ubuntu.demo');
  await admin.goto(`${provider}/admin/simulators`);
  await expect(admin.getByRole('heading', { name: 'Simulator gallery' })).toBeVisible();
  await expect(admin.getByText(/across 13 programmes/)).toBeVisible();
  const sections = admin.locator('section[aria-labelledby^="p-"]');
  await expect(sections).toHaveCount(13);
  for (let i = 0; i < 13; i++) {
    const section = sections.nth(i);
    await expect(section.getByText('No simulators published yet.')).toHaveCount(0);
    const links = section.getByRole('link');
    expect(await links.count()).toBeGreaterThanOrEqual(2);
  }
  // Open one of every kind: a 3D bench, a desktop and a conversation, and see each start.
  for (const title of ['A failed disk in the file server', 'Three alerts at once', 'Planning a survey with a farmer']) {
    await admin.goto(`${provider}/admin/simulators`);
    await admin.getByRole('link', { name: new RegExp(title) }).click();
    await admin.getByRole('button', { name: 'Practice' }).click();
    await expect(admin.getByText(/^Step 1 of \d+$/)).toBeVisible();
    await footerIsLocked(admin);
  }
});

// Sprint 8: the facilitator opens a register, the learner checks in with the code on the screen (as a phone camera
// opens the QR link), and the register fills in live. The class progress page shows attendance.
test('attendance: a facilitator opens a register and a learner checks in with the code', async ({ browser }) => {
  const facilitator = await (await browser.newContext()).newPage();
  await signIn(facilitator, provider, 'facilitator@ubuntu.demo');
  await facilitator.goto(`${provider}/teach/attendance`);
  await expect(facilitator.getByRole('heading', { name: 'Attendance', exact: true })).toBeVisible();
  await facilitator.getByLabel('Class').first().selectOption({ label: 'Technical Support — February 2027' });
  await facilitator.getByLabel('Topic (optional)').fill('Browser check');
  await facilitator.getByRole('button', { name: 'Open register' }).click();
  await expect(facilitator).toHaveURL(/\/teach\/attendance\/[0-9a-f-]{36}$/);
  const session = facilitator.url().split('/').pop()!;
  await expect(facilitator.getByRole('img', { name: 'Check-in QR code' })).toBeVisible();
  await footerIsLocked(facilitator);

  // The learner's phone is at the Durban campus (the demo centre's location).
  const learner = await (await browser.newContext({ permissions: ['geolocation'], geolocation: { latitude: -29.8588, longitude: 31.0219, accuracy: 15 } })).newPage();
  await signIn(learner, provider, 'learner@ubuntu.demo');
  const code = (await facilitator.getByText(/^\d{3} \d{3}$/).textContent())!.replace(' ', '');
  await learner.goto(`${provider}/learn/check-in?s=${session}&c=${code}`);
  // The selfie is on by default: the learner adds one and agrees to how it is kept.
  await learner.locator('#ck-selfie').setInputFiles('fixtures/selfie.jpg'); // run from e2e/
  await learner.getByLabel(/I agree my selfie is kept privately/).check();
  await learner.getByRole('button', { name: 'Check in' }).click();
  await expect(learner.getByText(/^You're in!|^You're in — marked late$/)).toBeVisible();
  await expect(learner.getByText(/classes in a row/)).toBeVisible();

  const row = facilitator.getByText('Thandiwe Khumalo').locator('xpath=ancestor::li');
  await expect(row.getByText(/^(Present|Late)$/)).toBeVisible({ timeout: 10_000 });
  await expect(row.locator('img')).toBeVisible(); // her selfie, next to her name
});

// W4: a lesson opens with the presenter and an animated explainer; finishing it adds its flashcards to the Daily
// review, which the learner flips and answers.
test('courses: presenter intro, animated explainer, and the Daily review', async ({ browser }) => {
  const learner = await (await browser.newContext()).newPage();
  await signIn(learner, provider, 'learner@ubuntu.demo');
  await learner.goto(`${provider}/learn`);
  await openProgramme(learner, 'Technical Support');
  await openOnPath(learner, 'lessons', /Working safely inside a PC/);
  await expect(learner.getByText('Sipho says')).toBeVisible();
  await expect(learner.getByLabel('Scene 1 of 5')).toBeVisible();
  await learner.getByRole('button', { name: 'Next scene' }).click();
  await expect(learner.getByLabel('Scene 2 of 5')).toBeVisible();
  // Answer the quick checks, then finish.
  for (const answer of ['Shut down, switch off and unplug the PC', 'To bare metal on the case']) await learner.getByRole('button', { name: answer }).click();
  await learner.getByRole('button', { name: 'Finish lesson' }).click();
  await expect(learner.getByRole('heading', { name: 'Lesson done. Well done!' })).toBeVisible();

  const eid = /enrolments\/([0-9a-f-]{36})/.exec(learner.url())![1];
  await learner.goto(`${provider}/learn/enrolments/${eid}/cards`);
  await expect(learner.getByRole('heading', { name: 'Daily review' })).toBeVisible();
  await learner.getByRole('button', { name: /^Question: / }).click();
  await learner.getByRole('button', { name: 'Got it' }).click();
  await expect(learner.getByText(/left ·|Review done!/).first()).toBeVisible();
  await footerIsLocked(learner);
});

test('website: a visitor applies on the academy site and the admin accepts them into a class', async ({ browser }) => {
  const visitor = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await visitor.goto(`${provider}/`);
  await expect(visitor.getByRole('heading', { name: 'Become job-ready in IT, on real-work simulators' })).toBeVisible();
  await expect(visitor.getByRole('heading', { name: 'Practise on real-job simulators' })).toBeVisible();
  await expect(visitor.getByRole('link', { name: FOOTER })).toHaveAttribute('href', 'https://www.mayuraconsultancy.com');
  await visitor.getByRole('link', { name: 'See the programme' }).first().click();
  await expect(visitor.getByRole('heading', { name: 'What you will be able to do' })).toBeVisible();
  await visitor.getByRole('link', { name: 'Apply now' }).first().click();
  await visitor.getByLabel('First names').fill('Lindiwe');
  await visitor.getByLabel('Surname').fill('Khumalo');
  await visitor.getByLabel('ID or passport number').fill('9801015103080');
  await visitor.getByLabel('Mobile number').fill('082 444 7788');
  await visitor.getByLabel(/I agree that/).check();
  await visitor.waitForTimeout(4500); // people take a few seconds; the form ignores faster (robot) sends
  await visitor.getByRole('button', { name: 'Send my application' }).click();
  await expect(visitor.getByRole('heading', { name: 'Thank you, Lindiwe!' })).toBeVisible();
  await expect(visitor.getByRole('link', { name: FOOTER })).toBeVisible();

  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, provider, 'admin@ubuntu.demo');
  await admin.goto(`${provider}/admin/applications`);
  await admin.getByRole('button', { name: /Lindiwe Khumalo/ }).click();
  const drawer = admin.getByRole('dialog');
  await expect(drawer.getByRole('link', { name: 'WhatsApp' })).toHaveAttribute('href', /wa\.me\/27824447788/);
  await drawer.getByRole('button', { name: 'Accept into a class' }).click();
  await expect(drawer.getByText('Enrolled, and the invitation is on its way.').first()).toBeVisible();
  await expect(drawer.getByRole('link', { name: 'Send the invitation on WhatsApp' })).toBeVisible();

  await admin.goto(`${provider}/admin/website`);
  await expect(admin.getByLabel('Headline')).toHaveValue('Become job-ready in IT, on real-work simulators');
  await expect(admin.getByTitle('Preview')).toBeVisible();
  await footerIsLocked(admin);
});

test('desk apps: code until the tests pass, and plan a legal drone flight', async ({ browser }) => {
  const admin = await (await browser.newContext()).newPage();
  await signIn(admin, provider, 'admin@ubuntu.demo');

  // Systems Development: real JavaScript against real tests (visible and hidden).
  await admin.goto(`${provider}/admin/simulators`);
  await admin.getByRole('link', { name: /Write the VAT calculator/ }).click();
  await admin.getByRole('button', { name: 'Practice' }).click();
  await admin.getByRole('button', { name: /TILL-41/ }).click();
  await admin.getByRole('button', { name: 'Run the tests and read which ones fail and why' }).click();
  await admin.getByRole('tab', { name: 'vat.js' }).click();
  await admin.getByRole('button', { name: 'Run tests' }).click();
  await expect(admin.getByText('2 of 4 tests pass')).toBeVisible();
  await admin.getByRole('textbox', { name: 'src/vat.js' }).fill("function withVat(price) {\n  if (typeof price !== 'number' || Number.isNaN(price) || price < 0) throw new Error('Invalid price');\n  return Math.round(price * 115) / 100;\n}");
  await admin.getByRole('button', { name: 'Submit', exact: true }).click();
  await expect(admin.getByText(/^Step 4 of 5$/)).toBeVisible();

  // Drones: plan around the school and the airfield zone, then submit.
  await admin.goto(`${provider}/admin/simulators`);
  await admin.getByRole('link', { name: /Plan a roof inspection near an airfield/ }).click();
  await admin.getByRole('button', { name: 'Practice' }).click();
  await admin.getByRole('button', { name: /JOB-88/ }).click();
  await admin.getByRole('button', { name: /Keep the whole route outside the zone/ }).click();
  await admin.getByRole('tab', { name: 'Flight plan' }).click();
  const map = admin.getByRole('application');
  const box = (await map.boundingBox())!;
  for (const [x, y] of [[330, 700], [380, 420], [480, 370], [580, 420], [640, 560], [660, 800]]) {
    await map.click({ position: { x: (x / 1000) * box.width, y: (y / 1000) * box.height } });
  }
  await expect(admin.getByText('Every roof photographed')).toBeVisible();
  await expect(admin.locator('li.bg-\\[\\#FCEBEB\\]')).toHaveCount(0);
  await admin.getByRole('button', { name: 'Submit flight plan' }).click();
  await expect(admin.getByText(/^Step 4 of 5$/)).toBeVisible();
  await footerIsLocked(admin);
});

test('website taster: a visitor plays a simulator without signing up', async ({ browser }) => {
  const visitor = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await visitor.goto(`${provider}/`);
  await visitor.getByRole('link', { name: 'Try a simulator now (no sign-up)' }).first().click();
  await visitor.getByRole('button', { name: 'Show me how (guided)' }).click();
  await expect(visitor.getByText(/^Step 1 of \d+$/)).toBeVisible();
  await expect(visitor.getByText('Do this:')).toBeVisible(); // guided: what to use next is spelled out and outlined
  await footerIsLocked(visitor);
});

test('every programme on the academy site has its own guided taster', async ({ browser }) => {
  const visitor = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await visitor.goto(`${provider}/programmes/cellphone-repair`);
  await visitor.getByRole('link', { name: 'Try a job from this programme (guided, no sign-up)' }).click();
  await expect(visitor).toHaveURL(/\/try\/cellphone-repair$/);
  await expect(visitor.getByText('Try a simulator from Cellphone Repair')).toBeVisible();
  await expect(visitor.getByRole('link', { name: 'Apply' })).toHaveAttribute('href', '/apply/cellphone-repair?from=try');
});

test('platform landing page: the bare domain tells providers what the platform does', async ({ browser }) => {
  const visitor = await (await browser.newContext()).newPage();
  await visitor.goto(provider.replace('ubuntu.', 'www.'));
  await expect(visitor.getByRole('heading', { name: 'Workplace practice for QCTO occupational programmes' })).toBeVisible();
  await expect(visitor.getByRole('link', { name: 'Try a simulator now' }).first()).toHaveAttribute('href', /\/try$/);
  await expect(visitor.getByRole('link', { name: FOOTER })).toHaveAttribute('href', 'https://www.mayuraconsultancy.com');
});
