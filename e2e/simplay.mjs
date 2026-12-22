// SC-2: play every live simulator in a real browser, the way a learner does it, at desktop and phone sizes.
// Each step of every cause is done by tapping what is on screen (guided mode marks the step on the page); a step
// whose button is missing, hidden, covered or does nothing is reported with a screenshot.
//
// Used by e2e/simulators.spec.ts (CI, against the real stack) and runnable on its own against a dev server:
//   node e2e/simplay.mjs <base-url> <health.json> [out-dir]   (the API answers are mocked from health.json)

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
    if (!sim.kit) await page.locator('[data-sim-root]').first().waitFor({ timeout: 30_000 }).catch(() => undefined);
    // An engine kit never marks steps, so it is not waited for.
    const opened = ENGINE.has(sim.kit) ? (await page.locator('[data-sim-root], main').first().waitFor({ timeout: 20_000 }).catch(() => undefined), null) : await Promise.race([
      root.first().waitFor({ timeout: sim.kit ? 20_000 : 4_000 }).then(() => 'runner'),
      page.locator('[data-sim-done]').waitFor({ timeout: sim.kit ? 20_000 : 4_000 }).then(() => 'done'),
    ]).catch(() => null);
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

// ---- Run on its own against a dev server, with the API mocked from a health.json file. ----
if (process.argv[1] && process.argv[1].endsWith('simplay.mjs')) {
  const [, , base = 'http://localhost:5173', file = '/tmp/sims.json', out = '/tmp/simplay'] = process.argv;
  const { chromium } = await import(process.env.PW ?? 'playwright');
  const fs = await import('node:fs');
  fs.mkdirSync(out, { recursive: true });
  const health = JSON.parse(fs.readFileSync(file, 'utf8'));
  const only = process.env.ONLY ? new RegExp(process.env.ONLY) : null;
  const kits = JSON.parse(process.env.KITS ?? '{}');
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {});
  const session = { area: 'platform', user: { id: 'u1', name: 'HQ', email: 'hq@x', phone: null, locale: 'en', tenant_id: null, is_platform_staff: true, two_factor_enabled: false, consent_required: [] },
    permissions: ['content.review', 'content.author', 'settings.manage'], navigation: [], tenant: null, support: null, locales: { en: 'English' } };
  const results = [];
  for (const [vw, vh, size] of [[1280, 860, 'desktop'], [390, 844, 'phone']]) {
    const ctx = await browser.newContext({ viewport: { width: vw, height: vh }, reducedMotion: 'reduce' });
    await ctx.addInitScript(() => { localStorage.setItem('sw.tour.off', '1'); localStorage.setItem('sw.sim.view3d', '2d'); localStorage.setItem('sw.sound', '0'); localStorage.setItem('sw.voice', '0'); });
    await ctx.route('**/api/v1/**', (r) => {
      const u = r.request().url().replace(/\?.*$/, '');
      if (u.endsWith('/session')) return r.fulfill({ json: { data: session } });
      if (u.endsWith('/platform/simulator-health')) return r.fulfill({ json: { data: health } });
      return r.fulfill({ status: 404, json: { message: 'Not found' } });
    });
    let page = await ctx.newPage();
    for (const p of health.programmes) {
      for (const s of p.simulators) {
        if (only && !only.test(s.code)) continue;
        const kit = process.env.NOKIT ? undefined : kits[s.content.scene] ?? 'bench';
        if (process.env.SKIP_ENGINE && ENGINE.has(kit ?? '')) continue;
        if (process.env.ENGINE_ONLY && !ENGINE.has(kit ?? '')) continue;
        const variants = (s.content.variants ?? []).length > 1 ? s.content.variants.map((v) => v.id) : [null];
        for (const v of variants) {
          const url = `${base}/hq/simulators/health/${s.id}?mode=guided${v ? `&variant=${v}` : ''}`;
          let r;
          try { r = await playOne(page, url, { kit, variant: v, steps: s.content.steps.length }); } catch (e) {
            // The browser tab itself died (not the simulator): note it and carry on in a new tab.
            r = { ok: false, step: null, problem: `tab crashed: ${String(e.message).split('\n')[0]}` };
            page = await ctx.newPage();
          }
          if (!r.ok) await page.screenshot({ path: `${out}/${s.code}-${v ?? 'main'}-${size}.png` }).catch(() => undefined);
          results.push({ size, code: s.code, scene: s.content.scene, variant: v, ...r });
          process.stdout.write(r.ok ? '.' : 'F');
        }
      }
    }
    await ctx.close();
  }
  await browser.close();
  fs.writeFileSync(`${out}/results.json`, JSON.stringify(results, null, 1));
  const bad = results.filter((r) => !r.ok);
  console.log(`\n${results.length - bad.length} passed, ${bad.length} failed`);
  for (const b of bad) console.log(`${b.size} ${b.code} [${b.scene}] ${b.variant ?? ''} step ${b.step ?? '-'}: ${b.problem}`);
}
