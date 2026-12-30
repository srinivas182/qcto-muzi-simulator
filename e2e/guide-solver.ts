import { expect, type Page } from '@playwright/test';

/**
 * Story 3: play a guided simulator the way a learner does: read the orange "Do this:" box and do exactly that.
 * "Tap the X" taps the control whose words best match X; "Type X" types X into the field on screen.
 */
export async function followGuide(page: Page, log = false): Promise<number> {
  let steps = 0;
  for (let i = 0; i < 30; i++) {
    const box = page.locator('p, div').filter({ hasText: /^Do this:/ }).last();
    if (!(await box.isVisible({ timeout: 6000 }).catch(() => false))) break;
    const text = (await box.innerText()).replace(/\s+/g, ' ').replace(/^Do this:\s*/, '').trim();
    if (log) console.log('GUIDE', i + 1, text);
    const typed = /^Type (?:“|")?(.+?)(?:”|")?(?: (?:in|into) .+)?\.?$/.exec(text);
    // The orange target: SimRunner marks it with .sw-guide; the desk apps outline [data-obj="…"] with a style tag.
    const styled = await page.evaluate(() => {
      for (const st of Array.from(document.querySelectorAll('style'))) { const m = /\[data-obj="([^"]+)"\]\{outline/.exec(st.textContent ?? ''); if (m) return m[1]!.replace(/\\(.)/g, '$1'); }
      return null;
    });
    const target = styled ? page.locator(`[data-obj="${styled.replace(/"/g, '\\"')}"]`).first() : page.locator('.sw-guide').first();
    if (typed) {
      const field = (await target.evaluate((el) => el.matches('input,textarea')).catch(() => false)) ? target : page.locator('input:visible, textarea:visible').last();
      await field.fill(typed[1]!);
      await field.press('Enter');
    } else if (await target.isVisible().catch(() => false)) {
      if (log) console.log('  -> target', styled ?? '.sw-guide', (await target.innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 50));
      await target.click();
    } else {
      // No outline on screen: tap the control whose words best match the instruction (numbers count most).
      const what = text.replace(/^(?:Tap|Press|Choose|Click|Select|Open|Pick) (?:the )?/i, '').replace(/\.$/, '');
      const marked = /marked “([^”]+)”/.exec(what)?.[1];
      const words = (marked ? [marked.toLowerCase()] : what.toLowerCase().split(/[^a-z0-9]+/)).filter((w) => w.length > 1 && !['the', 'and', 'on', 'to', 'for', 'answer'].includes(w));
      const buttons = page.getByRole('button');
      let names: string[] = [];
      let best = -1; let score = 0;
      for (let tries = 0; tries < 4 && best < 0; tries++) {
      if (tries) await page.waitForTimeout(1000); // the job's apps may still be loading
      names = await buttons.allInnerTexts();
      names.forEach((n, k) => {
        if (/ⓘ|report a problem|course contents|^stop$|collapse menu|search/i.test(n)) return;
        const l = n.toLowerCase();
        const sc = words.reduce((acc, w) => acc + (l.includes(w) ? (/^\d+$/.test(w) ? 3 : 1) : 0), 0);
        if (sc > score) { score = sc; best = k; }
      });
      }
      if (log) console.log('  ->', best >= 0 ? names[best]!.replace(/\s+/g, ' ').slice(0, 60) : 'NO MATCH');
      if (best < 0) break;
      await buttons.nth(best).click();
    }
    steps++;
    await page.waitForTimeout(700);
  }
  return steps;
}

export async function expectFinished(page: Page) {
  await expect(page.getByText('How it went')).toBeVisible({ timeout: 20_000 });
}
