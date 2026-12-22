// SC-2: the full run of every simulator and cause, on its own against a dev server (see simplay.mjs).
import { ENGINE, playOne } from './simplay.mjs';

// ---- Run on its own against a dev server, with the API mocked from a health.json file. ----
{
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
