// SC-2 (Srini, 21 Dec 2026: "make sure we fix simulators before they login as student and test"): HQ plays a sample of
// the live simulators in a real browser against the stack under test, on a computer and on a phone, the way a learner
// does: every step is done by tapping or typing what is on the screen (guided mode marks the step on the page). The
// full run over every simulator and every cause is `node e2e/simplay-run.mjs` (see the file).
import { expect, test, type Page } from '@playwright/test';
import { hq } from './playwright.config';
// @ts-expect-error a plain JavaScript helper, shared with the standalone run
import { playOne } from './simplay.mjs';

const PASSWORD = process.env.E2E_PASSWORD || 'demo-password-2026';

async function signInHq(page: Page) {
  await page.addInitScript(() => {
    try {
      for (const [k, v] of [['sw.tour.off', '1'], ['sw.sim.view3d', '2d'], ['sw.sound', '0'], ['sw.voice', '0']]) localStorage.setItem(k, v);
    } catch { /* ignore */ }
  });
  await page.goto(`${hq}/sign-in`);
  await expect(page.getByRole('button', { name: /^(Sign in|Send code)$/ })).toBeVisible();
  await page.getByLabel('Email').fill('srini@hq.demo');
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).not.toHaveURL(/sign-in/);
}

for (const [size, viewport, pick] of [['computer', { width: 1280, height: 860 }, 0], ['phone', { width: 390, height: 844 }, 1]] as const) {
  test(`simulators play from start to finish on a ${size}`, async ({ browser }) => {
    test.setTimeout(900_000);
    const page = await (await browser.newContext({ viewport, reducedMotion: 'reduce' })).newPage();
    await signInHq(page);
    await page.goto(`${hq}/hq/simulators/health`);
    // Every live simulator, from the same list the health page shows (the page itself opens one programme at a time).
    await expect(page.getByRole('heading', { name: 'Simulator health' }).first()).toBeVisible({ timeout: 30_000 });
    const programmes = await page.evaluate(async () => {
      const r = await fetch('/api/v1/platform/simulator-health', { credentials: 'include', headers: { Accept: 'application/json' } });
      const body = (await r.json()) as { data: { programmes: { simulators: { id: string }[] }[] } };
      return body.data.programmes.map((p) => p.simulators.map((s) => s.id));
    });
    expect(programmes.flat().length).toBeGreaterThan(20);
    // A sample that stays quick in CI: one simulator from every programme (a different one on the phone). The full run
    // over every simulator and cause is simplay-run.mjs.
    const sample = programmes.map((ids) => ids[pick % ids.length]).filter((id): id is string => id !== undefined).map((id) => `/hq/simulators/health/${id}`);
    const failed: string[] = [];
    for (const href of sample) {
      // One simulator may not hold up the rest: a minute each, then it is reported by name.
      const r = await Promise.race([
        playOne(page, `${hq}${href}?mode=guided`, { variant: null }) as Promise<{ ok: boolean; step: string | null; problem: string | null }>,
        new Promise<{ ok: boolean; step: string | null; problem: string | null }>((done) => setTimeout(() => done({ ok: false, step: null, problem: 'took over a minute (stuck?)' }), 60_000)),
      ]);
      if (!r.ok) failed.push(`${await page.locator('h1').first().textContent({ timeout: 2000 }).catch(() => href)} step ${r.step ?? '-'}: ${r.problem}`);
    }
    expect(failed, `${failed.length} of ${sample.length} simulators could not be finished on a ${size}`).toEqual([]);
  });
}
