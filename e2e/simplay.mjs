// SC-2: play every live simulator in a real browser, the way a learner does it, at desktop and phone sizes.
// Each step of every cause is done by tapping what is on screen (guided mode marks the step on the page); a step
// whose button is missing, hidden, covered or does nothing is reported with a screenshot.
//
// Used by e2e/simulators.spec.ts (CI, against the real stack) and runnable on its own against a dev server:
//   node e2e/simplay-run.mjs <base-url> <health.json> [out-dir]   (the API answers are mocked from health.json)
// No top-level await here: the CI spec loads this file.

/** Kits played step by step; the engine kits (code, Git, logs, numbers, networks, Windows, shift, safety) have their own engine tests, so here they only have to open cleanly. */
export const ENGINE = new Set(['code', 'git', 'logs', 'biz', 'cli', 'build', 'win', 'shift', 'safety']);

/**
 * @param {import('playwright').Page} page
 * @param {string} url the simulator's play page
 * @param {{ kit?: string, variant: string | null, steps?: number }} sim  (no kit: found out on the page)
 * @returns {Promise<{ ok: boolean, step: string | null, problem: string | null }>}
 */
export async function playOne(page, url, sim) {
  const errors = [];
  const onError = (e) => errors.push(e.message);
  page.on('pageerror', onError);
  try {
    await page.goto(url);
    const root = page.locator('[data-sim-step]');
    // Without a known kit, wait for the simulator itself to be on the page, then look briefly for step markers.
    if (!sim.kit) {
      const shown = await page.locator('[data-sim-root]').first().waitFor({ timeout: 30_000 }).then(() => true).catch(() => false);
      if (!shown) return { ok: false, step: null, problem: errors[0] ? `page error: ${errors[0]}` : 'the play page did not open (the simulator list did not load)' };
    }
    // An engine kit never marks steps, so it is not waited for.
    // SL-1: a simulator opens with the job story card; the learner taps "Start the job".
    const brief = page.locator('[data-sim-brief]');
    const race = () => Promise.race([
      root.first().waitFor({ timeout: sim.kit ? 20_000 : 4_000 }).then(() => 'runner'),
      page.locator('[data-sim-done]').waitFor({ timeout: sim.kit ? 20_000 : 4_000 }).then(() => 'done'),
      brief.waitFor({ timeout: sim.kit ? 20_000 : 4_000 }).then(() => 'brief'),
    ]).catch(() => null);
    let opened = ENGINE.has(sim.kit) ? (await page.locator('[data-sim-root], main').first().waitFor({ timeout: 20_000 }).catch(() => undefined), null) : await race();
    if (opened === 'brief') {
      await brief.getByRole('button', { name: 'Start the job' }).click();
      opened = await race();
    }
    // An engine kit draws its own screen (no step markers); a kit that is not known here is treated the same way.
    if (ENGINE.has(sim.kit) || (opened === null && !sim.kit)) {
      // An engine kit draws its own screen: it must open with no errors and show something to do.
      await page.waitForTimeout(1500);
      if (errors.length) return { ok: false, step: null, problem: `page error: ${errors[0]}` };
      const scope = (await page.locator('[data-sim-root]').count()) ? '[data-sim-root]' : 'main';
      const visible = await page.locator(`${scope} button:visible, ${scope} input:visible, ${scope} textarea:visible, ${scope} canvas:visible, ${scope} [role="textbox"]:visible`).count();
      return visible > 0 ? { ok: true, step: null, problem: null } : { ok: false, step: null, problem: 'the simulator opened with nothing to tap or type' };
    }
    if (opened === null) return { ok: false, step: null, problem: errors[0] ? `page error: ${errors[0]}` : 'the simulator did not open' };
    // A call waits for the learner to answer it.
    const answer = page.getByRole('button', { name: /answer/i }).first();
    if (await answer.isVisible().catch(() => false)) await answer.click().catch(() => undefined);
    for (let guard = 0; guard < 80; guard++) {
      if (await page.locator('[data-sim-done]').count()) return { ok: true, step: null, problem: null };
      if (errors.length) return { ok: false, step: await root.getAttribute('data-sim-step').catch(() => null), problem: `page error: ${errors[0]}` };
      const step = await root.getAttribute('data-sim-step', { timeout: 5000 }).catch(() => null);
      if (step === null) {
        if (await page.locator('[data-sim-done]').count()) return { ok: true, step: null, problem: null };
        return { ok: false, step: null, problem: 'the simulator stopped before the end' };
      }
      const type = await root.getAttribute('data-sim-type');
      const index = await root.getAttribute('data-sim-index');
      const target = await root.getAttribute('data-sim-target');
      // "This step can't be done on this screen" means a learner would be stuck here.
      if (await page.getByRole('alert').filter({ hasText: /can.t be done on this screen/i }).count()) return { ok: false, step, problem: 'the step says it cannot be done on this screen' };
      try {
        if (type === 'choose') {
          await page.locator('[data-sim-right]').first().click({ timeout: 4000 });
        } else if (type === 'type') {
          const box = page.locator(`[data-obj="${target}"]`).first();
          await box.waitFor({ state: 'visible', timeout: 4000 });
          const cell = box.locator('button').first();
          if (!(await box.locator('input, textarea').count()) && (await cell.count())) await cell.click({ timeout: 4000 });
          const field = box.locator('input, textarea').first();
          await field.fill(await root.getAttribute('data-sim-answer') ?? '', { timeout: 4000 });
          await field.press('Enter');
          const submit = box.locator('button[type="submit"]');
          if (await root.getAttribute('data-sim-index') === index && (await submit.count())) await submit.first().click({ timeout: 2000 }).catch(() => undefined);
        } else {
          // tap, or place (the target is the part, then the slot: the page marks which one is next). A box to write
          // in (a work note, the command prompt) is done by writing in it and pressing Enter.
          const el = page.locator(`[data-obj="${target}"]:visible`).first();
          await el.waitFor({ state: 'visible', timeout: 4000 });
          const field = el.locator('input, textarea');
          if (await field.count()) { await field.first().fill('Checked with the user and recorded.', { timeout: 4000 }); await field.first().press('Enter'); if (await el.locator('button[type="submit"]').count() && (await root.getAttribute('data-sim-index')) === index) await el.locator('button[type="submit"]').first().click({ timeout: 2000 }).catch(() => undefined); }
          else await el.click({ timeout: 4000 });
        }
      } catch (e) {
        const why = String(e.message).includes('intercepts pointer events') ? `something covers "${target}"`
          : String(e.message).includes('not visible') || String(e.message).includes('waiting for') ? `"${target ?? 'the right answer'}" is not on the screen`
            : String(e.message).split('\n')[0];
        return { ok: false, step, problem: `${type} step: ${why}` };
      }
      // The move must take the job on (or, for the first half of a place step, pick the part up).
      const moved = await page.waitForFunction(([i, tg]) => {
        const r = document.querySelector('[data-sim-step]');
        return !r || document.querySelector('[data-sim-done]') || r.getAttribute('data-sim-index') !== i || r.getAttribute('data-sim-target') !== tg;
      }, [index, target], { timeout: 4000 }).then(() => true).catch(() => false);
      if (!moved) {
        const wrong = await page.getByRole('alert').first().textContent().catch(() => null);
        return { ok: false, step, problem: `the right move did not move the job on${wrong ? ` (it said: ${wrong.trim().slice(0, 140)})` : ''}` };
      }
    }
    return { ok: false, step: null, problem: 'too many steps (a loop?)' };
  } finally {
    page.off('pageerror', onError);
  }
}
